<?php

declare(strict_types=1);

namespace Tests\Feature\StockTransfer;

use App\Services\Act\ActPostingService;
use App\Services\Inventory\InventoryDraftService;
use App\Services\Inventory\InventoryPostingService;
use App\Services\StockTransfer\StockTransferDraftService;
use App\Services\StockTransfer\StockTransferPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

final class StockTransferReportsIntegrationTest extends StoreReportTestCase
{
    private function prepareContext(): void
    {
        $this->createReportContext([
            'stock-transfer-view',
            'stock-transfer-create',
            'stock-transfer-edit',
            'stock-transfer-delete',
            'stock-transfer-post',
            'inventory-view',
            'inventory-create',
            'inventory-edit',
            'inventory-post',
        ]);
    }

    private function tenantSchema(): void
    {
        $schema = $this->clinicSchema();

        DB::statement("SET LOCAL search_path TO {$schema}, public, core");
    }

    private function day(): string
    {
        return DB::selectOne('SELECT CURRENT_DATE::text AS day')->day;
    }

    private function yesterday(): string
    {
        return DB::selectOne('SELECT (CURRENT_DATE - 1)::text AS day')->day;
    }

    private function createStore(): int
    {
        return (int) DB::table($this->clinicTable('stores'))->insertGetId([
            'name' => 'Transfer Report Store ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function monitor(int $store, int $material): void
    {
        DB::table($this->clinicTable('store_material_settings'))->insert([
            'store_id' => $store,
            'material_id' => $material,
            'is_monitored' => true,
            'analysis_days' => 30,
            'lead_time_days' => 7,
            'safety_days' => 3,
        ]);
    }

    private function materialFixture(bool $historical = false): array
    {
        $this->prepareContext();

        $payload = $this->createInvoicePayload();

        if ($historical) {
            $payload['invoice_date'] = $this->yesterday();
        }

        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        $this->tenantSchema();

        $from = (int) $payload['store_id'];
        $to = $this->createStore();
        $material = (int) $payload['rows'][0]['product_id'];

        if ($historical) {
            // Лише тестова фікстура: відтворюємо вчорашнє
            // проведення, а не тільки вчорашню дату накладної.
            DB::table('store_movements')
                ->where('store_id', $from)
                ->where('material_id', $material)
                ->where('document_type', 'income')
                ->where('document_id', $invoice->id)
                ->update([
                    'created_at' => $this->yesterday() . ' 10:00:00',
                ]);
        }

        $batch = DB::table('store_batches')
            ->where('store_id', $from)
            ->where('material_id', $material)
            ->sole();

        $this->decimal('20', $batch->fact_qty_left);
        $this->decimal('200', $batch->cost_left);

        $this->monitor($from, $material);
        $this->monitor($to, $material);

        return [$from, $to, $material, (int) $batch->id];
    }

    private function instrumentFixture(
        string $state,
        ?string $remaining,
        string $cost
    ): array {
        $this->prepareContext();

        $payload = $this->createInvoicePayload();

        $this->tenantSchema();

        $from = (int) $payload['store_id'];
        $to = $this->createStore();
        $material = (int) $payload['rows'][0]['product_id'];

        DB::table('materials')
            ->where('id', $material)
            ->update([
                'is_instrument' => true,
                'expected_uses' => 50,
            ]);

        $service = app(InventoryDraftService::class);

        $id = $service->create(
            $this->clinicId,
            $this->filialId,
            $from,
            (int) $this->clinicUser->id,
            'partial'
        );

        $service->addMaterials(
            $this->clinicId,
            $this->filialId,
            $id,
            [$material]
        );

        $row = [
            'material_id' => $material,
            'actual_qty' => '1',
            'actual_fact_qty' => '1',
            'cost_amount' => $cost,
            'instrument_state' => $state,
        ];

        if ($remaining !== null) {
            $row['uses_left'] = $remaining;
        }

        $service->saveSurplus(
            $this->clinicId,
            $this->filialId,
            $id,
            [$row]
        );

        app(InventoryPostingService::class)->post(
            $this->clinicId,
            $this->filialId,
            $id,
            (int) $this->clinicUser->id
        );

        $this->monitor($from, $material);
        $this->monitor($to, $material);

        return [$from, $to, $material];
    }

    private function makeDraft(
        int $from,
        int $to,
        int $material,
        string $quantity
    ): int {
        $service = app(StockTransferDraftService::class);

        $id = $service->create(
            $this->clinicId,
            $this->filialId,
            $from,
            $to,
            $this->clinicUser
        );

        $service->update(
            $this->clinicId,
            $this->filialId,
            $id,
            $this->clinicUser,
            [
                'store_from_id' => $from,
                'store_to_id' => $to,
                'items' => [
                    [
                        'material_id' => $material,
                        'fact_qty' => $quantity,
                    ],
                ],
            ]
        );

        return $id;
    }

    private function postTransfer(int $id): void
    {
        app(StockTransferPostingService::class)->post(
            $this->clinicId,
            $this->filialId,
            $id,
            $this->clinicUser
        );

        $this->assertSame(
            'posted',
            DB::table('stock_transfers')->where('id', $id)->value('status')
        );
    }

    private function rows(string $function, string $arguments, array $params): array
    {
        return DB::select("SELECT * FROM core.{$function}({$arguments})", $params);
    }

    private function jsonReport(
        string $function,
        string $arguments,
        array $params
    ): array {
        $result = DB::selectOne(
            "SELECT core.{$function}({$arguments}) AS report",
            $params
        );

        $report = json_decode($result->report, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('data', $report, $function);
        $this->assertIsArray($report['data'], $function);

        return $report;
    }

    private function materialRows(array $rows, int $material): array
    {
        return collect($rows)->where('material_id', $material)->values()->all();
    }

    /**
     * Ядро звітів (поточний та історичний зріз).
     */
    private function reports(int $store, int $material, ?string $asOf = null): array
    {
        $base = [$this->clinicSchema(), $store];
        $date = $asOf ?? $this->day();

        $balance = $asOf === null
            ? $this->rows('get_store_balances', '?::text,?::bigint', $base)
            : $this->rows('get_store_balances_at_date', '?::text,?::bigint,?::date', [...$base, $asOf]);

        return [
            'balance' => $this->materialRows($balance, $material),
            'batches' => $this->rows(
                'get_store_batches',
                '?::text,?::bigint,?::date,?::bigint',
                [...$base, $asOf, $material]
            ),
            'turnover' => $this->rows(
                'get_store_turnover_core',
                '?::text,?::bigint,?::date,?::date,?::bigint',
                [...$base, $date, $date, $material]
            ),
            'details' => $this->rows(
                'get_store_turnover_details',
                '?::text,?::bigint,?::bigint,?::date,?::date',
                [...$base, $material, $date, $date]
            ),
            'losses' => $this->rows(
                'get_store_losses_core',
                '?::text,?::bigint,?::date,?::date,?::bigint',
                [...$base, $date, $date, $material]
            ),
            'resource' => $this->materialRows(
                $this->rows('get_store_instrument_resources', '?::text,?::bigint,?::date', [...$base, $asOf]),
                $material
            ),
            'critical' => $this->materialRows(
                $this->rows('get_critical_stock_report', '?::text,?::bigint', $base),
                $material
            ),
        ];
    }

    /**
     * Ті самі JSON-функції, які викликають сервіси звітів.
     */
    private function reportPages(
        int $store,
        int $material,
        bool $instrument,
        ?string $asOf = null
    ): array {
        $base = [$this->clinicSchema(), $store];
        $date = $asOf ?? $this->day();

        $name = DB::table('materials')->where('id', $material)->value('name');

        $result = [
            'balance' => $this->jsonReport(
                'get_store_balances_report',
                '?::text,?::bigint,NULL::bigint,?::text,NULL::boolean,false,1,100,?::date',
                [...$base, $name, $asOf]
            ),
            'batches' => $this->jsonReport(
                'get_store_batches_report',
                '?::text,?::bigint,?::date,NULL::bigint,?::text,NULL::boolean,NULL::bigint,NULL::text,false,1,100',
                [...$base, $asOf, $name]
            ),
            'turnover' => $this->jsonReport(
                'get_store_turnover_report',
                '?::text,?::bigint,?::date,?::date,NULL::bigint,?::text,NULL::boolean,false,1,100',
                [...$base, $date, $date, $name]
            ),
            'details' => $this->jsonReport(
                'get_store_turnover_details_report',
                '?::text,?::bigint,?::bigint,?::date,?::date,1,100',
                [...$base, $material, $date, $date]
            ),
            'losses' => $this->jsonReport(
                'get_store_losses_report',
                '?::text,?::bigint,?::date,?::date,NULL::bigint,?::text,NULL::text,NULL::boolean,1,100',
                [...$base, $date, $date, $name]
            ),
            'loss_details' => $this->jsonReport(
                'get_store_losses_details_report',
                '?::text,?::bigint,?::bigint,?::date,?::date,NULL::text,NULL::boolean,1,100',
                [...$base, $material, $date, $date]
            ),
            'resource' => $this->jsonReport(
                'get_store_instrument_resources_report',
                '?::text,?::bigint,?::date,NULL::bigint,?::text,NULL::text,false,1,100',
                [...$base, $asOf, $name]
            ),
        ];

        if ($instrument) {
            $result['resource_details'] = $this->jsonReport(
                'get_store_instrument_resource_details_report',
                '?::text,?::bigint,?::bigint,?::date,1,100',
                [...$base, $material, $asOf]
            );
        }

        return $result;
    }

    private function decimal(string $expected, mixed $actual, string $message = ''): void
    {
        $this->assertNotNull($actual, $message);

        $this->assertSame(
            0,
            bccomp($expected, (string) $actual, 4),
            "{$message} Expected: {$expected}; actual: {$actual}"
        );
    }

    private function sumField(array $rows, string $field): string
    {
        $sum = '0.0000';

        foreach ($rows as $row) {
            $data = (array) $row;

            $this->assertArrayHasKey($field, $data);

            $sum = bcadd($sum, (string) ($data[$field] ?? '0'), 4);
        }

        return $sum;
    }

    private function assertTotals(
        array $report,
        string $qty,
        string $factQty,
        string $uses,
        string $cost
    ): void {
        foreach ([
            'qty' => [$qty, 'qty_left', 'closing_qty'],
            'fact_qty' => [$factQty, 'fact_qty_left', 'closing_fact_qty'],
            'uses_left' => [$uses, 'uses_left', 'closing_uses'],
            'cost_left' => [$cost, 'cost_left', 'closing_cost'],
        ] as $balanceField => [$expected, $batchField, $turnoverField]) {
            $this->decimal(
                $expected,
                $this->sumField($report['balance'], $balanceField),
                "Balance: {$balanceField}"
            );

            $this->decimal(
                $expected,
                $this->sumField($report['batches'], $batchField),
                "Batches: {$batchField}"
            );

            $this->decimal(
                $expected,
                $this->sumField($report['turnover'], $turnoverField),
                "Turnover: {$turnoverField}"
            );
        }
    }

    private function assertPages(
        array $pages,
        string $qty,
        string $factQty,
        string $uses,
        string $cost
    ): void {
        $this->assertTotals([
            'balance' => $pages['balance']['data'],
            'batches' => $pages['batches']['data'],
            'turnover' => $pages['turnover']['data'],
        ], $qty, $factQty, $uses, $cost);

        $this->decimal($cost, $pages['batches']['summary']['cost_total']);
        $this->decimal($cost, $pages['turnover']['summary']['closing_cost']);

        $this->assertSame([], $pages['losses']['data']);
        $this->assertSame([], $pages['loss_details']['data']);
    }

    private function assertTransferMovement(
        array $details,
        int $transferId,
        int $direction,
        string $qty,
        string $factQty,
        string $uses,
        string $cost
    ): void {
        $movements = collect($details)
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->values();

        $this->assertCount(1, $movements);

        $row = (array) $movements->first();

        $this->assertSame($direction, (int) $row['direction']);
        $this->decimal($qty, $row['qty']);
        $this->decimal($factQty, $row['fact_qty']);
        $this->decimal($uses, $row['uses_qty']);
        $this->decimal($cost, $row['cost_amount']);
    }

    private function assertNoLossOrConsumption(array $report): void
    {
        $this->assertSame([], $report['losses']);
        $this->assertCount(1, $report['critical']);

        $this->decimal('0', $report['critical'][0]->period_losses);
        $this->decimal('0', $report['critical'][0]->period_consumption);
    }

    private function financialSnapshot(): array
    {
        $snapshot = [];

        foreach ([
            'supplier_movements',
            'money_movements',
            'act_service_financials',
            'act_material_financials',
        ] as $table) {
            $rows = DB::table($this->clinicTable($table))
                ->get()
                ->map(static fn ($row) => json_encode($row, JSON_THROW_ON_ERROR))
                ->all();

            sort($rows, SORT_STRING);

            $snapshot[$table] = $rows;
        }

        return $snapshot;
    }

    // DRAFT

    public function test_draft_preview_and_removal_do_not_change_reports(): void
    {
        [$from, $to, $material] = $this->materialFixture();

        $snapshot = fn () => [
            'source' => $this->reports($from, $material),
            'destination' => $this->reports($to, $material),
            'source_pages' => $this->reportPages($from, $material, false),
            'destination_pages' => $this->reportPages($to, $material, false),
            'financials' => $this->financialSnapshot(),
        ];

        $before = $snapshot();

        $id = $this->makeDraft($from, $to, $material, '5');

        $this->assertEquals($before, $snapshot());

        $service = app(StockTransferDraftService::class);

        $preview = $service->preview(
            $this->clinicId,
            $this->filialId,
            $id,
            $this->clinicUser
        );

        $this->assertTrue($preview['can_post']);
        $this->assertEquals($before, $snapshot());

        $service->delete(
            $this->clinicId,
            $this->filialId,
            $id,
            $this->clinicUser
        );

        $this->assertEquals($before, $snapshot());
    }

    // MATERIAL TRANSFER

    public static function materialCases(): array
    {
        return [
            'partial' => ['5', '0.5', '50'],
            'full' => ['20', '2', '200'],
        ];
    }

    #[DataProvider('materialCases')]
    public function test_material_transfer_is_visible_in_all_reports(
        string $factQty,
        string $qty,
        string $cost
    ): void {
        [$from, $to, $material, $batchId] = $this->materialFixture();

        $beforeFrom = $this->reports($from, $material);
        $beforeTo = $this->reports($to, $material);

        $financials = $this->financialSnapshot();

        $this->assertTotals($beforeFrom, '2', '20', '0', '200');
        $this->assertTotals($beforeTo, '0', '0', '0', '0');

        $id = $this->makeDraft($from, $to, $material, $factQty);
        $this->postTransfer($id);

        $source = $this->reports($from, $material);
        $destination = $this->reports($to, $material);

        $qtyLeft = bcsub('2', $qty, 4);
        $factLeft = bcsub('20', $factQty, 4);
        $costLeft = bcsub('200', $cost, 2);

        $this->assertTotals($source, $qtyLeft, $factLeft, '0', $costLeft);
        $this->assertTotals($destination, $qty, $factQty, '0', $cost);

        $this->decimal($factQty, $this->sumField($source['turnover'], 'outcome_fact_qty'));
        $this->decimal($cost, $this->sumField($source['turnover'], 'outcome_cost'));

        $this->decimal($factQty, $this->sumField($destination['turnover'], 'income_fact_qty'));
        $this->decimal($cost, $this->sumField($destination['turnover'], 'income_cost'));

        $this->assertTransferMovement($source['details'], $id, -1, $qty, $factQty, '0', $cost);
        $this->assertTransferMovement($destination['details'], $id, 1, $qty, $factQty, '0', $cost);

        $child = collect($destination['batches'])
            ->where('source_type', 'stock_transfer')
            ->where('source_id', $id)
            ->sole();

        $this->assertSame($batchId, (int) $child->parent_batch_id);
        $this->decimal($cost, $child->cost_left);

        $this->assertNoLossOrConsumption($source);
        $this->assertNoLossOrConsumption($destination);

        $this->decimal($factLeft, $source['critical'][0]->fact_qty);
        $this->decimal($factQty, $destination['critical'][0]->fact_qty);

        $sourcePages = $this->reportPages($from, $material, false);
        $destinationPages = $this->reportPages($to, $material, false);

        $this->assertPages($sourcePages, $qtyLeft, $factLeft, '0', $costLeft);
        $this->assertPages($destinationPages, $qty, $factQty, '0', $cost);

        $this->assertTransferMovement($sourcePages['details']['data'], $id, -1, $qty, $factQty, '0', $cost);
        $this->assertTransferMovement($destinationPages['details']['data'], $id, 1, $qty, $factQty, '0', $cost);

        $this->decimal('200', bcadd(
            $this->sumField($source['balance'], 'cost_left'),
            $this->sumField($destination['balance'], 'cost_left'),
            2
        ));

        $this->assertSame($financials, $this->financialSnapshot());
    }

    // HISTORICAL REPORTS

    public function test_transfer_does_not_rewrite_previous_day(): void
    {
        [$from, $to, $material] = $this->materialFixture(true);

        $yesterday = $this->yesterday();
        $today = $this->day();

        $beforeSource = $this->reports($from, $material, $yesterday);
        $beforeDestination = $this->reports($to, $material, $yesterday);

        $this->assertTotals($beforeSource, '2', '20', '0', '200');
        $this->assertTotals($beforeDestination, '0', '0', '0', '0');

        $beforePages = [
            $this->reportPages($from, $material, false, $yesterday),
            $this->reportPages($to, $material, false, $yesterday),
        ];

        $id = $this->makeDraft($from, $to, $material, '5');
        $this->postTransfer($id);

        $afterSource = $this->reports($from, $material, $yesterday);
        $afterDestination = $this->reports($to, $material, $yesterday);

        // Критичний запас — поточний прогноз, а не історичний звіт.
        unset(
            $beforeSource['critical'], $beforeDestination['critical'],
            $afterSource['critical'], $afterDestination['critical']
        );

        $this->assertEquals($beforeSource, $afterSource);
        $this->assertEquals($beforeDestination, $afterDestination);

        $this->assertEquals($beforePages, [
            $this->reportPages($from, $material, false, $yesterday),
            $this->reportPages($to, $material, false, $yesterday),
        ]);

        $sourceToday = $this->reports($from, $material, $today);
        $destinationToday = $this->reports($to, $material, $today);

        $this->assertTotals($sourceToday, '1.5', '15', '0', '150');
        $this->assertTotals($destinationToday, '0.5', '5', '0', '50');

        $this->decimal('20', $this->sumField($sourceToday['turnover'], 'opening_fact_qty'));
        $this->decimal('200', $this->sumField($sourceToday['turnover'], 'opening_cost'));
        $this->decimal('0', $this->sumField($destinationToday['turnover'], 'opening_fact_qty'));

        $this->assertTransferMovement($sourceToday['details'], $id, -1, '0.5', '5', '0', '50');
        $this->assertTransferMovement($destinationToday['details'], $id, 1, '0.5', '5', '0', '50');
    }

    // INSTRUMENT RESOURCES

    public static function instrumentCases(): array
    {
        return [
            'new' => ['new', null, '1000', '50', 'new'],
            'known remaining resource' => ['known', '20', '400', '20', 'working'],
            'fully depreciated' => ['known', '0', '0', '0', 'fully_depreciated'],
            'unknown history' => ['unknown', null, '0', '0', 'unknown'],
        ];
    }

    #[DataProvider('instrumentCases')]
    public function test_instrument_transfer_preserves_resource_and_cost_in_reports(
        string $state,
        ?string $remaining,
        string $cost,
        string $resource,
        string $classification
    ): void {
        [$from, $to, $material] = $this->instrumentFixture($state, $remaining, $cost);

        $before = $this->reports($from, $material);
        $this->assertTotals($before, '1', '1', $resource, $cost);

        $this->assertCount(1, $before['resource']);
        $this->decimal('1', $before['resource'][0]->{$classification . '_batches_count'});

        $financials = $this->financialSnapshot();

        $id = $this->makeDraft($from, $to, $material, '1');
        $this->postTransfer($id);

        $source = $this->reports($from, $material);
        $destination = $this->reports($to, $material);

        $this->assertTotals($source, '0', '0', '0', '0');
        $this->assertTotals($destination, '1', '1', $resource, $cost);

        $this->decimal($resource, $this->sumField($source['turnover'], 'outcome_uses'));
        $this->decimal($resource, $this->sumField($destination['turnover'], 'income_uses'));

        foreach ([$source, $destination] as $report) {
            $this->assertNoLossOrConsumption($report);

            foreach (['uses_consumed', 'uses_written_off', 'consumed_cost', 'written_off_cost'] as $field) {
                $this->decimal('0', $this->sumField($report['resource'], $field), $field);
            }
        }

        $this->assertCount(1, $destination['resource']);

        $row = $destination['resource'][0];

        $this->decimal('1', $row->fact_qty_left);
        $this->decimal($resource, $row->uses_left);
        $this->decimal($cost, $row->cost_left);
        $this->decimal('1', $row->{$classification . '_batches_count'});

        $this->assertTransferMovement($source['details'], $id, -1, '1', '1', $resource, $cost);
        $this->assertTransferMovement($destination['details'], $id, 1, '1', '1', $resource, $cost);

        $sourcePages = $this->reportPages($from, $material, true);
        $destinationPages = $this->reportPages($to, $material, true);

        $this->assertPages($sourcePages, '0', '0', '0', '0');
        $this->assertPages($destinationPages, '1', '1', $resource, $cost);

        foreach ([$sourcePages, $destinationPages] as $pages) {
            foreach (['resource', 'resource_details'] as $report) {
                foreach (['uses_consumed', 'uses_written_off', 'consumed_cost', 'written_off_cost'] as $field) {
                    $this->decimal('0', $this->sumField($pages[$report]['data'], $field));
                }
            }
        }

        $this->decimal($resource, $this->sumField($destinationPages['resource']['data'], 'uses_left'));
        $this->decimal($resource, $this->sumField($destinationPages['resource_details']['data'], 'uses_left'));
        $this->decimal($cost, $this->sumField($destinationPages['resource_details']['data'], 'cost_left'));

        $this->assertSame($financials, $this->financialSnapshot());
    }

    private function consumeInstrument(int $store, int $materialId, string $quantity): void
    {
        $token = Str::uuid()->toString();

        $material = DB::table('materials')->where('id', $materialId)->sole();

        $patientId = DB::table('patients')
            ->where('user_id', $this->clinicUser->id)
            ->value('id');

        if ($patientId === null) {
            $patientId = DB::table('patients')->insertGetId([
                'user_id' => $this->clinicUser->id,
                'registered_at' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $pricingId = DB::table('pricings')->insertGetId([
            'name' => "Transfer Report Service {$token}",
            'price' => 150,
            'total_price' => 160,
            'duration' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pricing_items')->insert([
            'pricing_id' => $pricingId,
            'material_id' => $materialId,
            'quantity' => 1,
            'unit_id' => $material->weightunit_id,
            'price' => 10,
            'base_price' => 10,
            'total' => 10,
            'mark_up' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actId = DB::table('acts')->insertGetId([
            'filial_id' => $this->filialId,
            'act_number' => 'TR-' . Str::random(12),
            'act_date' => now(),
            'patient_id' => $patientId,
            'doctor_id' => $this->clinicUser->id,
            'visit_id' => null,
            'total_amount' => 0,
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(ActPostingService::class)->post(
            $this->clinicId,
            (int) $actId,
            $store,
            [
                [
                    'row_id' => $token,
                    'pricing_id' => $pricingId,
                    'quantity' => '1',
                    'components' => [
                        [
                            'material_id' => $materialId,
                            'quantity' => $quantity,
                            'mark_up' => '0.0000',
                            'broken_batch_ids' => [],
                        ],
                    ],
                ],
            ]
        );

        $this->assertTrue($result['posted']);
    }

    public function test_actual_consumption_before_and_after_transfer_is_not_duplicated(): void
    {
        [$from, $to, $material] = $this->instrumentFixture('new', null, '1000');

        $this->consumeInstrument($from, $material, '20');

        $before = $this->reports($from, $material);

        $this->assertTotals($before, '1', '1', '30', '600');
        $this->decimal('20', $this->sumField($before['resource'], 'uses_consumed'));
        $this->decimal('400', $this->sumField($before['resource'], 'consumed_cost'));

        $financials = $this->financialSnapshot();

        $id = $this->makeDraft($from, $to, $material, '1');
        $this->postTransfer($id);

        $source = $this->reports($from, $material);
        $destination = $this->reports($to, $material);

        $this->assertTotals($source, '0', '0', '0', '0');
        $this->assertTotals($destination, '1', '1', '30', '600');

        $this->decimal('20', $this->sumField($source['resource'], 'uses_consumed'));
        $this->decimal('400', $this->sumField($source['resource'], 'consumed_cost'));
        $this->decimal('0', $this->sumField($destination['resource'], 'uses_consumed'));
        $this->decimal('0', $this->sumField($destination['resource'], 'consumed_cost'));

        $this->decimal('20', $source['critical'][0]->period_consumption);
        $this->decimal('0', $destination['critical'][0]->period_consumption);

        $this->assertSame($financials, $this->financialSnapshot());

        $this->consumeInstrument($to, $material, '10');

        $source = $this->reports($from, $material);
        $destination = $this->reports($to, $material);

        $this->assertTotals($source, '0', '0', '0', '0');
        $this->assertTotals($destination, '1', '1', '20', '400');

        $this->decimal('20', $this->sumField($source['resource'], 'uses_consumed'));
        $this->decimal('10', $this->sumField($destination['resource'], 'uses_consumed'));
        $this->decimal('400', $this->sumField($source['resource'], 'consumed_cost'));
        $this->decimal('200', $this->sumField($destination['resource'], 'consumed_cost'));
        $this->decimal('20', $source['critical'][0]->period_consumption);
        $this->decimal('10', $destination['critical'][0]->period_consumption);

        foreach ([$source, $destination] as $report) {
            $this->assertSame([], $report['losses']);
            $this->decimal('0', $report['critical'][0]->period_losses);
            $this->decimal('0', $this->sumField($report['resource'], 'uses_written_off'));
            $this->decimal('0', $this->sumField($report['resource'], 'written_off_cost'));
        }
    }
}
