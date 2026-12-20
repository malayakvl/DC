<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_store_instrument_resources(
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

                qty numeric,
                qty_left numeric,

                batches_count bigint,
                active_batches_count bigint,
                new_batches_count bigint,
                working_batches_count bigint,
                low_resource_batches_count bigint,
                depleted_batches_count bigint,
                unknown_batches_count bigint,

                uses_total numeric,
                uses_consumed numeric,
                uses_written_off numeric,
                uses_left numeric,

                resource_left_percent numeric,
                active_resource_left_percent numeric,
                min_active_resource_percent numeric,

                cost_total numeric,
                consumed_cost numeric,
                written_off_cost numeric,
                cost_left numeric
            )
            LANGUAGE sql
            STABLE
            SECURITY INVOKER
            AS $function$

                WITH classified AS MATERIALIZED (

                    SELECT
                        r.*,

                        core.get_instrument_resource_status(
                            r.qty_left,
                            r.uses_total,
                            r.uses_left
                        ) AS resource_status

                    FROM core.get_store_instrument_resource_details(
                        p_schema,
                        p_store_id,
                        p_as_of
                    ) r
                ),

                source_data AS (

                    SELECT
                        c.*,

                        (
                            c.resource_status IN (
                                'new',
                                'working',
                                'low_resource'
                            )
                        ) AS is_active

                    FROM classified c
                )

                SELECT
                    r.store_id,
                    r.material_id,
                    r.material_name,
                    r.category_id,
                    r.category_name,

                    SUM(r.qty),
                    SUM(r.qty_left),

                    COUNT(*) AS batches_count,

                    COUNT(*) FILTER (
                        WHERE r.is_active
                    ) AS active_batches_count,

                    COUNT(*) FILTER (
                        WHERE r.resource_status = 'new'
                    ) AS new_batches_count,

                    COUNT(*) FILTER (
                        WHERE r.resource_status = 'working'
                    ) AS working_batches_count,

                    COUNT(*) FILTER (
                        WHERE r.resource_status = 'low_resource'
                    ) AS low_resource_batches_count,

                    COUNT(*) FILTER (
                        WHERE r.resource_status = 'depleted'
                    ) AS depleted_batches_count,

                    COUNT(*) FILTER (
                        WHERE r.resource_status = 'unknown'
                    ) AS unknown_batches_count,

                    SUM(r.uses_total),
                    SUM(r.uses_consumed),
                    SUM(r.uses_written_off),
                    SUM(r.uses_left),

                    ROUND(
                        SUM(r.uses_left) * 100.0
                        / NULLIF(SUM(r.uses_total), 0),
                        2
                    ) AS resource_left_percent,

                    ROUND(
                        SUM(r.uses_left) FILTER (
                            WHERE r.is_active
                        ) * 100.0
                        / NULLIF(
                            SUM(r.uses_total) FILTER (
                                WHERE r.is_active
                            ),
                            0
                        ),
                        2
                    ) AS active_resource_left_percent,

                    MIN(r.resource_left_percent) FILTER (
                        WHERE r.is_active
                    ) AS min_active_resource_percent,

                    SUM(r.cost_total),
                    SUM(r.consumed_cost),
                    SUM(r.written_off_cost),
                    SUM(r.cost_left)

                FROM source_data r

                GROUP BY
                    r.store_id,
                    r.material_id,
                    r.material_name,
                    r.category_id,
                    r.category_name

                ORDER BY
                    r.category_name NULLS LAST,
                    r.material_name,
                    r.material_id;

            $function$;

        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

            DROP FUNCTION IF EXISTS core.get_store_instrument_resources(
                text,
                bigint,
                date
            );

        SQL);
    }
};