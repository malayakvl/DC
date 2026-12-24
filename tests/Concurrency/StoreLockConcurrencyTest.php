<?php

namespace Tests\Concurrency;

use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrencyTestCase;

final class StoreLockConcurrencyTest extends ConcurrencyTestCase
{
    private const SECONDARY = 'store_lock_secondary';

    private const LOCK_SQL =
        'SELECT core.lock_store(
            CAST(? AS text),
            CAST(? AS bigint)
        )';

    protected function setUp(): void
    {
        parent::setUp();

        $default = DB::getDefaultConnection();

        config([
            'database.connections.' . self::SECONDARY =>
                config("database.connections.{$default}"),
        ]);

        DB::purge(self::SECONDARY);
    }

    protected function tearDown(): void
    {
        try {
            foreach ([
                         DB::connection(),
                         DB::connection(self::SECONDARY),
                     ] as $connection) {
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
            }
        } finally {
            DB::purge(self::SECONDARY);

            config([
                'database.connections.' . self::SECONDARY => null,
            ]);

            parent::tearDown();
        }
    }

    private function lockStore(
        string $schema,
        int $storeId
    ): void {
        DB::selectOne(
            self::LOCK_SQL,
            [$schema, $storeId]
        );
    }

    private function tryLockStore(
        string $schema,
        int $storeId
    ): bool {
        $result = DB::connection(self::SECONDARY)
            ->selectOne(
                "SELECT CASE
                    WHEN pg_try_advisory_xact_lock(
                        hashtextextended(
                            'dentalcare:store:'
                            || CAST(? AS text)
                            || ':'
                            || CAST(? AS bigint)::text,
                            0::bigint
                        )
                    )
                    THEN 1
                    ELSE 0
                END AS acquired",
                [$schema, $storeId]
            );

        return (int) $result->acquired === 1;
    }

    public function test_same_store_is_locked(): void
    {
        DB::beginTransaction();

        $this->lockStore('clinic_1', 1);

        $this->assertFalse(
            $this->tryLockStore('clinic_1', 1)
        );
    }

    public function test_different_stores_are_independent(): void
    {
        DB::beginTransaction();

        $this->lockStore('clinic_1', 1);

        $this->assertTrue(
            $this->tryLockStore('clinic_1', 2)
        );

        $this->assertFalse(
            $this->tryLockStore('clinic_1', 1)
        );
    }

    public function test_different_tenant_keys_are_independent(): void
    {
        DB::beginTransaction();

        $this->lockStore('clinic_1', 1);

        $this->assertTrue(
            $this->tryLockStore('clinic_2', 1)
        );

        $this->assertFalse(
            $this->tryLockStore('clinic_1', 1)
        );
    }

    public function test_commit_releases_store_lock(): void
    {
        DB::beginTransaction();

        $this->lockStore('clinic_1', 1);

        $this->assertFalse(
            $this->tryLockStore('clinic_1', 1)
        );

        DB::commit();

        $this->assertTrue(
            $this->tryLockStore('clinic_1', 1)
        );
    }

    public function test_rollback_releases_store_lock(): void
    {
        DB::beginTransaction();

        $this->lockStore('clinic_1', 1);

        $this->assertFalse(
            $this->tryLockStore('clinic_1', 1)
        );

        DB::rollBack();

        $this->assertTrue(
            $this->tryLockStore('clinic_1', 1)
        );
    }

    public function test_same_transaction_can_reacquire_lock(): void
    {
        DB::beginTransaction();

        $this->lockStore('clinic_1', 1);
        $this->lockStore('clinic_1', 1);

        $this->assertFalse(
            $this->tryLockStore('clinic_1', 1)
        );

        DB::commit();

        $this->assertTrue(
            $this->tryLockStore('clinic_1', 1)
        );
    }
}