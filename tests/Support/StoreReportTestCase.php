<?php

namespace Tests\Support;

use App\Services\Reports\StoreBalanceReport;

abstract class StoreReportTestCase extends InvoiceTestCase
{
    protected function createReportContext(
        array $permissions = []
    ): void {
        $this->createClinicContext(array_unique([
            'invoice-incoming-create',
            'invoice-incoming-edit',
            'report-view',
            'store-view',
            ...$permissions,
        ]));
    }

    protected function createPostedInvoice(
        ?int $storeId = null
    ): array {
        $payload = $this->createInvoicePayload();

        if ($storeId !== null) {
            $payload['store_id'] = $storeId;
        }

        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        return $payload;
    }

    protected function generateBalanceReport(
        int $storeId,
        array $filters = []
    ): array {
        return app(StoreBalanceReport::class)->generate(
            $this->clinicUser,
            $storeId,
            $filters
        );
    }
}