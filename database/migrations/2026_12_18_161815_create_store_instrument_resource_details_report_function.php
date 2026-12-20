<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_instrument_resource_details_report(
                p_schema text,
                p_store_id bigint,
                p_material_id bigint,
                p_as_of date DEFAULT NULL,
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

                IF p_material_id IS NULL
                    OR p_material_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid material id'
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
                -- 2. Get and classify instrument batches
                --------------------------------------------------

                WITH classified AS MATERIALIZED (

                    SELECT
                        r.*,

                        core.get_instrument_resource_status(
                            r.qty_left,
                            r.uses_total,
                            r.uses_left
                        ) AS resource_status

                    FROM core.get_store_instrument_resource_details(
                        p_schema,
                        p_store_id,
                        p_as_of,
                        p_material_id
                    ) r
                ),

                source_data AS MATERIALIZED (

                    SELECT
                        c.*,

                        (
                            c.resource_status IN (
                                'new',
                                'working',
                                'low_resource'
                            )
                        ) AS is_active

                    FROM classified c
                ),

                --------------------------------------------------
                -- 3. Summary before pagination
                --------------------------------------------------

                summary AS (

                    SELECT
                        COUNT(*) AS batches_count,

                        COUNT(*) FILTER (
                            WHERE is_active
                        ) AS active_batches_count,

                        COUNT(*) FILTER (
                            WHERE resource_status = 'new'
                        ) AS new_batches_count,

                        COUNT(*) FILTER (
                            WHERE resource_status = 'working'
                        ) AS working_batches_count,

                        COUNT(*) FILTER (
                            WHERE resource_status = 'low_resource'
                        ) AS low_resource_batches_count,

                        COUNT(*) FILTER (
                            WHERE resource_status = 'depleted'
                        ) AS depleted_batches_count,

                        COUNT(*) FILTER (
                            WHERE resource_status = 'unknown'
                        ) AS unknown_batches_count,

                        COALESCE(SUM(qty), 0) AS qty,
                        COALESCE(SUM(qty_left), 0) AS qty_left,

                        COALESCE(SUM(uses_total), 0) AS uses_total,
                        COALESCE(SUM(uses_consumed), 0) AS uses_consumed,
                        COALESCE(SUM(uses_written_off), 0) AS uses_written_off,
                        COALESCE(SUM(uses_left), 0) AS uses_left,

                        COALESCE(SUM(cost_total), 0) AS cost_total,
                        COALESCE(SUM(consumed_cost), 0) AS consumed_cost,
                        COALESCE(SUM(written_off_cost), 0) AS written_off_cost,
                        COALESCE(SUM(cost_left), 0) AS cost_left

                    FROM source_data
                ),

                --------------------------------------------------
                -- 4. Pagination
                --------------------------------------------------

                paginated AS (

                    SELECT *
                    FROM source_data

                    ORDER BY
                        arrived_at,
                        batch_id

                    LIMIT p_per_page

                    OFFSET (
                        (p_page::bigint - 1) * p_per_page
                    )
                )

                --------------------------------------------------
                -- 5. Build JSON response
                --------------------------------------------------

                SELECT jsonb_build_object(

                    'data',
                    COALESCE(
                        (
                            SELECT jsonb_agg(
                                to_jsonb(p)
                                ORDER BY
                                    p.arrived_at,
                                    p.batch_id
                            )
                            FROM paginated p
                        ),
                        '[]'::jsonb
                    ),

                    'summary',
                    to_jsonb(s),

                    'store_id',
                    p_store_id,

                    'material_id',
                    p_material_id,

                    'report_date',
                    COALESCE(
                        p_as_of,
                        (CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Kyiv')::date
                    ),

                    'pagination',
                    jsonb_build_object(
                        'current_page', p_page,
                        'per_page', p_per_page,
                        'total', s.batches_count,
                        'last_page',
                        GREATEST(
                            1,
                            CEIL(
                                s.batches_count::numeric / p_per_page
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

            DROP FUNCTION IF EXISTS core.get_store_instrument_resource_details_report(
                text,
                bigint,
                bigint,
                date,
                integer,
                integer
            );

        SQL);
    }
};