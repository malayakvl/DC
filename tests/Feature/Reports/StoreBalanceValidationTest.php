<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreBalanceValidationTest extends StoreReportTestCase
{
    public static function invalidParameters(): array
    {
        return [
            // Store ID.
            'zero store' => ['store_id', 0],
            'negative store' => ['store_id', -1],
            'string store' => ['store_id', 'abc'],
            'fractional store' => ['store_id', '1.5'],
            'overflow store' => [
                'store_id',
                '9223372036854775808',
            ],

            // Category ID.
            'zero category' => ['category_id', 0],
            'negative category' => ['category_id', -1],
            'string category' => ['category_id', 'abc'],
            'fractional category' => ['category_id', '1.5'],
            'overflow category' => [
                'category_id',
                '9223372036854775808',
            ],

            // Pagination.
            'zero page' => ['page', 0],
            'negative page' => ['page', -1],
            'string page' => ['page', 'abc'],
            'fractional page' => ['page', '1.5'],
            'overflow page' => ['page', '2147483648'],

            // Page size.
            'zero per page' => ['per_page', 0],
            'negative per page' => ['per_page', -1],
            'excessive per page' => ['per_page', 101],
            'string per page' => ['per_page', 'abc'],
            'fractional per page' => ['per_page', '2.5'],

            // Boolean filters.
            'invalid instrument string' => [
                'is_instrument',
                'abc',
            ],
            'invalid instrument number' => [
                'is_instrument',
                2,
            ],
            'invalid hide zero string' => [
                'hide_zero',
                'abc',
            ],
            'invalid hide zero number' => [
                'hide_zero',
                2,
            ],

            // Search.
            'excessive search length' => [
                'search',
                str_repeat('a', 256),
            ],
            'search array' => [
                'search',
                ['invalid'],
            ],
        ];
    }

    #[DataProvider('invalidParameters')]
    public function test_invalid_report_parameters_are_rejected(
        string $field,
        mixed $value
    ): void {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $before = $this->stockSnapshot();

        $parameters = array_replace([
            'store_id' => $payload['store_id'],
        ], [
            $field => $value,
        ]);

        $this->getJson(route(
            'reports.store.balances',
            $parameters
        ))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertStockUnchanged($before);
    }

    public function test_sql_injection_in_search_is_treated_as_text(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];

        $before = $this->stockSnapshot();

        $searches = [
            "' OR 1=1 --",
            "'; DROP TABLE store_balances; --",
            '%',
            '_',
        ];

        foreach ($searches as $search) {
            $this->get(route('reports.store.balances', [
                'store_id' => $storeId,
                'search' => $search,
            ]))
                ->assertOk()
                ->assertInertia(fn (
                    \Inertia\Testing\AssertableInertia $page
                ) => $page
                    ->component('Report/Store/Balance')
                    ->has('report.data', 0)
                    ->where(
                        'report.summary.materials_count',
                        0
                    )
                );
        }

        $this->assertStockUnchanged($before);

        // Обычный отчёт продолжает работать.
        $this->get(route('reports.store.balances', [
            'store_id' => $storeId,
        ]))
            ->assertOk()
            ->assertInertia(fn (
                \Inertia\Testing\AssertableInertia $page
            ) => $page
                ->component('Report/Store/Balance')
                ->has('report.data', 1)
                ->where(
                    'report.summary.materials_count',
                    1
                )
            );
    }

    public function test_guest_cannot_access_report(): void
    {
        $this->get(route('reports.store.balances'))
            ->assertRedirect(route('login'));

        $this->getJson(route('reports.store.balances'))
            ->assertUnauthorized();
    }
}