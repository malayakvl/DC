<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_losses_details_report(
                p_schema text,
                p_store_id bigint,
                p_material_id bigint,
                p_date_from date,
                p_date_to date,
                p_loss_type text DEFAULT NULL,
                p_is_instrument boolean DEFAULT NULL,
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

                --------------------------------------------------
                -- 1. Validate parameters
                --------------------------------------------------

                IF p_material_id IS NULL
                    OR p_material_id <= 0
                THEN
                    RAISE EXCEPTION 'Invalid material ID'
                        USING ERRCODE = '22023';
                END IF;

                IF p_loss_type IS NOT NULL
                    AND p_loss_type NOT IN (
                        'instrument_breakage',
                        'expired',
                        'damaged',
                        'lost',
                        'inventory_shortage',
                        'other'
                    )
                THEN
                    RAISE EXCEPTION 'Invalid loss type'
                        USING ERRCODE = '22023';
                END IF;

                IF p_page IS NULL OR p_page < 1 THEN
                    RAISE EXCEPTION 'Invalid page'
                        USING ERRCODE = '22023';
                END IF;

                IF p_per_page IS NULL
                    OR p_per_page < 1
                    OR p_per_page > 100
                THEN
                    RAISE EXCEPTION 'Invalid per page'
                        USING ERRCODE = '22023';
                END IF;

                --------------------------------------------------
                -- 2. Material loss operations
                --------------------------------------------------

                WITH source_data AS MATERIALIZED (

                    SELECT l.*

                    FROM core.get_store_losses_core(
                        p_schema,
                        p_store_id,
                        p_date_from,
                        p_date_to,
                        p_material_id
                    ) l

                    WHERE (
                        p_loss_type IS NULL
                        OR l.loss_type = p_loss_type
                    )

                    AND (
                        p_is_instrument IS NULL
                        OR l.is_instrument = p_is_instrument
                    )

                ),

                --------------------------------------------------
                -- 3. Summary before pagination
                --------------------------------------------------

                summary AS (

                    SELECT
                        COUNT(*) AS operations_count,

                        COUNT(
                            DISTINCT (l.document_type, l.document_id)
                        ) FILTER (
                            WHERE l.document_type IS NOT NULL
                              AND l.document_id IS NOT NULL
                        ) AS documents_count,

                        COUNT(DISTINCT l.batch_id) AS batches_count,

                        COALESCE(SUM(l.qty), 0) AS qty,

                        COALESCE(SUM(l.fact_qty), 0) AS fact_qty,

                        COALESCE(SUM(l.uses_qty), 0) AS uses_qty,

                        COALESCE(
                            SUM(l.cost_amount), 0
                        ) AS loss_amount,

                        MIN(l.created_at) AS first_loss_at,

                        MAX(l.created_at) AS last_loss_at

                    FROM source_data l

                ),

                --------------------------------------------------
                -- 4. Pagination
                --------------------------------------------------

                paginated AS (

                    SELECT l.*

                    FROM source_data l

                    ORDER BY
                        l.created_at DESC,
                        l.movement_id DESC

                    LIMIT p_per_page

                    OFFSET (
                        (p_page::bigint - 1) * p_per_page
                    )

                )

                --------------------------------------------------
                -- 5. Build JSON response
                --------------------------------------------------

                SELECT jsonb_build_object(

                    'data',

                    COALESCE(
                        (
                            SELECT jsonb_agg(
                                to_jsonb(p)
                                ORDER BY
                                    p.created_at DESC,
                                    p.movement_id DESC
                            )
                            FROM paginated p
                        ),
                        '[]'::jsonb
                    ),

                    'summary', to_jsonb(s),

                    'store_id', p_store_id,
                    'material_id', p_material_id,

                    'date_from', p_date_from,
                    'date_to', p_date_to,

                    'pagination',

                    jsonb_build_object(
                        'current_page', p_page,
                        'per_page', p_per_page,
                        'total', s.operations_count,
                        'last_page',

                        GREATEST(
                            1,
                            CEIL(
                                s.operations_count::numeric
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

            DROP FUNCTION IF EXISTS core.get_store_losses_details_report(
                text,
                bigint,
                bigint,
                date,
                date,
                text,
                boolean,
                integer,
                integer
            ) RESTRICT;

        SQL);
    }
};