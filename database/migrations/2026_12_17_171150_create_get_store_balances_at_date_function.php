<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_balances_at_date(
                p_schema text,
                p_store_id bigint,
                p_as_of date
            )
            RETURNS TABLE (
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

                --------------------------------------------------
                -- 1. Validate parameters
                --------------------------------------------------

                IF p_schema IS NULL
                    OR p_schema !~ '^clinic_[1-9][0-9]*$'
                THEN
                    RAISE EXCEPTION 'Invalid clinic schema';
                END IF;

                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_namespace
                    WHERE nspname = p_schema
                ) THEN
                    RAISE EXCEPTION 'Clinic schema does not exist';
                END IF;

                IF p_store_id IS NULL OR p_store_id <= 0 THEN
                    RAISE EXCEPTION 'Invalid store ID';
                END IF;

                IF p_as_of IS NULL OR NOT isfinite(p_as_of) THEN
                    RAISE EXCEPTION 'Invalid report date';
                END IF;

                --------------------------------------------------
                -- 2. Calculate historical balances
                --------------------------------------------------

                RETURN QUERY EXECUTE format($sql$

                    WITH material_totals AS (
                        SELECT
                            t.store_id,
                            t.material_id,

                            SUM(t.closing_qty) AS qty,
                            SUM(t.closing_fact_qty) AS fact_qty,
                            SUM(t.closing_uses) AS uses_left,
                            SUM(t.closing_cost) AS cost_left,

                            COUNT(*) FILTER (
                                WHERE t.closing_qty > 0
                                   OR t.closing_fact_qty > 0
                                   OR t.closing_uses > 0
                                   OR t.closing_cost > 0
                            ) AS batches_count

                        FROM core.get_store_turnover_core(
                            $1,
                            $2,
                            $3,
                            $3
                        ) t

                        GROUP BY
                            t.store_id,
                            t.material_id
                    )

                    SELECT
                        mt.store_id,
                        mt.material_id,
                        mat.name::text,
                        mat.category_id::bigint,
                        cat.name::text,
                        mat.is_instrument,

                        mt.qty,
                        mt.fact_qty,

                        u.name::text,
                        wu.name::text,

                        mt.uses_left,
                        mt.cost_left,
                        mt.batches_count

                    FROM material_totals mt

                    JOIN %1$I.materials mat
                        ON mat.id = mt.material_id

                    LEFT JOIN %1$I.material_categories cat
                        ON cat.id = mat.category_id

                    LEFT JOIN %1$I.units u
                        ON u.id = mat.unit_id

                    LEFT JOIN %1$I.units wu
                        ON wu.id = mat.weightunit_id

                    ORDER BY
                        cat.name NULLS LAST,
                        mat.name,
                        mat.id

                $sql$, p_schema)

                USING p_schema, p_store_id, p_as_of;

            END;
            $function$;

        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

            DROP FUNCTION IF EXISTS core.get_store_balances_at_date(
                text,
                bigint,
                date
            );

        SQL);
    }
};