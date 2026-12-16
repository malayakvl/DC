<?php

namespace Tests\Feature\Act;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use App\Services\Act\ActDraftService;

class ActDraftServiceTest extends TestCase
{
    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const POSTED_ACT_ID = 9626;
    private const STORE_ID = 2;
    private const FILIAL_ID = 1;
    private const OTHER_FILIAL_ID = 2;

    private const TABLES = [
        'acts',
        'act_items',
        'store_batches',
        'store_balances',
        'store_movements',
        'act_service_financials',
        'act_material_financials',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (
            !app()->environment('testing')
            || DB::connection()->getDatabaseName() !== 'dentalcare_test'
        ) {
            throw new \LogicException(
                'Integration tests require dentalcare_test database.'
            );
        }

        $database = DB::selectOne(
            'SELECT current_database() AS db'
        )->db;

        if ($database !== 'dentalcare_test') {
            throw new \LogicException(
                'Unsafe database connection: ' . $database
            );
        }

        DB::statement(
            'SET search_path TO clinic_1, public, core'
        );


    }

    private function assertMoney(
        string $expected,
        mixed $actual,
        string $message = ''
    ): void {
        $this->assertNotNull($actual, $message);

        $this->assertSame(
            0,
            bccomp((string) $actual, $expected, 2),
            $message ?: "Expected {$expected}, got {$actual}"
        );
    }

