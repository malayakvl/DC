<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_losses_core(
                p_schema text,
                p_store_id bigint,
                p_date_from date,
                p_date_to date,
                p_material_id bigint DEFAULT NULL
            )
            RETURNS TABLE(
                movement_id bigint,
                store_id bigint,
                material_id bigint,
                material_name text,
                category_id bigint,
                category_name text,
                batch_id bigint,
                is_instrument boolean,
                loss_type text,
                qty numeric,
                fact_qty numeric,
                uses_qty numeric,
                unit_name text,
                unit_short_name text,
                weight_unit_name text,
                weight_unit_short_name text,
                cost_amount numeric,
                document_type text,
                document_id bigint,
                act_item_id bigint,
                created_at timestamp without time zone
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
                    FROM pg_namespace n
                    WHERE n.nspname = p_schema
                ) THEN
                    RAISE EXCEPTION 'Clinic schema does not exist'
                        USING ERRCODE = '22023';
                END IF;

                IF p_store_id IS NULL OR p_store_id <= 0 THEN
                    RAISE EXCEPTION 'Invalid store ID'
                        USING ERRCODE = '22023';
                END IF;

                IF p_date_from IS NULL
                    OR p_date_to IS NULL
                    OR NOT isfinite(p_date_from)
                    OR NOT isfinite(p_date_to)
                    OR p_date_from > p_date_to
                THEN
                    RAISE EXCEPTION 'Invalid report period'
                        USING ERRCODE = '22023';
                END IF;

                IF p_material_id IS NOT NULL
                    AND p_material_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid material ID'
                        USING ERRCODE = '22023';
                END IF;

                --------------------------------------------------
                -- 2. Loss operations
                --------------------------------------------------

                RETURN QUERY EXECUTE format($sql$

                    SELECT
                        sm.id AS movement_id,
                        sm.store_id,
                        sm.material_id,
                        mat.name::text AS material_name,
                        mat.category_id::bigint,
                        cat.name::text AS category_name,
                        sm.batch_id,
                        f.is_instrument,

                        'instrument_breakage'::text AS loss_type,

                        sm.qty,
                        sm.fact_qty,
                        sm.uses_qty,

                        u.name::text AS unit_name,
                        u.short_name::text AS unit_short_name,
                        wu.name::text AS weight_unit_name,
                        wu.short_name::text AS weight_unit_short_name,

                        sm.cost_amount,

                        sm.document_type::text,
                        sm.document_id,
                        sm.act_item_id,
                        sm.created_at

                    FROM %1$I.store_movements sm

                    JOIN %1$I.act_material_financials f
                      ON f.movement_id = sm.id
                     AND f.material_id = sm.material_id
                     AND f.batch_id = sm.batch_id

                    JOIN %1$I.materials mat
                      ON mat.id = sm.material_id

                    LEFT JOIN %1$I.material_categories cat
                      ON cat.id = mat.category_id

                    LEFT JOIN %1$I.units u
                      ON u.id = mat.unit_id

                    LEFT JOIN %1$I.units wu
                      ON wu.id = mat.weightunit_id

                    WHERE sm.store_id = $1

                      AND sm.direction = -1
                      AND sm.document_type = 'act'

                      AND f.operation = 'write_off'
                      AND f.is_instrument = TRUE

                      AND sm.created_at >= $2::timestamp
                      AND sm.created_at < (
                          $3::timestamp + INTERVAL '1 day'
                      )

                      AND (
                          $4 IS NULL
                          OR sm.material_id = $4
                      )

                    ORDER BY
                        sm.created_at DESC,
                        sm.id DESC

                $sql$, p_schema)

                USING
                    p_store_id,
                    p_date_from,
                    p_date_to,
                    p_material_id;

            END;
            $function$;

        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

            DROP FUNCTION IF EXISTS core.get_store_losses_core(
                text,
                bigint,
                date,
                date,
                bigint
            ) RESTRICT;

        SQL);
    }
};