<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

CREATE OR REPLACE FUNCTION core.get_store_turnover_report(
    p_schema text,
    p_store_id bigint,
    p_date_from date,
    p_date_to date,
    p_category_id bigint DEFAULT NULL,
    p_search text DEFAULT NULL,
    p_is_instrument boolean DEFAULT NULL,
    p_hide_inactive boolean DEFAULT true,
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

    IF p_date_from IS NULL
        OR p_date_to IS NULL
        OR NOT isfinite(p_date_from)
        OR NOT isfinite(p_date_to)
        OR p_date_from > p_date_to
    THEN
        RAISE EXCEPTION 'Invalid report period';
    END IF;

    IF p_category_id IS NOT NULL
        AND p_category_id <= 0
    THEN
        RAISE EXCEPTION 'Invalid category ID';
    END IF;

    IF p_page IS NULL
        OR p_page < 1
        OR p_per_page IS NULL
        OR p_per_page NOT BETWEEN 1 AND 100
    THEN
        RAISE EXCEPTION 'Invalid pagination parameters';
    END IF;

    WITH source_data AS MATERIALIZED (
        SELECT
            t.*,

            (
                t.income_qty <> 0
                OR t.outcome_qty <> 0
                OR t.income_fact_qty <> 0
                OR t.outcome_fact_qty <> 0
                OR t.income_uses <> 0
                OR t.outcome_uses <> 0
                OR t.income_cost <> 0
                OR t.outcome_cost <> 0
            ) AS has_movements,

            (
                t.opening_qty <> 0
                OR t.opening_fact_qty <> 0
                OR t.opening_uses <> 0
                OR t.opening_cost <> 0
            ) AS has_opening_balance,

            (
                t.closing_qty <> 0
                OR t.closing_fact_qty <> 0
                OR t.closing_uses <> 0
                OR t.closing_cost <> 0
            ) AS has_closing_balance

        FROM core.get_store_turnover(
            p_schema,
            p_store_id,
            p_date_from,
            p_date_to
        ) t
    ),

    filtered AS MATERIALIZED (
        SELECT t.*
        FROM source_data t
        WHERE
            (
                p_category_id IS NULL
                OR t.category_id = p_category_id
            )

            AND (
                NULLIF(BTRIM(p_search), '') IS NULL
                OR STRPOS(
                    LOWER(t.material_name),
                    LOWER(BTRIM(p_search))
                ) > 0
            )

            AND (
                p_is_instrument IS NULL
                OR t.is_instrument = p_is_instrument
            )

            AND (
                NOT COALESCE(p_hide_inactive, true)
                OR t.has_movements
                OR t.has_opening_balance
                OR t.has_closing_balance
            )
    ),

    summary AS (
        SELECT
            COUNT(*) AS materials_count,

            COUNT(*) FILTER (
                WHERE is_instrument
            ) AS instruments_count,

            COUNT(*) FILTER (
                WHERE NOT is_instrument
            ) AS consumables_count,

            COUNT(*) FILTER (
                WHERE has_movements
            ) AS materials_with_movements_count,

            COUNT(*) FILTER (
                WHERE NOT has_movements
            ) AS materials_without_movements_count,

            COUNT(*) FILTER (
                WHERE has_opening_balance
            ) AS opening_balance_count,

            COUNT(*) FILTER (
                WHERE has_closing_balance
            ) AS closing_balance_count,

            COALESCE(
                SUM(opening_cost), 0
            ) AS opening_cost,

            COALESCE(
                SUM(income_cost), 0
            ) AS income_cost,

            COALESCE(
                SUM(outcome_cost), 0
            ) AS outcome_cost,

            COALESCE(
                SUM(closing_cost), 0
            ) AS closing_cost

        FROM filtered
    ),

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

        'period',
        jsonb_build_object(
            'date_from', p_date_from,
            'date_to', p_date_to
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
                    s.materials_count::numeric
                    / p_per_page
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
DROP FUNCTION IF EXISTS core.get_store_turnover_report(
    text,
    bigint,
    date,
    date,
    bigint,
    text,
    boolean,
    boolean,
    integer,
    integer
);
SQL);
    }
};