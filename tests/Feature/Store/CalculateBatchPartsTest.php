<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Services\Inventory\BatchAllocationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ClinicTestCase;

final class CalculateBatchPartsTest extends ClinicTestCase
{
    private function calculate(array $args): array
    {
        return array_map(static fn ($row) => (array) $row, DB::select(
            'SELECT batch_index, qty::numeric(12,4), fact_qty::numeric(12,4),
                    cost_total::numeric(16,2), price_per_unit::numeric(20,8),
                    uses_total::numeric(12,4), uses_left::numeric(12,4)
             FROM core.calculate_batch_parts(?::numeric, ?::numeric, ?::numeric,
                 ?::boolean, ?::numeric, ?::numeric) ORDER BY batch_index',
            $args
        ));
    }

    public static function validParts(): array
    {
        return [
            'material' => [['2','20','200',false,null,null], [['2.0000','20.0000','200.00','10.00000000',null,null]]],
            'fractional' => [['0.125','1.25','2.50',false,null,null], [['0.1250','1.2500','2.50','2.00000000',null,null]]],
            'round unit price' => [['1','3','100',false,null,null], [['1.0000','3.0000','100.00','33.33333333',null,null]]],
            'free material' => [['1','2','0',false,null,null], [['1.0000','2.0000','0.00','0.00000000',null,null]]],
            'new instrument' => [['1','1','1000',true,'50','50'], [['1.0000','1.0000','1000.00','1000.00000000','50.0000','50.0000']]],
            'used instrument' => [['1','1','400',true,'20','20'], [['1.0000','1.0000','400.00','400.00000000','20.0000','20.0000']]],
            'exhausted' => [['1','1','0',true,'50','0'], [['1.0000','1.0000','0.00','0.00000000','50.0000','0.0000']]],
            'free instrument with resource' => [['1','1','0',true,'50','50'], [['1.0000','1.0000','0.00','0.00000000','50.0000','50.0000']]],
            'split' => [['1','3','100',true,'50','50'], [
                ['0.3334','1.0000','33.34','33.34000000','50.0000','50.0000'],
                ['0.3333','1.0000','33.33','33.33000000','50.0000','50.0000'],
                ['0.3333','1.0000','33.33','33.33000000','50.0000','50.0000']]],
            'smallest split' => [['0.0001','2','0.01',true,'1','1'], [
                ['0.0001','1.0000','0.01','0.01000000','1.0000','1.0000'],
                ['0.0000','1.0000','0.00','0.00000000','1.0000','1.0000']]],
        ];
    }

    #[DataProvider('validParts')]
    public function test_calculate_valid_parts(array $args, array $expected): void
    {
        $rows = $this->calculate($args);
        $this->assertCount(count($expected), $rows);
        $qty = $fact = $cost = '0';
        foreach ($rows as $i => $row) {
            $this->assertSame($i + 1, (int) $row['batch_index']);
            $actual = [];
            foreach (['qty','fact_qty','cost_total','price_per_unit','uses_total','uses_left'] as $key) {
                $actual[] = $row[$key] === null ? null : (string) $row[$key];
            }
            $this->assertSame($expected[$i], $actual);
            $qty = bcadd($qty, $actual[0], 4);
            $fact = bcadd($fact, $actual[1], 4);
            $cost = bcadd($cost, $actual[2], 2);
        }
        $this->assertSame(bcadd($args[0], '0', 4), $qty);
        $this->assertSame(bcadd($args[1], '0', 4), $fact);
        $this->assertSame(bcadd($args[2], '0', 2), $cost);
    }

