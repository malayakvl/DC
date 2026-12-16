<?php
namespace Tests\Feature\Invoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InvoiceTestCase;

final class InvoiceConcurrencyTest extends InvoiceTestCase
{
    // Override only the transaction hook for this class. Fixtures must be committed.
    public function beginDatabaseTransaction(): void {}

    private function race(string $scenario): void
    {
        $this->assertSame('dentalcare_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertSame(0, DB::transactionLevel());
        $jobs = []; $payload = null; $ids = []; $committed = false;
        $dir = sys_get_temp_dir().'/dc-race-'.Str::uuid();
        if (!mkdir($dir, 0700)) { throw new \RuntimeException('Cannot create worker directory'); }
        try {
            DB::transaction(function () use ($scenario, &$payload, &$ids, &$requests) {
                $this->createClinicContext(['invoice-incoming-create', 'invoice-incoming-edit']);
                $payload = $this->createInvoicePayload();
                if ($scenario === 'overflow') {
                    $payload['rows'][0]['quantity'] = '60000000';
                    $payload['rows'][0]['fact_qty'] = '60000000';
                }
                $first = $this->saveInvoice($payload);
                $ids[] = $first->id;
                $a = array_merge($payload, ['id' => $first->id, 'status' => 'posted']);
                $b = $a;
                if ($scenario !== 'same') {
                    $second = $payload;
                    $second['invoice_number'] = 'TEST-'.Str::uuid();
                    $doc = $this->saveInvoice($second);
                    $ids[] = $doc->id;
                    $b = array_merge($second, ['id' => $doc->id, 'status' => 'posted']);
                    DB::table($this->clinicTable('store_balances'))->insert([
                        'store_id' => $payload['store_id'], 'material_id' => $payload['rows'][0]['product_id'],
                        'qty' => 0, 'fact_qty' => 0,
                    ]);
                }
                $requests = [$a, $b];
            });
            $committed = true;
            DB::beginTransaction();
            if ($scenario === 'same') {
                DB::table($this->clinicTable('invoices'))->where('id', $ids[0])->lockForUpdate()->first();
            } else {
                DB::table($this->clinicTable('store_balances'))->where('store_id', $payload['store_id'])->where('material_id', $payload['rows'][0]['product_id'])->lockForUpdate()->first();
            }
            foreach ($requests as $i => $request) {
                $name = 'dc-race-'.Str::uuid();
                $result = "$dir/$i.json";
                $env = array_merge(getenv(), ['APP_ENV'=>'testing', 'DB_DATABASE'=>'dentalcare_test', 'DC_CONCURRENCY_JOB'=>json_encode([
                    'name'=>$name, 'result'=>$result, 'user'=>$this->clinicUser->id, 'filial'=>$this->filialId, 'payload'=>$request,
                ], JSON_THROW_ON_ERROR)]);
                $process = proc_open([PHP_BINARY, base_path('vendor/bin/phpunit'), '--configuration', base_path('phpunit.xml'), base_path('tests/Support/InvoiceConcurrencyWorker.php')], [0=>['pipe','r'],1=>['file',"$dir/$i.log",'w'],2=>['file',"$dir/$i.err",'w']], $pipes, base_path(), $env);
                if (!is_resource($process)) { throw new \RuntimeException('Cannot start worker'); }
                fclose($pipes[0]);
                $jobs[] = compact('process','name','result','i');
            }
            $deadline = microtime(true)+15;
            do {
                // PostgreSQL caches activity snapshots within a transaction.
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::selectOne('SELECT count(*) AS n FROM pg_stat_activity WHERE application_name IN (?, ?) AND cardinality(pg_blocking_pids(pid)) > 0', [$jobs[0]['name'], $jobs[1]['name']])->n;
                if ((int)$waiting === 2) { break; }
                usleep(50000);
            } while (microtime(true)<$deadline);
            $this->assertSame(2, (int)$waiting, 'Both workers must actually wait on locks.');
            DB::commit();
            $statuses = [];
            $deadline = microtime(true)+40;
            foreach ($jobs as $job) {
                while (proc_get_status($job['process'])['running'] && microtime(true)<$deadline) { usleep(50000); }
                $this->assertFalse(proc_get_status($job['process'])['running'], 'Worker timed out');
                $this->assertFileExists($job['result'], file_get_contents($dir.'/'.$job['i'].'.log').file_get_contents($dir.'/'.$job['i'].'.err'));
                $statuses[] = json_decode(file_get_contents($job['result']), true, 512, JSON_THROW_ON_ERROR)['status'];
            }
            sort($statuses);
            $this->assertSame(match($scenario) {'same'=>[302,409], 'overflow'=>[302,422], default=>[302,302]}, $statuses);
            $count = $scenario === 'different' ? 2 : 1;
            $docs = DB::table($this->clinicTable('invoices'))->whereIn('id',$ids)->get();
            $this->assertCount(count($ids),$docs);
            $this->assertCount($count,$docs->where('status','posted'));
            $this->assertCount(count($ids)-$count,$docs->where('status','draft'));
            $posted = $docs->where('status','posted')->pluck('id')->all();
            $batches = DB::table($this->clinicTable('store_batches'))->whereIn('invoice_id',$ids)->get();
            $moves = DB::table($this->clinicTable('store_movements'))->where('document_type','income')->whereIn('document_id',$ids)->get();
            $finance = DB::table($this->clinicTable('supplier_movements'))->where('document_type','income')->whereIn('document_id',$ids)->get();
            foreach ([$batches,$moves,$finance] as $records) { $this->assertCount($count,$records); }
            foreach ($posted as $id) {
                $this->assertCount(1,$batches->where('invoice_id',$id));
                $this->assertCount(1,$moves->where('document_id',$id));
                $this->assertCount(1,$finance->where('document_id',$id));
                $this->assertSame('200.00',(string)$finance->where('document_id',$id)->first()->total_sum);
                $this->assertSame('200.00',(string)$batches->where('invoice_id',$id)->first()->cost_total);
                $this->assertSame('200.00',(string)$moves->where('document_id',$id)->first()->cost_amount);
            }
            $balance = DB::table($this->clinicTable('store_balances'))->where('store_id',$payload['store_id'])->where('material_id',$payload['rows'][0]['product_id'])->first();
            $this->assertSame(sprintf('%.4F',$count*(float)$payload['rows'][0]['quantity']),(string)$balance->qty);
            $this->assertSame(sprintf('%.4F',$count*(float)$payload['rows'][0]['fact_qty']),(string)$balance->fact_qty);
        } finally {
            if (DB::transactionLevel()>0) { DB::rollBack(); }
            foreach ($jobs as $job) {
                if (proc_get_status($job['process'])['running']) { proc_terminate($job['process'], 9); }
                proc_close($job['process']);
            }
            if ($committed) {
                DB::transaction(function () use ($payload,$ids) {
                    if (DB::selectOne('SELECT current_database() AS name')->name !== 'dentalcare_test') { throw new \RuntimeException('Unsafe cleanup'); }
                    $store = $payload['store_id']; $material = $payload['rows'][0]['product_id']; $user = $this->clinicUser->id;
                    DB::table($this->clinicTable('store_movements'))->where('store_id',$store)->where('material_id',$material)->delete();
                    DB::table($this->clinicTable('store_batches'))->where('store_id',$store)->where('material_id',$material)->delete();
                    DB::table($this->clinicTable('store_balances'))->where('store_id',$store)->where('material_id',$material)->delete();
                    DB::table($this->clinicTable('supplier_movements'))->where('supplier_id',$payload['supplier_id'])->whereIn('document_id',$ids)->delete();
                    DB::table($this->clinicTable('invoice_items'))->whereIn('invoice_id',$ids)->delete();
                    DB::table($this->clinicTable('invoices'))->whereIn('id',$ids)->delete();
                    foreach (['stores'=>$store,'materials'=>$material,'suppliers'=>$payload['supplier_id']] as $table=>$id) { DB::table($this->clinicTable($table))->where('id',$id)->delete(); }
                    DB::table($this->clinicTable('clinic_filial_user'))->where('user_id',$user)->where('filial_id',$this->filialId)->delete();
                    DB::table($this->clinicTable('role_has_permissions'))->where('role_id',$this->roleId)->delete();
                    DB::table($this->clinicTable('roles'))->where('id',$this->roleId)->delete();
                    DB::table($this->clinicTable('clinic_filials'))->where('id',$this->filialId)->delete();
                    DB::table('core.clinic_user')->where('user_id',$user)->where('clinic_id',1)->delete();
                    DB::table('core.users')->where('id',$user)->delete();
                });
            }
            foreach (glob($dir.'/*') ?: [] as $file) { unlink($file); }
            rmdir($dir);
        }
    }
    public function test_same_draft_cannot_be_posted_twice(): void { $this->race('same'); }
    public function test_two_invoices_accumulate_stock(): void { $this->race('different'); }
    public function test_concurrent_overflow_rolls_back(): void { $this->race('overflow'); }
}
