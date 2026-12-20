<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

CREATE OR REPLACE FUNCTION core.get_store_turnover_details(
    p_schema text,
    p_store_id bigint,
    p_material_id bigint,
    p_date_from date,
    p_date_to date
)
RETURNS TABLE (
    movement_id bigint,
    store_id bigint,
    material_id bigint,
    batch_id bigint,
    movement_date timestamp without time zone,
    document_type text,
    document_id bigint,
    act_item_id bigint,
    direction integer,
    qty numeric,
    fact_qty numeric,
    uses_qty numeric,
    price_per_unit numeric,
    cost_amount numeric,
    running_qty numeric,
    running_fact_qty numeric,
    running_uses numeric,
    running_cost numeric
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

    IF p_material_id IS NULL OR p_material_id <= 0 THEN
        RAISE EXCEPTION 'Invalid material ID';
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

        WITH opening AS (
            SELECT
                COALESCE(
                    SUM(m.direction * m.qty), 0
                ) AS opening_qty,

                COALESCE(
                    SUM(m.direction * m.fact_qty), 0
                ) AS opening_fact_qty,

                COALESCE(
                    SUM(m.direction * m.uses_qty), 0
                ) AS opening_uses,

                COALESCE(
                    SUM(m.direction * m.cost_amount), 0
                ) AS opening_cost

            FROM %1$I.store_movements m

            WHERE m.store_id = $1
                AND m.material_id = $2
                AND m.created_at < $3
        ),

        movements AS (
            SELECT m.*
            FROM %1$I.store_movements m
            WHERE m.store_id = $1
                AND m.material_id = $2
                AND m.created_at >= $3
                AND m.created_at < $4 + INTERVAL '1 day'
        )

        SELECT
            m.id,
            m.store_id,
            m.material_id,
            m.batch_id,
            m.created_at,
            m.document_type::text,
            m.document_id,
            m.act_item_id,
            m.direction::integer,
            m.qty,
            m.fact_qty,
            m.uses_qty,
            m.price_per_unit,
            m.cost_amount,

            o.opening_qty
                + SUM(m.direction * m.qty)
                    OVER movement_order,

            o.opening_fact_qty
                + SUM(m.direction * m.fact_qty)
                    OVER movement_order,

            o.opening_uses
                + SUM(m.direction * m.uses_qty)
                    OVER movement_order,

            o.opening_cost
                + SUM(m.direction * m.cost_amount)
                    OVER movement_order

        FROM movements m

        CROSS JOIN opening o

        WINDOW movement_order AS (
            ORDER BY m.created_at, m.id
            ROWS BETWEEN UNBOUNDED PRECEDING
                AND CURRENT ROW
        )

        ORDER BY
            m.created_at,
            m.id

    $sql$, p_schema)

    USING
        p_store_id,
        p_material_id,
        p_date_from,
        p_date_to;

END;
$function$;

SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP FUNCTION IF EXISTS core.get_store_turnover_details(
    text, bigint, bigint, date, date
);
SQL);
    }
};