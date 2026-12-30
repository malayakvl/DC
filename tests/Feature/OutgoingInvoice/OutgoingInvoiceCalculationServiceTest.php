<?php

declare(strict_types=1);

use App\Services\OutgoingInvoice\OutgoingInvoiceCalculationService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->service = new OutgoingInvoiceCalculationService();
});

it('calculates retail sale with VAT and discount', function () {
    $result = $this->service->calculate([
        [
            'material_id' => 154,
            'fact_qty' => '2',
            'price' => '4112.50',
            'discount_amount' => '100.00',
        ],
    ], '20');

    expect($result['tax_rate'])->toBe('20.00')
        ->and($result['total_net'])->toBe('8125.00')
        ->and($result['total_tax'])->toBe('1625.00')
        ->and($result['total_amount'])->toBe('9750.00')
        ->and($result['total_discount'])->toBe('100.00');

    expect($result['items'][0])->toMatchArray([
        'material_id' => 154,
        'fact_qty' => '2.0000',
        'price' => '4112.50',
        'gross_amount' => '8225.00',
        'discount_amount' => '100.00',
        'net_amount' => '8125.00',
        'tax_amount' => '1625.00',
        'total' => '9750.00',
    ]);
});

it('calculates retail sale without VAT', function () {
    $result = $this->service->calculate([
        [
            'fact_qty' => '3',
            'price' => '2351.25',
        ],
    ], '0');

    expect($result['total_net'])->toBe('7053.75')
        ->and($result['total_tax'])->toBe('0.00')
        ->and($result['total_amount'])->toBe('7053.75')
        ->and($result['total_discount'])->toBe('0.00');
});

it('calculates VAT at seven percent', function () {
    $result = $this->service->calculate([
        [
            'fact_qty' => '1',
            'price' => '2351.25',
        ],
    ], '7');

    expect($result['total_net'])->toBe('2351.25')
        ->and($result['total_tax'])->toBe('164.59')
        ->and($result['total_amount'])->toBe('2515.84');
});

it('calculates document totals from multiple items', function () {
    $result = $this->service->calculate([
        [
            'fact_qty' => '2',
            'price' => '4112.50',
            'discount_amount' => '100.00',
        ],
        [
            'fact_qty' => '3',
            'price' => '2351.25',
            'discount_amount' => '50.00',
        ],
    ], '20');

    expect($result['items'])->toHaveCount(2)
        ->and($result['total_net'])->toBe('15128.75')
        ->and($result['total_tax'])->toBe('3025.75')
        ->and($result['total_amount'])->toBe('18154.50')
        ->and($result['total_discount'])->toBe('150.00');
});

it('rounds VAT using half up', function () {
    $result = $this->service->calculate([
        [
            'fact_qty' => '1',
            'price' => '0.50',
        ],
    ], '7');

    expect($result['total_tax'])->toBe('0.04')
        ->and($result['total_amount'])->toBe('0.54');
});

it('sums individually rounded item taxes', function () {
    $result = $this->service->calculate([
        [
            'fact_qty' => '1',
            'price' => '0.50',
        ],
        [
            'fact_qty' => '1',
            'price' => '0.50',
        ],
    ], '7');

    expect($result['total_net'])->toBe('1.00')
        ->and($result['total_tax'])->toBe('0.08')
        ->and($result['total_amount'])->toBe('1.08');
});

it('allows an empty draft', function () {
    $result = $this->service->calculate([], '20');

    expect($result['items'])->toBe([])
        ->and($result['total_net'])->toBe('0.00')
        ->and($result['total_tax'])->toBe('0.00')
        ->and($result['total_amount'])->toBe('0.00')
        ->and($result['total_discount'])->toBe('0.00');
});

it('allows a full discount', function () {
    $result = $this->service->calculate([
        [
            'fact_qty' => '2',
            'price' => '100.00',
            'discount_amount' => '200.00',
        ],
    ], '20');

    expect($result['total_net'])->toBe('0.00')
        ->and($result['total_tax'])->toBe('0.00')
        ->and($result['total_amount'])->toBe('0.00')
        ->and($result['total_discount'])->toBe('200.00');
});

it('allows a zero price', function () {
    $result = $this->service->calculate([
        [
            'fact_qty' => '1',
            'price' => '0',
        ],
    ], '20');

    expect($result['total_amount'])->toBe('0.00');
});

