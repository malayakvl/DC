<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_instrument_resources_report(
                p_schema text,
                p_store_id bigint,
                p_as_of date DEFAULT NULL,
                p_category_id bigint DEFAULT NULL,
                p_search text DEFAULT NULL,
                p_resource_status text DEFAULT NULL,
                p_hide_zero boolean DEFAULT true,
                p_page integer DEFAULT 1,
                p_per_page integer DEFAULT 25
            )
            RETURNS jsonb
            LANGUAGE plpgsql
            STABLE
            SECURITY INVOKER
            AS $function$
            DECLARE
                v_result jsonb;
            BEGIN

                --------------------------------------------------
                -- 1. Validate parameters
                --------------------------------------------------

                IF p_category_id IS NOT NULL
                    AND p_category_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid category id'
                        USING ERRCODE = '22023';
                END IF;

                IF p_resource_status IS NOT NULL
                    AND p_resource_status NOT IN (
                        'new',
                        'working',
                        'low_resource',
                        'depleted',
                        'unknown'
                    )
                THEN
                    RAISE EXCEPTION 'Invalid resource status'
                        USING ERRCODE = '22023';
                END IF;

                IF p_page IS NULL OR p_page < 1 THEN
                    RAISE EXCEPTION 'Invalid page'
                        USING ERRCODE = '22023';
                END IF;

                IF p_per_page IS NULL
                    OR p_per_page < 1
                    OR p_per_page > 100
                THEN
                    RAISE EXCEPTION 'Invalid per page'
                        USING ERRCODE = '22023';
                END IF;

                --------------------------------------------------
                -- 2. Get aggregated instrument resources
                --------------------------------------------------

                WITH source_data AS MATERIALIZED (

                    SELECT r.*

                    FROM core.get_store_instrument_resources(
                        p_schema,
                        p_store_id,
                        p_as_of
                    ) r
                ),

                --------------------------------------------------
                -- 3. Apply filters
                --------------------------------------------------

                filtered AS MATERIALIZED (

                    SELECT r.*

                    FROM source_data r

                    WHERE (
                        p_category_id IS NULL
                        OR r.category_id = p_category_id
                    )

                    AND (
                        NULLIF(BTRIM(p_search), '') IS NULL
                        OR STRPOS(
                            LOWER(r.material_name),
                            LOWER(BTRIM(p_search))
                        ) > 0
                    )

                    AND (
                        NOT COALESCE(p_hide_zero, true)
                        OR r.qty_left <> 0
                        OR r.uses_left <> 0
                        OR r.cost_left <> 0
                        OR r.unknown_batches_count > 0
                    )

                    AND (
                        p_resource_status IS NULL

                        OR (
                            p_resource_status = 'new'
                            AND r.new_batches_count > 0
                        )

                        OR (
                            p_resource_status = 'working'
                            AND r.working_batches_count > 0
                        )

                        OR (
                            p_resource_status = 'low_resource'
                            AND r.low_resource_batches_count > 0
                        )

                        OR (
                            p_resource_status = 'depleted'
                            AND r.depleted_batches_count > 0
                        )

                        OR (
                            p_resource_status = 'unknown'
                            AND r.unknown_batches_count > 0
                        )
                    )
                ),

                --------------------------------------------------
                -- 4. Summary before pagination
                --------------------------------------------------

                summary AS (

                    SELECT
                        COUNT(*) AS materials_count,

                        COALESCE(
                            SUM(batches_count), 0
                        ) AS batches_count,

                        COALESCE(
                            SUM(active_batches_count), 0
                        ) AS active_batches_count,

                        COALESCE(
                            SUM(new_batches_count), 0
                        ) AS new_batches_count,

                        COALESCE(
                            SUM(working_batches_count), 0
                        ) AS working_batches_count,

                        COALESCE(
                            SUM(low_resource_batches_count), 0
                        ) AS low_resource_batches_count,

                        COALESCE(
                            SUM(depleted_batches_count), 0
                        ) AS depleted_batches_count,

                        COALESCE(
                            SUM(unknown_batches_count), 0
                        ) AS unknown_batches_count,

                        COALESCE(
                            SUM(qty_left), 0
                        ) AS qty_left,

                        COALESCE(
                            SUM(uses_total), 0
                        ) AS uses_total,

                        COALESCE(
                            SUM(uses_consumed), 0
                        ) AS uses_consumed,

                        COALESCE(
                            SUM(uses_written_off), 0
                        ) AS uses_written_off,

                        COALESCE(
                            SUM(uses_left), 0
                        ) AS uses_left,

                        COALESCE(
                            SUM(cost_total), 0
                        ) AS cost_total,

                        COALESCE(
                            SUM(consumed_cost), 0
                        ) AS consumed_cost,

                        COALESCE(
                            SUM(written_off_cost), 0
                        ) AS written_off_cost,

                        COALESCE(
                            SUM(cost_left), 0
                        ) AS cost_left

                    FROM filtered
                ),

                --------------------------------------------------
                -- 5. Pagination
                --------------------------------------------------

                paginated AS (

                    SELECT *
                    FROM filtered

                    ORDER BY
                        category_name NULLS LAST,
                        material_name,
                        material_id

                    LIMIT p_per_page

                    OFFSET (
                        (p_page::bigint - 1) * p_per_page
                    )
                )

                --------------------------------------------------
                -- 6. Build JSON response
                --------------------------------------------------

                SELECT jsonb_build_object(

                    'data',
                    COALESCE(
                        (
                            SELECT jsonb_agg(
                                to_jsonb(p)
                                ORDER BY
                                    p.category_name NULLS LAST,
                                    p.material_name,
                                    p.material_id
                            )
                            FROM paginated p
                        ),
                        '[]'::jsonb
                    ),

                    'summary',
                    to_jsonb(s),

                    'report_date',
                    COALESCE(
                        p_as_of,
                        (CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Kyiv')::date
                    ),

                    'pagination',
                    jsonb_build_object(
                        'current_page', p_page,
                        'per_page', p_per_page,
                        'total', s.materials_count,
                        'last_page',
                        GREATEST(
                            1,
                            CEIL(
                                s.materials_count::numeric / p_per_page
                            )::bigint
                        )
                    )

                )
                INTO v_result
                FROM summary s;

                RETURN v_result;

            END;
            $function$;

        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

            DROP FUNCTION IF EXISTS core.get_store_instrument_resources_report(
                text,
                bigint,
                date,
                bigint,
                text,
                text,
                boolean,
                integer,
                integer
            );

        SQL);
    }
};