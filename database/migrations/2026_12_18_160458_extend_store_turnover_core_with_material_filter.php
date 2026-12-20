<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_turnover_core(
                p_schema text,
                p_store_id bigint,
                p_date_from date,
                p_date_to date,
                p_material_id bigint
            )
            RETURNS TABLE (
                store_id bigint,
                material_id bigint,
                batch_id bigint,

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

                IF p_date_from IS NULL
                    OR p_date_to IS NULL
                    OR NOT isfinite(p_date_from)
                    OR NOT isfinite(p_date_to)
                    OR p_date_from > p_date_to
                THEN
                    RAISE EXCEPTION 'Invalid report period';
                END IF;

                IF p_material_id IS NOT NULL
                    AND p_material_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid material ID';
                END IF;

                --------------------------------------------------
                -- 2. Calculate stock turnover
                --------------------------------------------------

                RETURN QUERY EXECUTE format($sql$

                    WITH movements AS (
                        SELECT
                            m.*,
                            m.created_at < $2 AS is_opening
                        FROM %I.store_movements m
                        WHERE m.store_id = $1
                          AND m.created_at < $3 + INTERVAL '1 day'
                          AND (
                              $4 IS NULL
                              OR m.material_id = $4
                          )
                    )

                    SELECT
                        m.store_id,
                        m.material_id,
                        m.batch_id,

                        -- Quantity

                        COALESCE(SUM(m.direction * m.qty)
                            FILTER (WHERE m.is_opening), 0),

                        COALESCE(SUM(m.qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = 1), 0),

                        COALESCE(SUM(m.qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = -1), 0),

                        SUM(m.direction * m.qty),

                        -- Actual quantity

                        COALESCE(SUM(m.direction * m.fact_qty)
                            FILTER (WHERE m.is_opening), 0),

                        COALESCE(SUM(m.fact_qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = 1), 0),

                        COALESCE(SUM(m.fact_qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = -1), 0),

                        SUM(m.direction * m.fact_qty),

                        -- Instrument resource

                        COALESCE(SUM(m.direction * m.uses_qty)
                            FILTER (WHERE m.is_opening), 0),

                        COALESCE(SUM(m.uses_qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = 1), 0),

                        COALESCE(SUM(m.uses_qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = -1), 0),

                        SUM(m.direction * m.uses_qty),

                        -- Stock cost

                        COALESCE(SUM(m.direction * m.cost_amount)
                            FILTER (WHERE m.is_opening), 0),

                        COALESCE(SUM(m.cost_amount)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = 1), 0),

                        COALESCE(SUM(m.cost_amount)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = -1), 0),

                        SUM(m.direction * m.cost_amount)

                    FROM movements m

                    GROUP BY
                        m.store_id,
                        m.material_id,
                        m.batch_id

                    ORDER BY
                        m.material_id,
                        m.batch_id

                $sql$, p_schema)

                USING
                    p_store_id,
                    p_date_from,
                    p_date_to,
                    p_material_id;

            END;
            $function$;


            --------------------------------------------------
            -- Backward-compatible wrapper
            --------------------------------------------------

            CREATE OR REPLACE FUNCTION core.get_store_turnover_core(
                p_schema text,
                p_store_id bigint,
                p_date_from date,
                p_date_to date
            )
            RETURNS TABLE (
                store_id bigint,
                material_id bigint,
                batch_id bigint,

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
            LANGUAGE sql
            STABLE
            SECURITY INVOKER
            AS $function$

                SELECT *
                FROM core.get_store_turnover_core(
                    p_schema,
                    p_store_id,
                    p_date_from,
                    p_date_to,
                    NULL::bigint
                );

            $function$;

        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

            --------------------------------------------------
            -- Restore original four-argument implementation
            --------------------------------------------------

            CREATE OR REPLACE FUNCTION core.get_store_turnover_core(
                p_schema text,
                p_store_id bigint,
                p_date_from date,
                p_date_to date
            )
            RETURNS TABLE (
                store_id bigint,
                material_id bigint,
                batch_id bigint,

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

                IF p_date_from IS NULL
                    OR p_date_to IS NULL
                    OR NOT isfinite(p_date_from)
                    OR NOT isfinite(p_date_to)
                    OR p_date_from > p_date_to
                THEN
                    RAISE EXCEPTION 'Invalid report period';
                END IF;

                --------------------------------------------------
                -- 2. Calculate stock turnover
                --------------------------------------------------

                RETURN QUERY EXECUTE format($sql$

                    WITH movements AS (
                        SELECT
                            m.*,
                            m.created_at < $2 AS is_opening
                        FROM %I.store_movements m
                        WHERE m.store_id = $1
                          AND m.created_at < $3 + INTERVAL '1 day'
                    )

                    SELECT
                        m.store_id,
                        m.material_id,
                        m.batch_id,

                        -- Quantity

                        COALESCE(SUM(m.direction * m.qty)
                            FILTER (WHERE m.is_opening), 0),

                        COALESCE(SUM(m.qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = 1), 0),

                        COALESCE(SUM(m.qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = -1), 0),

                        SUM(m.direction * m.qty),

                        -- Actual quantity

                        COALESCE(SUM(m.direction * m.fact_qty)
                            FILTER (WHERE m.is_opening), 0),

                        COALESCE(SUM(m.fact_qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = 1), 0),

                        COALESCE(SUM(m.fact_qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = -1), 0),

                        SUM(m.direction * m.fact_qty),

                        -- Instrument resource

                        COALESCE(SUM(m.direction * m.uses_qty)
                            FILTER (WHERE m.is_opening), 0),

                        COALESCE(SUM(m.uses_qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = 1), 0),

                        COALESCE(SUM(m.uses_qty)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = -1), 0),

                        SUM(m.direction * m.uses_qty),

                        -- Stock cost

                        COALESCE(SUM(m.direction * m.cost_amount)
                            FILTER (WHERE m.is_opening), 0),

                        COALESCE(SUM(m.cost_amount)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = 1), 0),

                        COALESCE(SUM(m.cost_amount)
                            FILTER (WHERE NOT m.is_opening
                                AND m.direction = -1), 0),

                        SUM(m.direction * m.cost_amount)

                    FROM movements m

                    GROUP BY
                        m.store_id,
                        m.material_id,
                        m.batch_id

                    ORDER BY
                        m.material_id,
                        m.batch_id

                $sql$, p_schema)

                USING p_store_id, p_date_from, p_date_to;

            END;
            $function$;


            --------------------------------------------------
            -- Remove five-argument overload
            --------------------------------------------------

            DROP FUNCTION IF EXISTS core.get_store_turnover_core(
                text,
                bigint,
                date,
                date,
                bigint
            );

        SQL);
    }
};