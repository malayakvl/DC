<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        if (!$this->app->environment('testing')) {
            throw new RuntimeException(
                'Tests must run in the testing environment.'
            );
        }

        $connection = config('database.default');

        $database = $this->app['db']
            ->connection($connection);

        $actualDatabase = $database->selectOne(
            'SELECT current_database() AS name'
        )->name;

        if ($actualDatabase !== 'dentalcare_test') {
            throw new RuntimeException(
                "Unsafe test database: {$actualDatabase}"
            );
        }

        $uses = class_uses_recursive(static::class);

        $forbiddenTraits = [
            RefreshDatabase::class,
            DatabaseMigrations::class,
            DatabaseTruncation::class,
        ];

        foreach ($forbiddenTraits as $trait) {
            if (in_array($trait, $uses, true)) {
                throw new RuntimeException(
                    "Destructive database trait is forbidden: {$trait}"
                );
            }
        }

        return parent::setUpTraits();
    }
}
