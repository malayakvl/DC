<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\ClinicTestCase;

class StoreReportInfrastructureTest extends ClinicTestCase
{
    public function test_store_balances_function_exists(): void
    {
        $result = DB::selectOne("
            SELECT to_regprocedure(
                'core.get_store_balances(text,bigint)'
            ) AS signature
        ");

        $this->assertNotNull(
            $result->signature,
            'Function core.get_store_balances is missing.'
        );
    }

    public function test_store_balances_report_function_exists(): void
    {
        $result = DB::selectOne("
            SELECT to_regprocedure(
                'core.get_store_balances_report(
                    text,bigint,bigint,text,boolean,boolean,integer,integer
                )'
            ) AS signature
        ");

        $this->assertNotNull(
            $result->signature,
            'Function core.get_store_balances_report is missing.'
        );
    }

    public function test_store_balance_report_route_exists(): void
    {
        $this->assertTrue(
            app('router')->has('reports.store.balances')
        );
    }

    public function test_inspect_available_clinic_schemas(): void
    {
        $schemas = DB::table('information_schema.schemata')
            ->whereRaw("schema_name ~ '^clinic_[0-9]+$'")
            ->orderBy('schema_name')
            ->pluck('schema_name')
            ->all();

        $clinics = DB::table('core.clinics')
            ->select('id', 'name')
            ->orderBy('id')
            ->get()
            ->toArray();

        dump([
            'schemas' => $schemas,
            'clinics' => $clinics,
        ]);

        $this->assertContains(
            $this->clinicSchema(),
            $schemas
        );
    }

    public function test_report_services_are_resolvable(): void
    {
        $this->assertInstanceOf(
            \App\Services\Reports\StoreAccessService::class,
            app(\App\Services\Reports\StoreAccessService::class)
        );

        $this->assertInstanceOf(
            \App\Services\Reports\StoreBalanceReport::class,
            app(\App\Services\Reports\StoreBalanceReport::class)
        );
    }
}