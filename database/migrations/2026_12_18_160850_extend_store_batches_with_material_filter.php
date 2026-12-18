<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_batches(
                p_schema text,
                p_store_id bigint,
                p_as_of date,
                p_material_id bigint
            )
            RETURNS TABLE (
                batch_id bigint,
                store_id bigint,
                material_id bigint,
                material_name text,
                category_id bigint,
                category_name text,
                is_instrument boolean,
                arrived_at date,
                expiry_date date,
                supplier_id bigint,
                supplier_name text,
                invoice_id bigint,
                source_type text,
                source_id bigint,
                source_item_id bigint,
                parent_batch_id bigint,
                qty numeric,
                qty_left numeric,
                unit_name text,
                unit_short_name text,
                fact_qty numeric,
                fact_qty_left numeric,
                weight_unit_name text,
                weight_unit_short_name text,
                uses_total numeric,
                uses_left numeric,
                price_per_unit numeric,
                cost_total numeric,
                cost_left numeric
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

                IF p_material_id IS NOT NULL
                    AND p_material_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid material ID';
                END IF;

                --------------------------------------------------
                -- 2. Calculate batch balances
                --------------------------------------------------

                RETURN QUERY EXECUTE format($sql$

                    WITH balances AS MATERIALIZED (

                        -- Current balances

                        SELECT
                            b.id AS batch_id,
                            b.store_id,
                            b.material_id,
                            b.qty_left,
                            b.fact_qty_left,
                            COALESCE(b.uses_left, 0) AS uses_left,
                            b.cost_left

                        FROM %1$I.store_batches b

                        WHERE b.store_id = $1
                          AND $2 IS NULL
                          AND (
                              $4 IS NULL
                              OR b.material_id = $4
                          )

                        UNION ALL

                        -- Historical balances

                        SELECT
                            t.batch_id,
                            t.store_id,
                            t.material_id,
                            t.closing_qty,
                            t.closing_fact_qty,
                            t.closing_uses,
                            t.closing_cost

                        FROM core.get_store_turnover_core(
                            $3,
                            $1,
                            $2,
                            $2,
                            $4
                        ) t

                        WHERE $2 IS NOT NULL
                    )

                    --------------------------------------------------
                    -- 3. Batch metadata
                    --------------------------------------------------

                    SELECT
                        b.id,
                        b.store_id,
                        b.material_id,
                        mat.name::text,
                        mat.category_id::bigint,
                        cat.name::text,
                        mat.is_instrument,

                        b.arrived_at,
                        b.expiry_date,
                        b.supplier_id,
                        sup.name::text,

                        b.invoice_id,
                        b.source_type::text,
                        b.source_id,
                        b.source_item_id,
                        b.parent_batch_id,

                        b.qty,
                        bal.qty_left,
                        u.name::text,
                        u.short_name::text,

                        b.fact_qty,
                        bal.fact_qty_left,
                        wu.name::text,
                        wu.short_name::text,

                        COALESCE(b.uses_total, 0),
                        bal.uses_left,

                        b.price_per_unit,
                        b.cost_total,
                        bal.cost_left

                    FROM balances bal

                    JOIN %1$I.store_batches b
                      ON b.id = bal.batch_id
                     AND b.store_id = bal.store_id
                     AND b.material_id = bal.material_id

                    JOIN %1$I.materials mat
                      ON mat.id = b.material_id

                    LEFT JOIN %1$I.material_categories cat
                      ON cat.id = mat.category_id

                    LEFT JOIN %1$I.suppliers sup
                      ON sup.id = b.supplier_id

                    LEFT JOIN %1$I.units u
                      ON u.id = mat.unit_id

                    LEFT JOIN %1$I.units wu
                      ON wu.id = mat.weightunit_id

                    ORDER BY
                        cat.name NULLS LAST,
                        mat.name,
                        b.arrived_at,
                        b.id

                $sql$, p_schema)

                USING
                    p_store_id,
                    p_as_of,
                    p_schema,
                    p_material_id;

            END;
            $function$;


            --------------------------------------------------
            -- Backward-compatible wrapper
            --------------------------------------------------

            CREATE OR REPLACE FUNCTION core.get_store_batches(
                p_schema text,
                p_store_id bigint,
                p_as_of date DEFAULT NULL
            )
            RETURNS TABLE (
                batch_id bigint,
                store_id bigint,
                material_id bigint,
                material_name text,
                category_id bigint,
                category_name text,
                is_instrument boolean,
                arrived_at date,
                expiry_date date,
                supplier_id bigint,
                supplier_name text,
                invoice_id bigint,
                source_type text,
                source_id bigint,
                source_item_id bigint,
                parent_batch_id bigint,
                qty numeric,
                qty_left numeric,
                unit_name text,
                unit_short_name text,
                fact_qty numeric,
                fact_qty_left numeric,
                weight_unit_name text,
                weight_unit_short_name text,
                uses_total numeric,
                uses_left numeric,
                price_per_unit numeric,
                cost_total numeric,
                cost_left numeric
            )
            LANGUAGE sql
            STABLE
            SECURITY INVOKER
            AS $function$

                SELECT *
                FROM core.get_store_batches(
                    p_schema,
                    p_store_id,
                    p_as_of,
                    NULL::bigint
                );

            $function$;

        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

            --------------------------------------------------
            -- Restore original three-argument implementation
            --------------------------------------------------

            CREATE OR REPLACE FUNCTION core.get_store_batches(
                p_schema text,
                p_store_id bigint,
                p_as_of date DEFAULT NULL
            )
            RETURNS TABLE (
                batch_id bigint,
                store_id bigint,
                material_id bigint,
                material_name text,
                category_id bigint,
                category_name text,
                is_instrument boolean,
                arrived_at date,
                expiry_date date,
                supplier_id bigint,
                supplier_name text,
                invoice_id bigint,
                source_type text,
                source_id bigint,
                source_item_id bigint,
                parent_batch_id bigint,
                qty numeric,
                qty_left numeric,
                unit_name text,
                unit_short_name text,
                fact_qty numeric,
                fact_qty_left numeric,
                weight_unit_name text,
                weight_unit_short_name text,
                uses_total numeric,
                uses_left numeric,
                price_per_unit numeric,
                cost_total numeric,
                cost_left numeric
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

                IF p_as_of IS NOT NULL
                    AND NOT isfinite(p_as_of)
                THEN
                    RAISE EXCEPTION 'Invalid report date';
                END IF;

                RETURN QUERY EXECUTE format($sql$

                    WITH balances AS MATERIALIZED (
                        SELECT
                            b.id AS batch_id,
                            b.store_id,
                            b.material_id,
                            b.qty_left,
                            b.fact_qty_left,
                            COALESCE(b.uses_left, 0) AS uses_left,
                            b.cost_left
                        FROM %1$I.store_batches b
                        WHERE b.store_id = $1
                          AND $2 IS NULL

                        UNION ALL

                        SELECT
                            t.batch_id,
                            t.store_id,
                            t.material_id,
                            t.closing_qty,
                            t.closing_fact_qty,
                            t.closing_uses,
                            t.closing_cost
                        FROM core.get_store_turnover_core(
                            $3, $1, $2, $2
                        ) t
                        WHERE $2 IS NOT NULL
                    )

                    SELECT
                        b.id,
                        b.store_id,
                        b.material_id,
                        mat.name::text,
                        mat.category_id::bigint,
                        cat.name::text,
                        mat.is_instrument,

                        b.arrived_at,
                        b.expiry_date,
                        b.supplier_id,
                        sup.name::text,

                        b.invoice_id,
                        b.source_type::text,
                        b.source_id,
                        b.source_item_id,
                        b.parent_batch_id,

                        b.qty,
                        bal.qty_left,
                        u.name::text,
                        u.short_name::text,

                        b.fact_qty,
                        bal.fact_qty_left,
                        wu.name::text,
                        wu.short_name::text,

                        COALESCE(b.uses_total, 0),
                        bal.uses_left,

                        b.price_per_unit,
                        b.cost_total,
                        bal.cost_left

                    FROM balances bal

                    JOIN %1$I.store_batches b
                      ON b.id = bal.batch_id
                     AND b.store_id = bal.store_id
                     AND b.material_id = bal.material_id

                    JOIN %1$I.materials mat
                      ON mat.id = b.material_id

                    LEFT JOIN %1$I.material_categories cat
                      ON cat.id = mat.category_id

                    LEFT JOIN %1$I.suppliers sup
                      ON sup.id = b.supplier_id

                    LEFT JOIN %1$I.units u
                      ON u.id = mat.unit_id

                    LEFT JOIN %1$I.units wu
                      ON wu.id = mat.weightunit_id

                    ORDER BY
                        cat.name NULLS LAST,
                        mat.name,
                        b.arrived_at,
                        b.id

                $sql$, p_schema)

                USING p_store_id, p_as_of, p_schema;

            END;
            $function$;


            --------------------------------------------------
            -- Remove four-argument overload
            --------------------------------------------------

            DROP FUNCTION IF EXISTS core.get_store_batches(
                text,
                bigint,
                date,
                bigint
            );

        SQL);
    }
};