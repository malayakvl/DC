<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sqlFunction = <<<'SQL'
CREATE OR REPLACE FUNCTION core.get_store_balances(
    p_schema text,
    p_store_id bigint
)
RETURNS TABLE(
    store_id bigint,
    material_id bigint,
    material_name text,
    category_id bigint,
    category_name text,
    is_instrument boolean,
    qty numeric,
    fact_qty numeric,
    unit_name text,
    weight_unit_name text,
    uses_left numeric,
    cost_left numeric,
    batches_count bigint
)
LANGUAGE plpgsql
STABLE
SECURITY INVOKER
AS $function$
BEGIN

    RETURN QUERY EXECUTE format($sql$

        WITH batch_totals AS (
            SELECT
                b.material_id,
                SUM(b.uses_left) AS uses_left,
                SUM(b.cost_left) AS cost_left,
                COUNT(*) FILTER (
                    WHERE b.qty_left > 0
                       OR b.fact_qty_left > 0
                       OR b.uses_left > 0
                       OR b.cost_left > 0
                ) AS batches_count
            FROM %1$I.store_batches b
            WHERE b.store_id = $1
            GROUP BY b.material_id
        )

        SELECT
            sb.store_id,
            sb.material_id,
            mat.name::text,
            mat.category_id::bigint,
            cat.name::text,
            mat.is_instrument,
            COALESCE(sb.qty, 0),
            COALESCE(sb.fact_qty, 0),
            u.name::text,
            wu.name::text,
            COALESCE(bt.uses_left, 0),
            COALESCE(bt.cost_left, 0),
            COALESCE(bt.batches_count, 0)

        FROM %1$I.store_balances sb

        JOIN %1$I.materials mat
            ON mat.id = sb.material_id

        LEFT JOIN %1$I.material_categories cat
            ON cat.id = mat.category_id

        LEFT JOIN %1$I.units u
            ON u.id = mat.unit_id

        LEFT JOIN %1$I.units wu
            ON wu.id = mat.weightunit_id

        LEFT JOIN batch_totals bt
            ON bt.material_id = sb.material_id

        WHERE sb.store_id = $1

        ORDER BY
            cat.name,
            mat.name,
            mat.id

    $sql$, p_schema)

    USING p_store_id;

END;
$function$;
SQL;

        DB::statement($sqlFunction);
    }

    public function down(): void
    {
        DB::statement(
            'DROP FUNCTION IF EXISTS core.get_store_balances(text, bigint);'
        );
    }
};