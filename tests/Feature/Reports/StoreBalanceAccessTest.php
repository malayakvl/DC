<?php

namespace Tests\Feature\Reports;

use Tests\Support\StoreReportTestCase;

class StoreBalanceAccessTest extends StoreReportTestCase
{
    public function test_user_with_required_permissions_can_view_report(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'report-view',
            'store-view',
        ]);

        $payload = $this->createPostedInvoice();

        $this->get(route('reports.store.balances', [
            'store_id' => $payload['store_id'],
        ]))->assertOk();
    }

    public function test_user_without_report_permission_cannot_view_report(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'store-view',
        ]);

        $payload = $this->createPostedInvoice();

        $this->get(route('reports.store.balances', [
            'store_id' => $payload['store_id'],
        ]))->assertForbidden();
    }

    public function test_user_without_store_permission_cannot_view_report(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'report-view',
        ]);

        $payload = $this->createPostedInvoice();

        $this->get(route('reports.store.balances', [
            'store_id' => $payload['store_id'],
        ]))->assertForbidden();
    }

    public function test_user_without_both_permissions_cannot_view_report(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
        ]);

        $payload = $this->createPostedInvoice();

        $this->get(route('reports.store.balances', [
            'store_id' => $payload['store_id'],
        ]))->assertForbidden();
    }

    public function test_user_with_full_permissions_can_view_report(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'report-all',
            'store-all',
        ]);

        $payload = $this->createPostedInvoice();

        $this->get(route('reports.store.balances', [
            'store_id' => $payload['store_id'],
        ]))->assertOk();
    }
}