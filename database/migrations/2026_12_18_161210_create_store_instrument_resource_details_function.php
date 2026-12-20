<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_instrument_resource_details(
                p_schema text,
                p_store_id bigint,
                p_as_of date,
                p_material_id bigint
            )
            RETURNS TABLE (
                store_id bigint,
                material_id bigint,
                material_name text,
                category_id bigint,
                category_name text,
                batch_id bigint,
                arrived_at date,

                qty numeric,
                qty_left numeric,

                uses_total numeric,
                uses_consumed numeric,
                uses_written_off numeric,
                uses_left numeric,
                resource_left_percent numeric,

                cost_total numeric,
                consumed_cost numeric,
                written_off_cost numeric,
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
                    RAISE EXCEPTION 'Invalid clinic schema'
                        USING ERRCODE = '22023';
                END IF;

                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_namespace
                    WHERE nspname = p_schema
                ) THEN
                    RAISE EXCEPTION 'Clinic schema does not exist'
                        USING ERRCODE = '22023';
                END IF;

                IF p_store_id IS NULL OR p_store_id <= 0 THEN
                    RAISE EXCEPTION 'Invalid store id'
                        USING ERRCODE = '22023';
                END IF;

                IF p_as_of IS NOT NULL
                    AND NOT isfinite(p_as_of)
                THEN
                    RAISE EXCEPTION 'Invalid report date'
                        USING ERRCODE = '22023';
                END IF;

                IF p_material_id IS NOT NULL
                    AND p_material_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid material id'
                        USING ERRCODE = '22023';
                END IF;

                --------------------------------------------------
                -- 2. Instrument resource and cost
                --------------------------------------------------

                RETURN QUERY EXECUTE format($sql$

                    WITH batches AS MATERIALIZED (

                        SELECT b.*

                        FROM core.get_store_batches(
                            $1,
                            $2,
                            $3,
                            $4
                        ) b

                        WHERE b.is_instrument = true
                    ),

                    operations AS (

                        SELECT
                            sm.batch_id,

                            COALESCE(
                                SUM(sm.uses_qty)
                                FILTER (
                                    WHERE f.operation = 'consume'
                                ),
                                0
                            ) AS uses_consumed,

                            COALESCE(
                                SUM(sm.uses_qty)
                                FILTER (
                                    WHERE f.operation = 'write_off'
                                ),
                                0
                            ) AS uses_written_off,

                            COALESCE(
                                SUM(sm.cost_amount)
                                FILTER (
                                    WHERE f.operation = 'consume'
                                ),
                                0
                            ) AS consumed_cost,

                            COALESCE(
                                SUM(sm.cost_amount)
                                FILTER (
                                    WHERE f.operation = 'write_off'
                                ),
                                0
                            ) AS written_off_cost

                        FROM %1$I.store_movements sm

                        JOIN batches b
                          ON b.batch_id = sm.batch_id
                         AND b.store_id = sm.store_id
                         AND b.material_id = sm.material_id

                        JOIN %1$I.act_material_financials f
                          ON f.movement_id = sm.id

                        WHERE sm.store_id = $2
                          AND sm.direction = -1
                          AND sm.document_type = 'act'
                          AND (
                              $3 IS NULL
                              OR sm.created_at < $3 + INTERVAL '1 day'
                          )
                          AND (
                              $4 IS NULL
                              OR sm.material_id = $4
                          )

                        GROUP BY sm.batch_id
                    )

                    SELECT
                        b.store_id,
                        b.material_id,
                        b.material_name,
                        b.category_id,
                        b.category_name,
                        b.batch_id,
                        b.arrived_at,

                        b.qty,
                        b.qty_left,

                        b.uses_total,
                        COALESCE(o.uses_consumed, 0),
                        COALESCE(o.uses_written_off, 0),
                        b.uses_left,

                        ROUND(
                            b.uses_left * 100.0
                            / NULLIF(b.uses_total, 0),
                            2
                        ),

                        b.cost_total,
                        COALESCE(o.consumed_cost, 0),
                        COALESCE(o.written_off_cost, 0),
                        b.cost_left

                    FROM batches b

                    LEFT JOIN operations o
                      ON o.batch_id = b.batch_id

                    ORDER BY
                        b.category_name NULLS LAST,
                        b.material_name,
                        b.material_id,
                        b.batch_id

                $sql$, p_schema)

                USING
                    p_schema,
                    p_store_id,
                    p_as_of,
                    p_material_id;

            END;
            $function$;


            --------------------------------------------------
            -- Three-argument wrapper
            --------------------------------------------------

            CREATE OR REPLACE FUNCTION core.get_store_instrument_resource_details(
                p_schema text,
                p_store_id bigint,
                p_as_of date DEFAULT NULL
            )
            RETURNS TABLE (
                store_id bigint,
                material_id bigint,
                material_name text,
                category_id bigint,
                category_name text,
                batch_id bigint,
                arrived_at date,

                qty numeric,
                qty_left numeric,

                uses_total numeric,
                uses_consumed numeric,
                uses_written_off numeric,
                uses_left numeric,
                resource_left_percent numeric,

                cost_total numeric,
                consumed_cost numeric,
                written_off_cost numeric,
                cost_left numeric
            )
            LANGUAGE sql
            STABLE
            SECURITY INVOKER
            AS $function$

                SELECT *
                FROM core.get_store_instrument_resource_details(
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

            DROP FUNCTION IF EXISTS core.get_store_instrument_resource_details(
                text,
                bigint,
                date
            );

            DROP FUNCTION IF EXISTS core.get_store_instrument_resource_details(
                text,
                bigint,
                date,
                bigint
            );

        SQL);
    }
};