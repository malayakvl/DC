<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_losses_report(
                p_schema text,
                p_store_id bigint,
                p_date_from date,
                p_date_to date,
                p_category_id bigint DEFAULT NULL,
                p_search text DEFAULT NULL,
                p_loss_type text DEFAULT NULL,
                p_is_instrument boolean DEFAULT NULL,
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
                -- 1. Validate filters
                --------------------------------------------------

                IF p_category_id IS NOT NULL
                    AND p_category_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid category ID'
                        USING ERRCODE = '22023';
                END IF;

                IF p_loss_type IS NOT NULL
                    AND p_loss_type NOT IN (
                        'instrument_breakage',
                        'expired',
                        'damaged',
                        'lost',
                        'inventory_shortage',
                        'other'
                    )
                THEN
                    RAISE EXCEPTION 'Invalid loss type'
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
                -- 2. Filter loss operations
                --------------------------------------------------

                WITH source_data AS MATERIALIZED (

                    SELECT l.*
                    FROM core.get_store_losses_core(
                        p_schema,
                        p_store_id,
                        p_date_from,
                        p_date_to,
                        NULL::bigint
                    ) l

                    WHERE (
                        p_category_id IS NULL
                        OR l.category_id = p_category_id
                    )

                    AND (
                        NULLIF(BTRIM(p_search), '') IS NULL
                        OR STRPOS(
                            LOWER(l.material_name),
                            LOWER(BTRIM(p_search))
                        ) > 0
                    )

                    AND (
                        p_loss_type IS NULL
                        OR l.loss_type = p_loss_type
                    )

                    AND (
                        p_is_instrument IS NULL
                        OR l.is_instrument = p_is_instrument
                    )

                ),

                --------------------------------------------------
                -- 3. Aggregate by material
                --------------------------------------------------

                grouped AS MATERIALIZED (

                    SELECT
                        l.store_id,
                        l.material_id,
                        l.material_name,
                        l.category_id,
                        l.category_name,
                        l.is_instrument,

                        l.unit_name,
                        l.unit_short_name,
                        l.weight_unit_name,
                        l.weight_unit_short_name,

                        COUNT(*) AS operations_count,

                        COUNT(
                            DISTINCT (l.document_type, l.document_id)
                        ) FILTER (
                            WHERE l.document_type IS NOT NULL
                              AND l.document_id IS NOT NULL
                        ) AS documents_count,

                        COUNT(DISTINCT l.batch_id) AS batches_count,

                        COALESCE(SUM(l.qty), 0) AS qty,
                        COALESCE(SUM(l.fact_qty), 0) AS fact_qty,
                        COALESCE(SUM(l.uses_qty), 0) AS uses_qty,

                        COALESCE(
                            SUM(l.cost_amount), 0
                        ) AS loss_amount,

                        MIN(l.created_at) AS first_loss_at,
                        MAX(l.created_at) AS last_loss_at

                    FROM source_data l

                    GROUP BY
                        l.store_id,
                        l.material_id,
                        l.material_name,
                        l.category_id,
                        l.category_name,
                        l.is_instrument,

                        l.unit_name,
                        l.unit_short_name,
                        l.weight_unit_name,
                        l.weight_unit_short_name

                ),

                --------------------------------------------------
                -- 4. Summary before pagination
                --------------------------------------------------

                summary AS (

                    SELECT
                        COUNT(
                            DISTINCT l.material_id
                        ) AS materials_count,

                        COUNT(*) AS operations_count,

                        COUNT(
                            DISTINCT (l.document_type, l.document_id)
                        ) FILTER (
                            WHERE l.document_type IS NOT NULL
                              AND l.document_id IS NOT NULL
                        ) AS documents_count,

                        COUNT(DISTINCT l.batch_id) AS batches_count,

                        COALESCE(
                            SUM(l.fact_qty) FILTER (
                                WHERE l.is_instrument
                            ),
                            0
                        ) AS instruments_qty,

                        COALESCE(
                            SUM(l.uses_qty) FILTER (
                                WHERE l.is_instrument
                            ),
                            0
                        ) AS uses_qty,

                        COALESCE(
                            SUM(l.cost_amount), 0
                        ) AS loss_amount,

                        COALESCE(
                            SUM(l.cost_amount) FILTER (
                                WHERE l.is_instrument
                            ),
                            0
                        ) AS instrument_loss_amount,

                        COALESCE(
                            SUM(l.cost_amount) FILTER (
                                WHERE NOT l.is_instrument
                            ),
                            0
                        ) AS material_loss_amount

                    FROM source_data l

                ),

                --------------------------------------------------
                -- 5. Pagination
                --------------------------------------------------

                totals AS (

                    SELECT COUNT(*) AS total
                    FROM grouped

                ),

                paginated AS (

                    SELECT g.*
                    FROM grouped g

                    ORDER BY
                        g.loss_amount DESC,
                        g.material_name,
                        g.material_id,
                        g.is_instrument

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
                                    p.loss_amount DESC,
                                    p.material_name,
                                    p.material_id,
                                    p.is_instrument
                            )
                            FROM paginated p
                        ),
                        '[]'::jsonb
                    ),

                    'summary',

                    (
                        SELECT to_jsonb(s)
                        FROM summary s
                    ),

                    'date_from', p_date_from,
                    'date_to', p_date_to,

                    'pagination',

                    jsonb_build_object(
                        'current_page', p_page,
                        'per_page', p_per_page,
                        'total', t.total,
                        'last_page',

                        GREATEST(
                            1,
                            CEIL(
                                t.total::numeric / p_per_page
                            )::bigint
                        )
                    )

                )

                INTO v_result
                FROM totals t;

                RETURN v_result;

            END;
            $function$;

        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

            DROP FUNCTION IF EXISTS core.get_store_losses_report(
                text,
                bigint,
                date,
                date,
                bigint,
                text,
                text,
                boolean,
                integer,
                integer
            ) RESTRICT;

        SQL);
    }
};