    private function actNumberSequenceState(): array
    {
        $sequence = DB::selectOne("
        SELECT last_value, is_called
        FROM clinic_1.act_number_seq
    ");

        return [
            'last_value' => (int) $sequence->last_value,
            'is_called' => (bool) $sequence->is_called,
        ];
    }

    public function test_cannot_update_act_from_another_filial(): void {
        $service = app(ActDraftService::class);

        DB::beginTransaction();

        try {
            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('draft', $originalAct->status);

            DB::table('acts')
                ->where('id', self::ACT_ID)
                ->update([
                    'filial_id' => self::OTHER_FILIAL_ID,
                ]);

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertSame(
                self::OTHER_FILIAL_ID,
                (int) $originalAct->filial_id
            );

            $this->assertNotNull($originalAct);
            //
            $this->assertSame(
                self::OTHER_FILIAL_ID,
                (int) $originalAct->filial_id
            );

            $this->expectException(ValidationException::class);

            $this->expectExceptionMessage(
                'Акт не знайдено.'
            );

            $payload = [
                'act_number' => '151226-0000999',
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => 6377,
                'doctor_id' => 4,
                'visit_id' => 53,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'draft-test-002',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [],
                    ],
                    [
                        'row_id' => 'draft-test-003',
                        'pricing_id' => 21,
                        'quantity' => '1',
                        'components' => [],
                    ],
                ],
            ];

            $service->save(
                self::CLINIC_ID,
                self::FILIAL_ID,
                self::STORE_ID,
                self::ACT_ID,
                $payload
            );
        }
        finally {
            DB::rollBack();
        }
    }

    public function test_can_save_draft_with_material_shortage(): void
    {
        $service = app(ActDraftService::class);

        DB::beginTransaction();

        try {
            // ARRANGE — подготавливаем данные

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);

            $availableQuantity = DB::table('store_batches')
                ->where('store_id', self::STORE_ID)
                ->where('material_id', 2)
                ->sum('fact_qty_left');

            $requiredQuantity = '100.0000';

            // Убеждаемся, что материала действительно не хватает
            $this->assertSame(
                -1,
                bccomp(
                    (string) $availableQuantity,
                    $requiredQuantity,
                    4
                )
            );

            $payload = [
                'act_number' => '151226-0000998',
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'shortage-test-001',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [
                            [
                                'material_id' => 2,
                                'quantity' => $requiredQuantity,
                                'mark_up' => '25.0000',
                            ],
                        ],
                    ],
                ],
            ];

            // ACT — сохраняем черновик

            $actId = $service->save(
                self::CLINIC_ID,
                self::FILIAL_ID,
                self::STORE_ID,
                null,
                $payload
            );

            // ASSERT — проверяем результат

            $act = DB::table('acts')
                ->where('id', $actId)
                ->first();

            $items = DB::table('act_items')
                ->where('act_id', $actId)
                ->get();

            $this->assertNotNull($act);
            $this->assertSame('draft', $act->status);
            $this->assertCount(1, $items);

            $item = $items->first();

            $this->assertSame(
                19,
                (int) $item->service_id
            );

            $components = json_decode(
                $item->components,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $this->assertCount(1, $components);

            $this->assertSame(
                2,
                (int) $components[0]['material_id']
            );

            $this->assertSame(
                0,
                bccomp(
                    $requiredQuantity,
                    (string) $components[0]['quantity'],
                    4
                )
            );

        } finally {
            DB::rollBack();
        }
    }

    private function inventoryAndFinanceSnapshot(): array
    {
        $tables = [
            'store_batches',
            'store_balances',
            'store_movements',
            'act_service_financials',
            'act_material_financials',
        ];

        $snapshot = [];

        foreach ($tables as $table) {
            $result = DB::selectOne("
            SELECT md5(
                COALESCE(
                    string_agg(data, ',' ORDER BY data),
                    ''
                )
            ) AS checksum
            FROM (
                SELECT row_to_json(t)::text AS data
                FROM {$table} t
            ) rows_data
        ");

            $snapshot[$table] = $result->checksum;
        }

        return $snapshot;
    }

    public function test_draft_does_not_change_inventory_or_finances(): void
    {
        $service = app(ActDraftService::class);

        DB::beginTransaction();

        try {
            // ARRANGE

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);

            $before = $this->inventoryAndFinanceSnapshot();

            $payload = [
                'act_number' => '151226-0000997',
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'inventory-test-001',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [
                            [
                                'material_id' => 2,
                                'quantity' => '1.0000',
                                'mark_up' => '25.0000',
                            ],
                            [
                                'material_id' => 16,
                                'quantity' => '1.0000',
                                'mark_up' => '40.0000',
                            ],
                        ],
                    ],
                ],
            ];

            // ACT — создание черновика

            $actId = $service->save(
                self::CLINIC_ID,
                self::FILIAL_ID,
                self::STORE_ID,
                null,
                $payload
            );

            // ASSERT

            $this->assertGreaterThan(0, $actId);

            $this->assertSame(
                $before,
                $this->inventoryAndFinanceSnapshot(),
                'Створення чернетки змінило склад або фінанси.'
            );

            // ACT — редактирование черновика

            $payload['rows'][0]['components'][0]['quantity']
                = '2.0000';

            $updatedActId = $service->save(
                self::CLINIC_ID,
                self::FILIAL_ID,
                self::STORE_ID,
                $actId,
                $payload
            );

            // ASSERT

            $this->assertSame($actId, $updatedActId);

            $this->assertSame(
                $before,
                $this->inventoryAndFinanceSnapshot(),
                'Редагування чернетки змінило склад або фінанси.'
            );

        } finally {
            DB::rollBack();
        }
    }

    public function test_draft_update_is_atomic(): void
    {
        $service = app(ActDraftService::class);

        DB::beginTransaction();

        try {
            // ARRANGE

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('draft', $originalAct->status);

            $originalItems = DB::table('act_items')
                ->where('act_id', self::ACT_ID)
                ->orderBy('id')
                ->get()
                ->toArray();

            $this->assertNotEmpty($originalItems);

            $originalInventory =
                $this->inventoryAndFinanceSnapshot();

            $payload = [
                'act_number' => '151226-0000996',
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'atomic-test-001',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [],
                    ],
                    [
                        'row_id' => 'atomic-test-002',
                        'pricing_id' => 21,
                        'quantity' => '1',
                        'components' => [],
                    ],
                ],
            ];

            // Искусственно создаём ошибку записи второй позиции.
            // NOT VALID — существующие записи не проверяются.

            DB::statement("
            ALTER TABLE act_items
            ADD CONSTRAINT test_atomic_failure
            CHECK (service_id <> 21)
            NOT VALID
        ");

            // ACT

            try {
                $service->save(
                    self::CLINIC_ID,
                    self::FILIAL_ID,
                    self::STORE_ID,
                    self::ACT_ID,
                    $payload
                );

                $this->fail(
                    'Очікувана помилка збереження не виникла.'
                );

            } catch (\Illuminate\Database\QueryException $e) {

                $this->assertSame(
                    '23514',
                    (string) $e->getCode()
                );

                $this->assertStringContainsString(
                    'test_atomic_failure',
                    $e->getMessage()
                );
            }

            // ASSERT — проверяем состояние ПОСЛЕ ошибки,
            // но ДО внешнего rollback.

            $currentAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $currentItems = DB::table('act_items')
                ->where('act_id', self::ACT_ID)
                ->orderBy('id')
                ->get()
                ->toArray();

            $this->assertEquals(
                $originalAct,
                $currentAct,
                'Шапка акта не була відновлена.'
            );

            $this->assertEquals(
                $originalItems,
                $currentItems,
                'Позиції акта не були відновлені.'
            );

            $this->assertSame(
                $originalInventory,
                $this->inventoryAndFinanceSnapshot()
            );

            $this->assertSame(
                1,
                DB::transactionLevel()
            );

        } finally {
            DB::rollBack();
        }
    }

    public function test_cannot_update_posted_act(): void
    {
        $service = app(ActDraftService::class);

        DB::beginTransaction();

        try {
            $originalAct = DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('posted', $originalAct->status);
            $this->assertSame(
                self::FILIAL_ID,
                (int) $originalAct->filial_id
            );

            $payload = [
                'act_number' => '151226-0000999',
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => 6377,
                'doctor_id' => 4,
                'visit_id' => 53,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'draft-test-002',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [],
                    ],
                    [
                        'row_id' => 'draft-test-003',
                        'pricing_id' => 21,
                        'quantity' => '1',
                        'components' => [],
                    ],
                ],
            ];
            $this->expectException(ValidationException::class);

            $this->expectExceptionMessage(
                'Акт проведено, оновлення заборонено.'
            );

            $service->save(
                self::CLINIC_ID,
                self::FILIAL_ID,
                self::STORE_ID,
                self::POSTED_ACT_ID,
                $payload
            );


        }
        finally {
            DB::rollBack();
        }
    }

    public function test_update_act_draft(): void
    {
        $service = app(ActDraftService::class);

        DB::beginTransaction();

        try {
            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            // проверяем наличие записи в базе
            $this->assertNotNull(
                $originalAct,
                'Source act not found.'
            );

            $this->assertSame('draft', $originalAct->status);

            // Arrange
            $payload = [
                'act_number' => '151226-0000999',
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => 6377,
                'doctor_id' => 4,
                'visit_id' => 53,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'draft-test-002',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [],
                    ],
                    [
                        'row_id' => 'draft-test-003',
                        'pricing_id' => 21,
                        'quantity' => '1',
                        'components' => [],
                    ],
                ],
            ];
            $sequenceBefore = $this->actNumberSequenceState();

            // Act
            $updatedActId = $service->save(
                self::CLINIC_ID,
                self::FILIAL_ID,
                self::STORE_ID,
                self::ACT_ID,
                $payload
            );

            $this->assertSame('draft', $originalAct->status);

            // Assert
            $actDraft = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();
            $actDraftItems = DB::table('act_items')
                ->where('act_id', self::ACT_ID)
                ->get();

            $this->assertSame(self::ACT_ID, $updatedActId);

            $this->assertNotNull($actDraft);

            // $actDraftItems — коллекция, поэтому проверяем её следующим образом
            $this->assertCount(2, $actDraftItems);

            $firstItem = $actDraftItems->firstWhere('service_id', 19);
            $secondItem = $actDraftItems->firstWhere('service_id', 21);

            $this->assertNotNull($firstItem);
            $this->assertNotNull($secondItem);

            $this->assertSame('draft', $actDraft->status);

            // Номер существующего акта не изменился.
            $this->assertSame(
                $originalAct->act_number,
                $actDraft->act_number
            );

