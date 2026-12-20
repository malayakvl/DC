<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;
use Inertia\Testing\AssertableInertia as Assert;

class StoreLossesValidationTest extends StoreReportTestCase
{
    private const REPORT = 'reports.store.losses';
    private const DETAILS = 'reports.store.losses.details';

    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;
    private const MATERIAL_ID = 16;
    private const BATCH_ID = 196;
    private const POSTING_DATE = '2026-12-17';

    private const PERIOD = ['date_from' => '2026-01-01', 'date_to' => '2026-01-16'];

    public static function invalidParameters(): iterable
    {
        $ids = [0, -1, 'abc', '1.5', '9223372036854775808', ['1']];
        foreach ([self::REPORT, self::DETAILS] as $route) {
            $fields = [
                'store_id' => $ids,
                'date_from' => ['2026-02-30', '15.01.2026', '2026-01-15 12:00:00', 'infinity', '2999-01-01', ['2026-01-15'], ''],
                'date_to' => ['2026-02-30', '15.01.2026', '2026-01-15 12:00:00', 'infinity', '2999-01-01', ['2026-01-15'], '', '2025-12-31'],
                'loss_type' => ['invalid', 'EXPIRED', ['expired'], 'consume'],
                'is_instrument' => ['yes', '2', ['1'], 'false', 'true'],
                'page' => [0, -1, 'abc', '1.5', '2147483648', ['1'], ''],
                'per_page' => [0, -1, 101, 'abc', '1.5', ['25'], ''],
            ];
            if ($route === self::REPORT) {
                $fields += [
                    'category_id' => $ids,
                    'search' => [str_repeat('a', 256), ['abc']],
                ];
            } else {
                $fields['material_id'] = [...$ids, ''];
                $fields['store_id'][] = '';
            }
            foreach ($fields as $field => $values) {
                foreach ($values as $index => $value) {
                    yield "$route: $field #$index" => [$route, $field, $value];
                }
            }
        }
    }