    public static function invalidParts(): array
    {
        $ordinary = ['1','1','1',false,null,null];
        $instrument = ['1','1','1',true,'50','50'];
        $cases = [];
        foreach ([0 => 'Invalid package quantity', 1 => 'Invalid physical quantity'] as $index => $message) {
            foreach ([null,'0','-1','0.00001','100000000','NaN','Infinity','-Infinity'] as $i => $value) {
                $args = $ordinary; $args[$index] = $value;
                $cases["quantity {$index} case {$i}"] = [$args,$message];
            }
        }
        foreach ([null,'-1','0.001','100000000000000','NaN','Infinity','-Infinity'] as $i => $value) {
            $args = $ordinary; $args[2] = $value;
            $cases["cost {$i}"] = [$args,'Invalid batch cost'];
        }
        foreach ([null,'0','-1','1.5','100000000','NaN','Infinity','-Infinity'] as $i => $value) {
            $args = $instrument; $args[4] = $value;
            $cases["total resource {$i}"] = [$args,'Invalid total instrument resource'];
        }
        foreach ([null,'-1','1.5','51','NaN','Infinity','-Infinity'] as $i => $value) {
            $args = $instrument; $args[5] = $value;
            $cases["remaining resource {$i}"] = [$args,'Invalid remaining instrument resource'];
        }
        return $cases + [
            'missing flag' => [['1','1','1',null,null,null],'Instrument flag is required'],
            'fractional instrument' => [['1','1.5','1',true,'50','50'],'Instrument quantity must be integer'],
            'exhausted with cost' => [['1','1','1',true,'50','0'],'Exhausted instrument must have zero cost'],
            'inconsistent lifecycle' => [['1','1','400',true,'50','20'],'Initial accounting resource must equal remaining resource'],
            'ordinary total resource' => [['1','1','1',false,'50',null],'Consumable material cannot have instrument resource'],
            'ordinary remaining resource' => [['1','1','1',false,null,'0'],'Consumable material cannot have instrument resource'],
            'price overflow' => [['1','0.0001','100000000',false,null,null],'Batch unit price exceeds allowed precision'],
        ];
    }

    #[DataProvider('invalidParts')]
    public function test_calculate_rejects_invalid_parts(array $args, string $message): void
    {
        // A nested transaction gives PostgreSQL a savepoint when the test already runs in a transaction.
        try {
            DB::transaction(fn () => $this->calculate($args));
            $this->fail('Invalid batch parameters were accepted.');
        } catch (QueryException $e) {
            $this->assertSame('P0001', (string) $e->getCode());
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_used_instrument_parts_are_compatible_with_allocation(): void
    {
        $row = $this->calculate(['1','1','400',true,'20','20'])[0];
        $pool = [1 => [$this->allocationBatch($row)]];
        $service = new BatchAllocationService();
        foreach (['1','9','10'] as $i => $uses) {
            $result = $service->allocate($pool, 1, $uses, true);
            $this->assertFalse($result['has_shortage']);
            $this->assertSame(['20.00','180.00','200.00'][$i], $result['raw_cost']);
            $this->assertSame('1.0000', $pool[1][0]['fact_qty_left']);
        }
        $this->assertSame('0.0000', $pool[1][0]['uses_left']);
        $this->assertSame('0.00', $pool[1][0]['cost_left']);
        $result = $service->allocate($pool, 1, '3', true);
        $this->assertFalse($result['has_shortage']);
        $this->assertSame('0.00', $result['raw_cost']);
        $this->assertSame('3.0000', $result['zero_cost_uses'][0]['uses_qty']);
    }

    public function test_exhausted_parts_are_compatible_with_zero_cost_use(): void
    {
        $row = $this->calculate(['1','1','0',true,'50','0'])[0];
        $pool = [1 => [$this->allocationBatch($row)]];
        $before = $pool;
        $result = (new BatchAllocationService())->allocate($pool, 1, '3', true);
        $this->assertFalse($result['has_shortage']);
        $this->assertSame('0.00', $result['raw_cost']);
        $this->assertSame([], $result['batches']);
        $this->assertSame('3.0000', $result['zero_cost_uses'][0]['uses_qty']);
        $this->assertSame($before, $pool);
    }

    private function allocationBatch(array $row): array
    {
        unset($row['batch_index']);
        foreach ($row as $key => $value) {
            $row[$key] = $value === null ? null : (string) $value;
        }
        return $row + [
            'id' => 1, 'store_id' => 1, 'material_id' => 1,
            'arrived_at' => '2026-01-01', 'expiry_date' => null,
            'qty_left' => $row['qty'], 'fact_qty_left' => $row['fact_qty'],
            'cost_left' => $row['cost_total'],
        ];
    }
}