// Номер, переданный клиентом, проигнорирован.
            $this->assertNotSame(
                $payload['act_number'],
                $actDraft->act_number
            );

// Редактирование не расходует номер последовательности.
            $this->assertSame(
                $sequenceBefore,
                $this->actNumberSequenceState(),
                'Редагування акта змінило послідовність номерів.'
            );

            $this->assertSame(
                $payload['patient_id'],
                (int) $actDraft->patient_id
            );

            // Проверяем обновлённые данные акта
            $this->assertSame(
                $payload['doctor_id'],
                (int) $actDraft->doctor_id
            );

            $this->assertSame(
                $payload['visit_id'],
                (int) $actDraft->visit_id
            );

            $this->assertSame(
                self::FILIAL_ID,
                (int) $actDraft->filial_id
            );

            // Добавляем финансовые assertions:
            $this->assertNotNull($firstItem);
            $this->assertNotNull($secondItem);

// Количество первой услуги
            $this->assertSame(
                0,
                bccomp('1.00', (string) $firstItem->qty, 2)
            );

// Количество второй услуги
            $this->assertSame(
                0,
                bccomp('1.00', (string) $secondItem->qty, 2)
            );

// Стоимость первой услуги
            $this->assertSame(
                0,
                bccomp('150.00', (string) $firstItem->total, 2)
            );