    #[DataProvider('invalidParameters')]
    public function test_invalid_parameters_are_rejected(string $route, string $field, mixed $value): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $params = ['store_id' => (int) $payload['store_id']] + self::PERIOD;
        if ($route === self::DETAILS) {
            $params['material_id'] = (int) $payload['rows'][0]['product_id'];
        }
        $before = $this->stockSnapshot();
        $params[$field] = $value;
        $this->getJson(route($route, $params))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
        $this->assertStockUnchanged($before);
    }

    public static function requiredDetailFields(): iterable
    {
        yield 'store' => ['store_id'];
        yield 'material' => ['material_id'];
        yield 'start date' => ['date_from'];
        yield 'end date' => ['date_to'];
    }

    #[DataProvider('requiredDetailFields')]
    public function test_details_requires_identifiers(string $field): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $params = ['store_id' => (int) $payload['store_id'], 'material_id' => (int) $payload['rows'][0]['product_id']] + self::PERIOD;
        unset($params[$field]);
        $this->getJson(route(self::DETAILS, $params))->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    public static function paginationBoundaries(): iterable
    {
        foreach ([[1, 1], [1, 100], [2147483647, 100]] as [$page, $perPage]) {
            yield "$page/$perPage" => [$page, $perPage];
        }
    }

    #[DataProvider('paginationBoundaries')]
    public function test_valid_pagination_boundaries(int $page, int $perPage): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $params = ['store_id' => (int) $payload['store_id'], 'page' => $page, 'per_page' => $perPage] + self::PERIOD;
        $this->get(route(self::REPORT, $params))->assertOk()->assertInertia(fn (Assert $view) => $view
            ->component('Report/Store/Losses', false)
            ->where('report.pagination.current_page', $page)
            ->where('report.pagination.per_page', $perPage)->etc());
        $this->getJson(route(self::DETAILS, $params + ['material_id' => (int) $payload['rows'][0]['product_id']]))
            ->assertOk()->assertJsonPath('pagination.current_page', $page)->assertJsonPath('pagination.per_page', $perPage);
    }

    public static function validLossTypes(): iterable
    {
        foreach (['instrument_breakage', 'expired', 'damaged', 'lost', 'inventory_shortage', 'other'] as $type) {
            yield $type => [$type];
        }
    }

    #[DataProvider('validLossTypes')]
    public function test_valid_loss_type_is_accepted(string $type): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $params = ['store_id' => (int) $payload['store_id'], 'loss_type' => $type] + self::PERIOD;
        $this->get(route(self::REPORT, $params))->assertOk()->assertInertia(fn (Assert $view) => $view
            ->component('Report/Store/Losses', false)->where('filters.loss_type', $type)->etc());
        $this->getJson(route(self::DETAILS, $params + ['material_id' => (int) $payload['rows'][0]['product_id']]))
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_defaults_and_recovery_after_validation_failure(): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $params = ['store_id' => (int) $payload['store_id']];
        $today = now('Europe/Kyiv');
        $this->getJson(route(self::REPORT, $params + ['page' => 0]))->assertUnprocessable()->assertJsonValidationErrors(['page']);
        $this->get(route(self::REPORT, $params))->assertOk()->assertInertia(fn (Assert $view) => $view
            ->component('Report/Store/Losses', false)
            ->where('filters.date_from', $today->copy()->startOfMonth()->toDateString())
            ->where('filters.date_to', $today->toDateString())->where('filters.category_id', null)
            ->where('filters.search', '')->where('filters.loss_type', null)
            ->where('filters.is_instrument', null)->where('filters.page', 1)->where('filters.per_page', 25)->etc());
        $this->getJson(route(self::DETAILS, $params + self::PERIOD + ['material_id' => (int) $payload['rows'][0]['product_id']]))
            ->assertOk()->assertJsonPath('pagination.current_page', 1)->assertJsonPath('pagination.per_page', 25);
    }

    public function test_same_day_period_is_valid(): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $today = now('Europe/Kyiv')->toDateString();
        $params = ['store_id' => (int) $payload['store_id'], 'date_from' => $today, 'date_to' => $today];
        $this->get(route(self::REPORT, $params))->assertOk()->assertInertia(fn (Assert $view) => $view
            ->where('report.date_from', $today)->where('report.date_to', $today)->etc());
        $this->getJson(route(self::DETAILS, $params + ['material_id' => (int) $payload['rows'][0]['product_id']]))
            ->assertOk()->assertJsonPath('date_from', $today)->assertJsonPath('date_to', $today);
    }

    public function test_instrument_filter_preserves_three_states_on_real_loss(): void
    {
        $this->prepareContext();
        $this->postAct(true);
        $params = ['store_id' => self::STORE_ID, 'date_from' => self::POSTING_DATE, 'date_to' => self::POSTING_DATE];
        foreach ([null, 1, 0, ''] as $value) {
            $query = $params;
            if ($value !== null) { $query['is_instrument'] = $value; }
            $expected = $value === 0 ? false : ($value === 1 ? true : null);
            $count = $expected === false ? 0 : 1;
            $cost = $count === 0 ? '0' : '298.30';
            $this->get(route(self::REPORT, $query))->assertOk()->assertInertia(fn (Assert $view) => $view
                ->component('Report/Store/Losses', false)->where('filters.is_instrument', $expected)
                ->has('report.data', $count)->where('report.summary.loss_amount', fn ($v) => bccomp((string) $v, $cost, 2) === 0)->etc());
            $response = $this->getJson(route(self::DETAILS, $query + ['material_id' => self::MATERIAL_ID]))
                ->assertOk()->assertJsonCount($count, 'data');
            $this->assertSame(0, bccomp((string) $response->json('summary.loss_amount'), $cost, 2));
        }
    }

    private function prepareContext(): void
    {
        $this->assertTrue(
            app()->environment('testing')
        );

        $this->assertSame(
            'dentalcare_test',
            DB::connection()->getDatabaseName()
        );

        $this->assertSame(
            1,
            DB::transactionLevel()
        );

        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        DB::table('core.clinics')
            ->where('id', self::CLINIC_ID)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $this->assertSame(
            'draft',
            DB::table($this->clinicTable('acts'))
                ->where('id', self::ACT_ID)
                ->value('status')
        );

        $this->assertSame(
            0,
            $this->actMovements()->count()
        );
    }

    private function rows(bool $broken = false): array
    {
        $rows = [
            [
                'row_id' => 'store-losses-act-test',
                'pricing_id' => 19,
                'quantity' => '1',
                'components' => [
                    [
                        'material_id' => 2,
                        'quantity' => '1.0000',
                        'mark_up' => '25.0000',
                    ],
                    [
                        'material_id' => 13,
                        'quantity' => '1.0000',
                        'mark_up' => '15.0000',
                    ],
                    [
                        'material_id' => self::MATERIAL_ID,
                        'quantity' => '1.0000',
                        'mark_up' => '40.0000',
                    ],
                    [
                        'material_id' => 29,
                        'quantity' => '1.0000',
                        'mark_up' => '25.0000',
                    ],
                ],
            ],
        ];

        if ($broken) {
            $rows[0]['components'][2]['broken_batch_ids'] = [
                self::BATCH_ID,
            ];
        }

        return $rows;
    }

    private function actMovements()
    {
        return DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('store_id', self::STORE_ID)
            ->where('document_type', 'act')
            ->where('document_id', self::ACT_ID);
    }

    private function postAct(bool $broken = false, int $uses = 1): void
    {
        $path = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$this->clinicSchema() . ', public, core']
            );

            $rows = $this->rows($broken);
            $rows[0]['components'][2]['quantity'] = (string) $uses;
            $result = app(ActPostingService::class)->post(
                self::CLINIC_ID,
                self::ACT_ID,
                self::STORE_ID,
                $rows
            );

            $this->assertTrue($result['posted']);

            $act = DB::table(
                $this->clinicTable('acts')
            )
                ->where('id', self::ACT_ID)
                ->sole();

            $this->assertSame('posted', $act->status);



            $this->assertSame(
                1,
                DB::transactionLevel()
            );

            $expectedMovements = $broken && $uses < 20 ? 7 : 6;

            $this->assertSame(
                $expectedMovements,
                $this->actMovements()->count()
            );

            // Дата фиксируется исключительно
            // внутри тестовой транзакции.

            $updated = $this->actMovements()->update([
                'created_at' =>
                    self::POSTING_DATE . ' 12:00:00',
            ]);

            $this->assertSame(
                $expectedMovements,
                $updated
            );
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$path]
            );
        }
    }
}
