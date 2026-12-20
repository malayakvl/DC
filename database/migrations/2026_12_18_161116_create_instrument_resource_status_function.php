<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

            CREATE OR REPLACE FUNCTION core.get_instrument_resource_status(
                p_qty_left numeric,
                p_uses_total numeric,
                p_uses_left numeric
            )
            RETURNS text
            LANGUAGE sql
            IMMUTABLE
            PARALLEL SAFE
            SECURITY INVOKER
            AS $function$

                SELECT CASE

                    WHEN p_qty_left IS NULL
                        OR p_uses_total IS NULL
                        OR p_uses_left IS NULL
                        OR p_qty_left < 0
                        OR p_uses_total <= 0
                        OR p_uses_left < 0
                        OR p_uses_left > p_uses_total
                    THEN 'unknown'

                    WHEN p_uses_left = 0
                        AND p_qty_left = 0
                    THEN 'depleted'

                    WHEN p_qty_left = 0
                        OR p_uses_left = 0
                    THEN 'unknown'

                    WHEN p_uses_left = p_uses_total
                    THEN 'new'

                    WHEN p_uses_left * 100 <= p_uses_total * 20
                    THEN 'low_resource'

                    ELSE 'working'

                END;

            $function$;

        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

            DROP FUNCTION IF EXISTS core.get_instrument_resource_status(
                numeric,
                numeric,
                numeric
            );

        SQL);
    }
};