// Стоимость второй услуги
            $this->assertSame(
                0,
                bccomp('50.00', (string) $secondItem->total, 2)
            );

            // Общая стоимость акта
            $this->assertSame(
                0,
                bccomp('200.00', (string) $actDraft->total_amount, 2)
            );

        } finally {
            DB::rollBack();
        }
    }

    public function test_complete_act_draft(): void
    {
        $service = app(ActDraftService::class);

        $originalAct = DB::table('acts')
            ->where('id', self::ACT_ID)
            ->first();

        // проверяем наличие записи в базе
        $this->assertNotNull(
            $originalAct,
            'Source act not found.'
        );


        $payload = [
            'act_number' => '151226-0000999',
            'act_date' => '2026-12-14 10:15:00',
            'patient_id' => $originalAct->patient_id,
            'doctor_id' => $originalAct->doctor_id,
            'visit_id' => null,
            'status' => 'draft',
            'rows' => [
                [
                    'row_id' => 'draft-test-001',
                    'pricing_id' => 19,
                    'quantity' => '1',
                    'components' => [],
                ],
            ],
        ];

        DB::beginTransaction();

        try {
            $sequenceBefore = $this->actNumberSequenceState();

            $expectedSequenceNumber = $sequenceBefore['last_value']
                + ($sequenceBefore['is_called'] ? 1 : 0);

            $expectedActNumber = now()->format('dmy') . '-' . str_pad(
                    (string) $expectedSequenceNumber,
                    7,
                    '0',
                    STR_PAD_LEFT
                );

            $actId = $service->save(
                self::CLINIC_ID,
                self::FILIAL_ID,
                self::STORE_ID,
                null,
                $payload,
            );

            $actDraft = DB::table('acts')
                ->where('id', $actId)
                ->first();
            $actDraftItems = DB::table('act_items')
                ->where('act_id', $actId)
                ->get();


            // Assert
            $this->assertNotNull($actDraft);

            $this->assertSame('draft', $actDraft->status);

            $this->assertSame($actId, (int) $actDraft->id);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $actDraft->filial_id
            );

            $this->assertSame(
                $payload['doctor_id'],
                $actDraft->doctor_id
            );

            $this->assertSame(
                $payload['patient_id'],
                $actDraft->patient_id
            );

            // Проверяем точный номер, сгенерированный сервером.
            $this->assertSame(
                $expectedActNumber,
                $actDraft->act_number
            );

// Клиент не может назначить номер документа.
            $this->assertNotSame(
                $payload['act_number'],
                $actDraft->act_number
            );

// Последовательность использована ровно один раз.
            $this->assertSame(
                [
                    'last_value' => $expectedSequenceNumber,
                    'is_called' => true,
                ],
                $this->actNumberSequenceState()
            );

            // проверяем итеми акта
            $this->assertCount(
                count($payload['rows']),
                $actDraftItems
            );

            $actItem = $actDraftItems->first();

            $this->assertSame(
                $payload['rows'][0]['pricing_id'],
                (int) $actItem->service_id
            );

            $components = json_decode(
                $actItem->components,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $this->assertSame(
                $payload['rows'][0]['components'],
                $components
            );

//            $this->assertCount(1, $details);
            $this->assertMoney(
                '150.00',
                $actDraft->total_amount,
                "Act {$actId}: total amount from {$actDraft->act_number}"
            );
        } finally {
            DB::rollBack();
        }
    }

    public function test_new_acts_receive_unique_sequential_numbers(): void
    {
        $service = app(ActDraftService::class);

        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);

            // Создаём акты вообще без номера в payload.

            $payload = [
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'sequence-test-001',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [],
                    ],
                ],
            ];

            $sequenceBefore = $this->actNumberSequenceState();

            $expectedFirstNumber = $sequenceBefore['last_value']
                + ($sequenceBefore['is_called'] ? 1 : 0);

            $firstActId = $service->save(
                self::CLINIC_ID,
                self::FILIAL_ID,
                self::STORE_ID,
                null,
                $payload
            );

            $secondActId = $service->save(
                self::CLINIC_ID,
                self::FILIAL_ID,
                self::STORE_ID,
                null,
                $payload
            );

            $firstAct = DB::table('acts')
                ->where('id', $firstActId)
                ->first();

            $secondAct = DB::table('acts')
                ->where('id', $secondActId)
                ->first();

            $this->assertNotNull($firstAct);
            $this->assertNotNull($secondAct);

            $this->assertNotSame($firstActId, $secondActId);

            $this->assertSame('draft', $firstAct->status);
            $this->assertSame('draft', $secondAct->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $firstAct->filial_id
            );

            $this->assertSame(
                self::FILIAL_ID,
                (int) $secondAct->filial_id
            );

            $this->assertNotSame(
                $firstAct->act_number,
                $secondAct->act_number
            );

            $firstNumber = (int) explode(
                '-',
                $firstAct->act_number
            )[1];

            $secondNumber = (int) explode(
                '-',
                $secondAct->act_number
            )[1];

            $this->assertSame(
                $expectedFirstNumber,
                $firstNumber
            );

            $this->assertSame(
                $firstNumber + 1,
                $secondNumber
            );

            $this->assertSame(
                [
                    'last_value' => $secondNumber,
                    'is_called' => true,
                ],
                $this->actNumberSequenceState()
            );

            $this->assertMoney(
                '150.00',
                $firstAct->total_amount
            );

            $this->assertMoney(
                '150.00',
                $secondAct->total_amount
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_draft_preserves_and_removes_breakage_without_stock_changes(): void
    {
        DB::beginTransaction();
        try {
            $act = DB::table('acts')->where('id', self::ACT_ID)->sole();
            $before = $this->inventoryAndFinanceSnapshot();
            $payload = [
                'act_date' => $act->act_date, 'patient_id' => $act->patient_id,
                'doctor_id' => $act->doctor_id, 'visit_id' => null, 'status' => 'draft',
                'rows' => [['row_id' => 'breakage-draft', 'pricing_id' => 19, 'quantity' => '1',
                    'components' => [['material_id' => 16, 'quantity' => '1.0000',
                        'mark_up' => '40.0000', 'broken_batch_ids' => [196]]]]],
            ];
            $service = app(ActDraftService::class);
            $id = $service->save(self::CLINIC_ID, self::FILIAL_ID, self::STORE_ID, self::ACT_ID, $payload);
            $this->assertSame(self::ACT_ID, $id);
            $item = DB::table('act_items')->where('act_id', $id)->sole();
            $components = json_decode($item->components, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame([196], $components[0]['broken_batch_ids']);
            $this->assertMoney('171.98', $item->total);
            $this->assertSame($before, $this->inventoryAndFinanceSnapshot());
            $payload['rows'][0]['components'][0]['broken_batch_ids'] = [];
            $service->save(self::CLINIC_ID, self::FILIAL_ID, self::STORE_ID, $id, $payload);
            $item = DB::table('act_items')->where('act_id', $id)->sole();
            $components = json_decode($item->components, true, 512, JSON_THROW_ON_ERROR);
            $this->assertEmpty($components[0]['broken_batch_ids'] ?? []);
            $this->assertMoney('171.98', $item->total);
            $this->assertSame($before, $this->inventoryAndFinanceSnapshot());
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
        }
    }

}
