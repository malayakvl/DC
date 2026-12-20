<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION core.get_store_batches_report(
                p_schema text,
                p_store_id bigint,
                p_as_of date DEFAULT NULL,
                p_category_id bigint DEFAULT NULL,
                p_search text DEFAULT NULL,
                p_is_instrument boolean DEFAULT NULL,
                p_supplier_id bigint DEFAULT NULL,
                p_expiry_status text DEFAULT NULL,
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
                v_report_date date;
            BEGIN
                IF p_schema IS NULL
                    OR p_schema !~ '^clinic_[1-9][0-9]*$'
                THEN
                    RAISE EXCEPTION 'Invalid clinic schema';
                END IF;

                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_namespace n
                    WHERE n.nspname = p_schema
                ) THEN
                    RAISE EXCEPTION 'Clinic schema does not exist';
                END IF;

                IF p_store_id IS NULL OR p_store_id <= 0 THEN
                    RAISE EXCEPTION 'Invalid store ID';
                END IF;

                IF p_as_of IS NOT NULL
                    AND NOT isfinite(p_as_of)
                THEN
                    RAISE EXCEPTION 'Invalid report date';
                END IF;

                IF p_category_id IS NOT NULL
                    AND p_category_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid category ID';
                END IF;

                IF p_supplier_id IS NOT NULL
                    AND p_supplier_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid supplier ID';
                END IF;

                IF p_expiry_status IS NOT NULL
                    AND p_expiry_status NOT IN (
                        'expired',
                        'expiring',
                        'valid',
                        'no_expiry'
                    )
                THEN
                    RAISE EXCEPTION 'Invalid expiry status';
                END IF;

                IF p_page IS NULL
                    OR p_page < 1
                    OR p_per_page IS NULL
                    OR p_per_page NOT BETWEEN 1 AND 100
                THEN
                    RAISE EXCEPTION 'Invalid pagination parameters';
                END IF;

                v_report_date := COALESCE(
                    p_as_of,
                    (
                        CURRENT_TIMESTAMP
                        AT TIME ZONE 'Europe/Kyiv'
                    )::date
                );

                WITH source_data AS MATERIALIZED (
                    SELECT
                        b.*,

                        (
                            b.qty_left > 0
                            OR b.fact_qty_left > 0
                            OR b.uses_left > 0
                            OR b.cost_left > 0
                        ) AS is_active,

                        CASE
                            WHEN b.expiry_date IS NULL
                                THEN 'no_expiry'

                            WHEN b.expiry_date < v_report_date
                                THEN 'expired'

                            WHEN b.expiry_date <= v_report_date + 30
                                THEN 'expiring'

                            ELSE 'valid'
                        END AS expiry_status,

                        b.expiry_date - v_report_date
                            AS days_until_expiry

                    FROM core.get_store_batches(
                        p_schema,
                        p_store_id,
                        p_as_of
                    ) b
                ),

                filtered AS MATERIALIZED (
                    SELECT b.*
                    FROM source_data b
                    WHERE
                        (
                            p_category_id IS NULL
                            OR b.category_id = p_category_id
                        )

                        AND (
                            NULLIF(BTRIM(p_search), '') IS NULL
                            OR STRPOS(
                                LOWER(b.material_name),
                                LOWER(BTRIM(p_search))
                            ) > 0
                        )

                        AND (
                            p_is_instrument IS NULL
                            OR b.is_instrument = p_is_instrument
                        )

                        AND (
                            p_supplier_id IS NULL
                            OR b.supplier_id = p_supplier_id
                        )

                        AND (
                            p_expiry_status IS NULL
                            OR b.expiry_status = p_expiry_status
                        )

                        AND (
                            NOT COALESCE(p_hide_zero, true)
                            OR b.qty_left <> 0
                            OR b.fact_qty_left <> 0
                            OR b.uses_left <> 0
                            OR b.cost_left <> 0
                        )
                ),

                summary AS (
                    SELECT
                        COUNT(*) AS batches_count,

                        COUNT(DISTINCT material_id)
                            AS materials_count,

                        COUNT(*) FILTER (
                            WHERE is_active
                        ) AS active_batches_count,

                        COUNT(*) FILTER (
                            WHERE qty_left = 0
                              AND fact_qty_left = 0
                              AND uses_left = 0
                              AND cost_left = 0
                        ) AS zero_batches_count,

                        COUNT(*) FILTER (
                            WHERE is_active
                              AND is_instrument
                        ) AS instrument_batches_count,

                        COUNT(*) FILTER (
                            WHERE is_active
                              AND expiry_status = 'expired'
                        ) AS expired_batches_count,

                        COUNT(*) FILTER (
                            WHERE is_active
                              AND expiry_status = 'expiring'
                        ) AS expiring_batches_count,

                        COUNT(*) FILTER (
                            WHERE is_active
                              AND expiry_status = 'no_expiry'
                        ) AS no_expiry_batches_count,

                        COALESCE(SUM(cost_total), 0)
                            AS initial_cost_total,

                        COALESCE(SUM(cost_left), 0)
                            AS cost_total,

                        COALESCE(
                            SUM(cost_left) FILTER (
                                WHERE is_active
                                  AND expiry_status = 'expired'
                            ),
                            0
                        ) AS expired_cost_total,

                        COALESCE(
                            SUM(cost_left) FILTER (
                                WHERE is_active
                                  AND expiry_status = 'expiring'
                            ),
                            0
                        ) AS expiring_cost_total

                    FROM filtered
                ),

                paginated AS (
                    SELECT *
                    FROM filtered
                    ORDER BY
                        category_name NULLS LAST,
                        material_name,
                        arrived_at,
                        batch_id

                    LIMIT p_per_page
                    OFFSET (
                        (p_page::bigint - 1) * p_per_page
                    )
                )

                SELECT jsonb_build_object(
                    'data',
                    COALESCE(
                        (
                            SELECT jsonb_agg(
                                to_jsonb(p)
                                ORDER BY
                                    p.category_name NULLS LAST,
                                    p.material_name,
                                    p.arrived_at,
                                    p.batch_id
                            )
                            FROM paginated p
                        ),
                        '[]'::jsonb
                    ),

                    'summary',
                    to_jsonb(s),

                    'report_date',
                    v_report_date,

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
            DROP FUNCTION IF EXISTS core.get_store_batches_report(
                text,
                bigint,
                date,
                bigint,
                text,
                boolean,
                bigint,
                text,
                boolean,
                integer,
                integer
            );
            SQL);
    }
};