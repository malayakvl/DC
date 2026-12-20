<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE
                v_schema text;
            BEGIN
                FOR v_schema IN
                    SELECT nspname
                    FROM pg_namespace
                    WHERE nspname ~ '^clinic_[1-9][0-9]*$'
                    ORDER BY nspname
                LOOP
                    IF to_regclass(
                        format('%I.store_batches', v_schema)
                    ) IS NOT NULL THEN

                        EXECUTE format(
                            'CREATE INDEX IF NOT EXISTS
                                idx_store_batches_store_material
                             ON %I.store_batches
                                (store_id, material_id)',
                            v_schema
                        );

                    END IF;
                END LOOP;
            END;
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE
                v_schema text;
            BEGIN
                FOR v_schema IN
                    SELECT nspname
                    FROM pg_namespace
                    WHERE nspname ~ '^clinic_[1-9][0-9]*$'
                    ORDER BY nspname
                LOOP
                    EXECUTE format(
                        'DROP INDEX IF EXISTS
                            %I.idx_store_batches_store_material',
                        v_schema
                    );
                END LOOP;
            END;
            $$;
        SQL);
    }
};