it('normalizes whole quantities', function ($quantity) {
    $result = $this->service->calculate([
        [
            'fact_qty' => $quantity,
            'price' => '100',
        ],
    ], '20.00');

    expect($result['items'][0]['fact_qty'])->toBe('2.0000')
        ->and($result['total_amount'])->toBe('240.00');
})->with([
    2,
    '2',
    '2.0',
    '2.0000',
]);

it('rejects invalid quantities', function ($quantity) {
    expect(fn () => $this->service->calculate([
        [
            'fact_qty' => $quantity,
            'price' => '100.00',
        ],
    ], '20'))->toThrow(ValidationException::class);
})->with([
    'zero' => ['0'],
    'negative' => ['-1'],
    'fractional' => ['1.5'],
    'small fraction' => ['1.0001'],
    'excess precision' => ['1.00000'],
    'overflow' => ['100000000'],
    'scientific notation' => ['1e2'],
    'float' => [1.0],
    'null' => [null],
    'empty' => [''],
    'boolean' => [true],
    'array' => [[]],
]);

it('rejects invalid prices', function ($price) {
    expect(fn () => $this->service->calculate([
        [
            'fact_qty' => '1',
            'price' => $price,
        ],
    ], '20'))->toThrow(ValidationException::class);
})->with([
    'negative' => ['-100.00'],
    'excess precision' => ['100.001'],
    'overflow' => ['100000000000000.00'],
    'scientific notation' => ['1e3'],
    'float' => [100.50],
    'NaN' => ['NaN'],
    'infinity' => ['Infinity'],
    'null' => [null],
    'empty' => [''],
]);

it('rejects invalid discounts', function ($discount) {
    expect(fn () => $this->service->calculate([
        [
            'fact_qty' => '1',
            'price' => '100.00',
            'discount_amount' => $discount,
        ],
    ], '20'))->toThrow(ValidationException::class);
})->with([
    'negative' => ['-1.00'],
    'exceeds gross amount' => ['100.01'],
    'excess precision' => ['1.001'],
    'float' => [1.50],
    'NaN' => ['NaN'],
]);

it('rejects unsupported VAT rates', function ($rate) {
    expect(fn () => $this->service->calculate([
        [
            'fact_qty' => '1',
            'price' => '100.00',
        ],
    ], $rate))->toThrow(ValidationException::class);
})->with([
    '5',
    '3',
    '2',
    '1.5',
    '100',
    '-20',
    '20.001',
    'NaN',
    '',
]);

it('rejects malformed item structure', function () {
    expect(fn () => $this->service->calculate([
        'invalid-item',
    ], '20'))->toThrow(ValidationException::class);
});

it('rejects line amount overflow', function () {
    expect(fn () => $this->service->calculate([
        [
            'fact_qty' => '2',
            'price' => '99999999999999.99',
        ],
    ], '0'))->toThrow(ValidationException::class);
});

it('rejects line total overflow after VAT', function () {
    expect(fn () => $this->service->calculate([
        [
            'fact_qty' => '1',
            'price' => '99999999999999.99',
        ],
    ], '20'))->toThrow(ValidationException::class);
});

it('rejects document total overflow', function () {
    expect(fn () => $this->service->calculate([
        [
            'fact_qty' => '1',
            'price' => '60000000000000.00',
        ],
        [
            'fact_qty' => '1',
            'price' => '60000000000000.00',
        ],
    ], '0'))->toThrow(ValidationException::class);
});

it('ignores client supplied calculated amounts', function () {
    $result = $this->service->calculate([
        [
            'fact_qty' => '2',
            'price' => '100.00',
            'net_amount' => '1.00',
            'tax_amount' => '0.00',
            'total' => '1.00',
            'cost_amount' => '0.00',
        ],
    ], '20');

    expect($result['total_net'])->toBe('200.00')
        ->and($result['total_tax'])->toBe('40.00')
        ->and($result['total_amount'])->toBe('240.00')
        ->and($result['items'][0])->not->toHaveKey('cost_amount');
});

it('rejects batch locking outside transaction', function () {
    expect(
        \Illuminate\Support\Facades\DB::transactionLevel()
    )->toBe(0);

    expect(fn () => $this->service->calculateStock(
        1,
        [],
        '20',
        '2026-01-10',
        true
    ))->toThrow(
        \LogicException::class,
        'Блокування партій потребує активної транзакції.'
    );
});
