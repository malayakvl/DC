<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

CREATE OR REPLACE FUNCTION core.get_store_balances_report(
    p_schema text,
    p_store_id bigint,
    p_category_id bigint,
    p_search text,
    p_is_instrument boolean,
    p_hide_zero boolean,
    p_page integer,
    p_per_page integer,
    p_as_of date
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
        FROM pg_namespace
        WHERE nspname = p_schema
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

    IF p_page IS NULL
       OR p_page < 1
       OR p_per_page IS NULL
       OR p_per_page NOT BETWEEN 1 AND 100
    THEN
        RAISE EXCEPTION 'Invalid pagination parameters';
    END IF;

    WITH source_data AS MATERIALIZED (

        SELECT b.*
        FROM core.get_store_balances(
            p_schema,
            p_store_id
        ) b
        WHERE p_as_of IS NULL

        UNION ALL

        SELECT b.*
        FROM core.get_store_balances_at_date(
            p_schema,
            p_store_id,
            p_as_of
        ) b
        WHERE p_as_of IS NOT NULL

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
                NOT COALESCE(p_hide_zero, true)
                OR b.qty <> 0
                OR b.fact_qty <> 0
                OR b.uses_left <> 0
                OR b.cost_left <> 0
            )

    ),

    summary AS (

        SELECT
            COUNT(*) AS materials_count,

            COALESCE(
                SUM(cost_left), 0
            ) AS cost_total,

            COALESCE(
                SUM(batches_count), 0
            ) AS batches_count,

            COUNT(*) FILTER (
                WHERE is_instrument = true
            ) AS instruments_count,

            COUNT(*) FILTER (
                WHERE qty = 0
                  AND fact_qty = 0
                  AND uses_left = 0
                  AND cost_left = 0
            ) AS zero_balance_count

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

        'pagination',

        jsonb_build_object(
            'current_page', p_page,
            'per_page', p_per_page,
            'total', s.materials_count,
            'last_page', GREATEST(
                1,
                CEIL(
                    s.materials_count::numeric / p_per_page
                )::bigint
            )
        )

    )

    INTO v_result
    FROM summary s;

    RETURN v_result;

END;
$function$;


CREATE OR REPLACE FUNCTION core.get_store_balances_report(
    p_schema text,
    p_store_id bigint,
    p_category_id bigint DEFAULT NULL,
    p_search text DEFAULT NULL,
    p_is_instrument boolean DEFAULT NULL,
    p_hide_zero boolean DEFAULT true,
    p_page integer DEFAULT 1,
    p_per_page integer DEFAULT 25
)
RETURNS jsonb
LANGUAGE sql
STABLE
SECURITY INVOKER
AS $function$

    SELECT core.get_store_balances_report(
        p_schema,
        p_store_id,
        p_category_id,
        p_search,
        p_is_instrument,
        p_hide_zero,
        p_page,
        p_per_page,
        NULL::date
    );

$function$;

SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

CREATE OR REPLACE FUNCTION core.get_store_balances_report(
    p_schema text,
    p_store_id bigint,
    p_category_id bigint DEFAULT NULL,
    p_search text DEFAULT NULL,
    p_is_instrument boolean DEFAULT NULL,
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
BEGIN

    IF p_schema IS NULL
       OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION 'Invalid clinic schema';
    END IF;

    IF p_store_id IS NULL OR p_store_id <= 0 THEN
        RAISE EXCEPTION 'Invalid store ID';
    END IF;

    IF p_page IS NULL
       OR p_page < 1
       OR p_per_page IS NULL
       OR p_per_page NOT BETWEEN 1 AND 100
    THEN
        RAISE EXCEPTION 'Invalid pagination parameters';
    END IF;

    WITH filtered AS MATERIALIZED (

        SELECT b.*

        FROM core.get_store_balances(
            p_schema,
            p_store_id
        ) b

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
                NOT COALESCE(p_hide_zero, true)
                OR b.qty <> 0
                OR b.fact_qty <> 0
                OR b.uses_left <> 0
                OR b.cost_left <> 0
            )

    ),

    summary AS (

        SELECT
            COUNT(*) AS materials_count,

            COALESCE(
                SUM(cost_left), 0
            ) AS cost_total,

            COALESCE(
                SUM(batches_count), 0
            ) AS batches_count,

            COUNT(*) FILTER (
                WHERE is_instrument = true
            ) AS instruments_count,

            COUNT(*) FILTER (
                WHERE qty = 0
                  AND fact_qty = 0
                  AND uses_left = 0
                  AND cost_left = 0
            ) AS zero_balance_count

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

        'pagination',

        jsonb_build_object(
            'current_page', p_page,
            'per_page', p_per_page,
            'total', s.materials_count,
            'last_page', GREATEST(
                1,
                CEIL(
                    s.materials_count::numeric / p_per_page
                )::bigint
            )
        )

    )

    INTO v_result
    FROM summary s;

    RETURN v_result;

END;
$function$;


DROP FUNCTION IF EXISTS core.get_store_balances_report(
    text,
    bigint,
    bigint,
    text,
    boolean,
    boolean,
    integer,
    integer,
    date
);

SQL);
    }
};