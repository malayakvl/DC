<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

CREATE OR REPLACE FUNCTION core.get_store_turnover(
    p_schema text,
    p_store_id bigint,
    p_date_from date,
    p_date_to date
)
RETURNS TABLE (
    store_id bigint,
    material_id bigint,
    material_name text,
    category_id bigint,
    category_name text,
    is_instrument boolean,

    unit_name text,
    unit_short_name text,
    weight_unit_name text,
    weight_unit_short_name text,

    opening_qty numeric,
    income_qty numeric,
    outcome_qty numeric,
    closing_qty numeric,

    opening_fact_qty numeric,
    income_fact_qty numeric,
    outcome_fact_qty numeric,
    closing_fact_qty numeric,

    opening_uses numeric,
    income_uses numeric,
    outcome_uses numeric,
    closing_uses numeric,

    opening_cost numeric,
    income_cost numeric,
    outcome_cost numeric,
    closing_cost numeric
)
LANGUAGE plpgsql
STABLE
SECURITY INVOKER
AS $function$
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

    RETURN QUERY EXECUTE format($sql$

        WITH turnover AS (
            SELECT
                t.store_id,
                t.material_id,

                SUM(t.opening_qty) AS opening_qty,
                SUM(t.income_qty) AS income_qty,
                SUM(t.outcome_qty) AS outcome_qty,
                SUM(t.closing_qty) AS closing_qty,

                SUM(t.opening_fact_qty) AS opening_fact_qty,
                SUM(t.income_fact_qty) AS income_fact_qty,
                SUM(t.outcome_fact_qty) AS outcome_fact_qty,
                SUM(t.closing_fact_qty) AS closing_fact_qty,

                SUM(t.opening_uses) AS opening_uses,
                SUM(t.income_uses) AS income_uses,
                SUM(t.outcome_uses) AS outcome_uses,
                SUM(t.closing_uses) AS closing_uses,

                SUM(t.opening_cost) AS opening_cost,
                SUM(t.income_cost) AS income_cost,
                SUM(t.outcome_cost) AS outcome_cost,
                SUM(t.closing_cost) AS closing_cost

            FROM core.get_store_turnover_core(
                $1, $2, $3, $4
            ) t

            GROUP BY
                t.store_id,
                t.material_id
        )

        SELECT
            t.store_id,
            t.material_id,
            mat.name::text,
            mat.category_id::bigint,
            cat.name::text,
            mat.is_instrument,

            u.name::text,
            u.short_name::text,
            wu.name::text,
            wu.short_name::text,

            t.opening_qty,
            t.income_qty,
            t.outcome_qty,
            t.closing_qty,

            t.opening_fact_qty,
            t.income_fact_qty,
            t.outcome_fact_qty,
            t.closing_fact_qty,

            t.opening_uses,
            t.income_uses,
            t.outcome_uses,
            t.closing_uses,

            t.opening_cost,
            t.income_cost,
            t.outcome_cost,
            t.closing_cost

        FROM turnover t

        JOIN %1$I.materials mat
            ON mat.id = t.material_id

        LEFT JOIN %1$I.material_categories cat
            ON cat.id = mat.category_id

        LEFT JOIN %1$I.units u
            ON u.id = mat.unit_id

        LEFT JOIN %1$I.units wu
            ON wu.id = mat.weightunit_id

        ORDER BY
            cat.name NULLS LAST,
            mat.name,
            t.material_id

    $sql$, p_schema)

    USING
        p_schema,
        p_store_id,
        p_date_from,
        p_date_to;

END;
$function$;

SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP FUNCTION IF EXISTS core.get_store_turnover(
    text, bigint, date, date
);
SQL);
    }
};