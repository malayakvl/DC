<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;

abstract class ConcurrencyTestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        if (!$this->app->environment('testing')) {
            throw new RuntimeException(
                'Concurrency tests must run in the testing environment.'
            );
        }

        $connection = config('database.default');

        $database = $this->app['db']
            ->connection($connection);

        if ($database->getDriverName() !== 'pgsql') {
            throw new RuntimeException(
                'Concurrency tests require PostgreSQL.'
            );
        }

        $actualDatabase = $database->selectOne(
            'SELECT current_database() AS name'
        )->name;

        if ($actualDatabase !== 'dentalcare_concurrency_test') {
            throw new RuntimeException(
                "Unsafe concurrency test database: {$actualDatabase}"
            );
        }

        $uses = class_uses_recursive(static::class);

        $forbiddenTraits = [
            RefreshDatabase::class,
            DatabaseMigrations::class,
            DatabaseTruncation::class,
            DatabaseTransactions::class,
        ];

        foreach ($forbiddenTraits as $trait) {
            if (in_array($trait, $uses, true)) {
                throw new RuntimeException(
                    "Forbidden concurrency test trait: {$trait}"
                );
            }
        }

        if ($database->transactionLevel() !== 0) {
            throw new RuntimeException(
                'Concurrency tests require an independent transaction context.'
            );
        }

        return parent::setUpTraits();
    }
}
