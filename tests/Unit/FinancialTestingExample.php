<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Навчальний приклад AAA, без доступу до бази даних.
 * Помістити в tests/Unit/FinancialTestingExample.php.
 * Запуск: php artisan test tests/Unit/FinancialTestingExample.php
 * Потрібне розширення BCMath.
 */
final class FinancialTestingExample extends TestCase
{
    public function test_gross_margin_is_calculated_to_the_cent(): void
    {
        // Arrange: підготовка вхідних даних.
        $service = '150.00';
        $materialsRevenue = '282.92';
        $materialsCost = '226.53';

        // Act: виконання операції.
        $revenue = bcadd($service, $materialsRevenue, 2);
        $margin = bcsub($revenue, $materialsCost, 2);

        // Assert: перевірка очікуваного результату.
        $this->assertSame('432.92', $revenue);
        $this->assertSame('206.39', $margin);
    }
}
