<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;
use Inertia\Testing\AssertableInertia as Assert;

class StoreInstrumentResourceValidationTest extends StoreReportTestCase
{
    private const REPORT = 'reports.store.instrument-resource';
    private const DETAILS = 'reports.store.instrument-resource.details';

    public static function invalidParameters(): iterable
    {
        $ids = [0, -1, 'abc', '1.5', '9223372036854775808', ['1']];
        foreach ([self::REPORT, self::DETAILS] as $route) {
            $fields = [
                'store_id' => $ids,
                'as_of' => ['2026-02-30', '15.01.2026', '2026-01-15 12:00:00', 'infinity', '2999-01-01', ['2026-01-15']],
                'page' => [0, -1, 'abc', '1.5', '2147483648', ['1'], ''],
                'per_page' => [0, -1, 101, 'abc', '1.5', ['25'], ''],
            ];
            if ($route === self::REPORT) {
                $fields += [
                    'category_id' => $ids,
                    'search' => [
                        str_repeat('a', 256),
                        ['abc'],
                    ],
                    'resource_status' => [
                        'invalid',
                        'NEW',
                        ['new'],
                        'FULLY_DEPRECIATED',
                        'fully-depreciated',
                        ['fully_depreciated'],
                    ],
                    'hide_zero' => [
                        'yes',
                        '2',
                        ['1'],
                        '',
                    ],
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
        $params = ['store_id' => (int) $payload['store_id']];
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
    }

    #[DataProvider('requiredDetailFields')]
    public function test_details_requires_identifiers(string $field): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $params = ['store_id' => (int) $payload['store_id'], 'material_id' => (int) $payload['rows'][0]['product_id']];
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
        $params = ['store_id' => (int) $payload['store_id'], 'page' => $page, 'per_page' => $perPage];
        $this->get(route(self::REPORT, $params))->assertOk()->assertInertia(fn (Assert $view) => $view
            ->component('Report/Store/InstrumentResource', false)
            ->where('report.pagination.current_page', $page)
            ->where('report.pagination.per_page', $perPage)->etc());
        $this->getJson(route(self::DETAILS, $params + ['material_id' => (int) $payload['rows'][0]['product_id']]))
            ->assertOk()->assertJsonPath('pagination.current_page', $page)->assertJsonPath('pagination.per_page', $perPage);
    }

    public static function validStatuses(): iterable
    {
        foreach ([
                     'new',
                     'working',
                     'low_resource',
                     'fully_depreciated',
                     'depleted',
                     'unknown',
                 ] as $status) {
            yield $status => [$status];
        }
    }

    #[DataProvider('validStatuses')]
    public function test_valid_resource_status_is_accepted(string $status): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $this->get(route(self::REPORT, ['store_id' => (int) $payload['store_id'], 'resource_status' => $status, 'hide_zero' => 0]))
            ->assertOk()->assertInertia(fn (Assert $view) => $view
                ->component('Report/Store/InstrumentResource', false)
                ->where('filters.resource_status', $status)->where('filters.hide_zero', false)->etc());
    }

    public function test_defaults_and_recovery_after_validation_failure(): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $params = ['store_id' => (int) $payload['store_id']];
        $this->getJson(route(self::REPORT, $params + ['page' => 0]))->assertUnprocessable()->assertJsonValidationErrors(['page']);
        $this->get(route(self::REPORT, $params))->assertOk()->assertInertia(fn (Assert $view) => $view
            ->component('Report/Store/InstrumentResource', false)
            ->where('filters.as_of', null)->where('filters.category_id', null)
            ->where('filters.search', '')->where('filters.resource_status', null)
            ->where('filters.hide_zero', true)->where('filters.page', 1)->where('filters.per_page', 25)->etc());
        $this->getJson(route(self::DETAILS, $params + ['material_id' => (int) $payload['rows'][0]['product_id']]))
            ->assertOk()->assertJsonPath('pagination.current_page', 1)->assertJsonPath('pagination.per_page', 25);
    }
}
