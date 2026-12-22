<?php

namespace Tests\Feature;

use App\Models\DbmReceipt;
use App\Models\DbmUpload;
use App\Models\MappingCustomer;
use App\Models\User;
use Spatie\Permission\Models\Role;
use App\Services\AccurateApiClient;
use App\Services\PelunasanDbmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class PelunasanDbmJournalTest extends TestCase
{
    use RefreshDatabase;

    private function makeReceipt(array $lines, array $overrides = []): DbmReceipt
    {
        $total = array_sum(array_column($lines, 'payment_amount'))
            + (float) ($overrides['cheque_extra'] ?? 0);

        $upload = DbmUpload::create([
            'file_name' => 'test.xml',
            'receipt_count' => 1,
            'line_count' => count($lines),
            'total_amount' => $total,
        ]);

        $receipt = DbmReceipt::create(array_merge([
            'upload_id' => $upload->id,
            'sequence_no' => 'DBM-TEST-0001',
            'payment_date' => '2026-01-02',
            'bank_account' => '110201',
            'cheque_date' => '2026-01-02',
            'cheque_amount' => $total,
            'bill_to_id' => 'SINTJOO F-007-T',
            'bill_to_id_ext' => 'KTP-231',
            'is_ppn' => true,
            'status' => DbmReceipt::STATUS_FAILED,
        ], $overrides));

        foreach ($lines as $line) {
            $receipt->lines()->create(array_merge([
                'disctaken_amount' => 0,
            ], $line));
        }

        return $receipt->fresh('lines');
    }

    private function addInvoice(string $doc, string $customer, float $total, float $dpp, float $ppn): void
    {
        DB::table('detail_sales')->insert([
            'source_type' => 'external',
            'customer_code' => $customer,
            'customer_name' => $customer,
            'doc_number' => $doc,
            'transaction_date' => '2025-12-10',
            'invoice_amount' => $total,
            'amount' => $dpp,
            'tax_base' => $ppn,
            'discount' => 0,
            'return_amount' => 0,
            'owing' => $total,
            'payment_amount' => 0,
            'calculate_field' => 0,
            'is_received' => 0,
            'is_exchanged' => 0,
        ]);
    }

    private function makeAdmin(): User
    {
        MappingCustomer::create([
            'kode_internal' => 'SINTJOO F-007-T',
            'kode_external' => 'KTP-231',
            'nama_internal' => 'HERIYANTO',
            'nama_external' => 'HERIYANTO',
        ]);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        return $user;
    }

    public function test_journal_plan_ppn_dan_memo_per_invoice(): void
    {
        MappingCustomer::create([
            'kode_internal' => 'SINTJOO F-007-T',
            'kode_external' => 'KTP-231',
            'nama_internal' => 'HERIYANTO',
            'nama_external' => 'HERIYANTO',
        ]);
        $this->addInvoice('DMXB25120391', 'KTP-231', 68198400, 61440000, 6758400);
        $this->addInvoice('DMXB25120472', 'KTP-231', 39960000, 36000000, 3960000);

        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXB25120391', 'payment_amount' => 61440000],
            ['ar_invoice_id' => 'DMXB25120472', 'payment_amount' => 36000000],
        ], ['sequence_no' => 'DBM-2601-0024']);

        $plan = app(PelunasanDbmService::class)->journalPlan($receipt, false);

        $this->assertTrue($plan['ok']);
        $this->assertSame('DBM-2601-0024', $plan['number']);
        $this->assertSame(108158400.0, (float) $plan['totals']['debit']);
        $this->assertSame(108158400.0, (float) $plan['totals']['credit']);
        $this->assertCount(4, $plan['lines']);

        [$bank, $ppn, $ar1, $ar2] = $plan['lines'];

        $this->assertSame('110201', $bank['account_no']);
        $this->assertSame('DEBIT', $bank['amount_type']);
        $this->assertSame(97440000.0, (float) $bank['amount']);
        $this->assertSame(
            'Pelunasan Customer - KTP-231 HERIYANTO - Tanggal 02/01/2026 - (2 invoice)',
            $bank['memo']
        );
        $this->assertSame($bank['memo'], $plan['description']);

        $this->assertSame('210410', $ppn['account_no']);
        $this->assertSame(10718400.0, (float) $ppn['amount']);
        $this->assertSame('Diskon PPN - Pelunasan DBM-2601-0024', $ppn['memo']);

        $this->assertSame('110301', $ar1['account_no']);
        $this->assertSame('CREDIT', $ar1['amount_type']);
        $this->assertSame(68198400.0, (float) $ar1['amount']);
        $this->assertSame('KTP-231', $ar1['customer_no']);
        $this->assertSame(
            'Pelunasan invoice - DMXB25120391 - KTP-231 HERIYANTO - 02/01/2026 - 1/2',
            $ar1['memo']
        );

        $this->assertSame(39960000.0, (float) $ar2['amount']);
        $this->assertSame(
            'Pelunasan invoice - DMXB25120472 - KTP-231 HERIYANTO - 02/01/2026 - 2/2',
            $ar2['memo']
        );
    }

    public function test_journal_plan_invoice_tanpa_detail_dan_pembayaran_sebagian(): void
    {
        $this->addInvoice('DMXB25120803', 'KTP-231', 35500000, 35500000, 0);

        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXB25120803', 'payment_amount' => 20000000],
            ['ar_invoice_id' => 'DMXS25999999', 'payment_amount' => 5000000],
        ], ['is_ppn' => false]);

        $plan = app(PelunasanDbmService::class)->journalPlan($receipt, false);

        $this->assertTrue($plan['ok']);
        $this->assertSame(25000000.0, (float) $plan['totals']['debit']);
        $this->assertSame(25000000.0, (float) $plan['totals']['credit']);
        $this->assertSame(1, $plan['summary']['partial']);
        $this->assertSame(1, $plan['summary']['without_detail']);
        $this->assertNotEmpty($plan['warnings']);
    }

    public function test_journal_plan_lebih_bayar_kecil_masuk_pendapatan_lain_lain(): void
    {
        $this->addInvoice('DMXS25120001', 'KTP-231', 12887100, 11610000, 1277100);

        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXS25120001', 'payment_amount' => 11610000],
        ], ['cheque_extra' => 8]);

        $plan = app(PelunasanDbmService::class)->journalPlan($receipt, false);

        $this->assertTrue($plan['ok']);
        $this->assertSame((float) $plan['totals']['debit'], (float) $plan['totals']['credit']);

        $overpay = collect($plan['lines'])->firstWhere('account_no', '710400');
        $this->assertNotNull($overpay);
        $this->assertSame('CREDIT', $overpay['amount_type']);
        $this->assertSame(8.0, (float) $overpay['amount']);
    }

    public function test_journal_plan_menolak_invoice_tahun_2026(): void
    {
        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXB26011256', 'payment_amount' => 3690000],
        ]);

        $plan = app(PelunasanDbmService::class)->journalPlan($receipt, true);

        $this->assertFalse($plan['ok']);
        $this->assertStringContainsString('gunakan Kirim ke Accurate biasa', implode(' ', $plan['issues']));
    }

    public function test_create_journal_menyimpan_dan_menandai_terkirim(): void
    {
        MappingCustomer::create([
            'kode_internal' => 'SINTJOO F-007-T',
            'kode_external' => 'KTP-231',
            'nama_internal' => 'HERIYANTO',
            'nama_external' => 'HERIYANTO',
        ]);
        $this->addInvoice('DMXB25120391', 'KTP-231', 68198400, 61440000, 6758400);

        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXB25120391', 'payment_amount' => 61440000],
        ], ['sequence_no' => 'DBM-2601-0024']);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('findByNumber')->once()
            ->with('journal-voucher', 'DBM-2601-0024')
            ->andReturn(null);
        $client->shouldReceive('post')->once()
            ->with('/accurate/api/journal-voucher/save.do', Mockery::on(function ($payload) {
                $lines = $payload['detailJournalVoucher'] ?? [];

                return ($payload['number'] ?? null) === 'DBM-2601-0024'
                    && ($payload['transDate'] ?? null) === '02/01/2026'
                    && count($lines) === 3
                    && ($lines[0]['accountNo'] ?? null) === '110201'
                    && ($lines[1]['accountNo'] ?? null) === '210410'
                    && ($lines[2]['accountNo'] ?? null) === '110301'
                    && ($lines[2]['customerNo'] ?? null) === 'KTP-231'
                    && ($lines[2]['subsidiaryType'] ?? null) === 'CUSTOMER';
            }))
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['d' => ['id' => 555, 'number' => 'DBM-2601-0024']],
                'message' => null,
            ]);

        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $result = app(PelunasanDbmService::class)->createReceiptJournal($receipt, null);

        $this->assertTrue($result['ok']);
        $receipt->refresh();
        $this->assertSame(DbmReceipt::STATUS_SENT, $receipt->status);
        $this->assertSame(DbmReceipt::CREATED_VIA_JOURNAL, $receipt->created_via);
        $this->assertSame(555, $receipt->accurate_id);
        $this->assertSame('DBM-2601-0024', $receipt->accurate_number);
    }

    public function test_create_journal_nomor_sudah_ada_menandai_terkirim(): void
    {
        MappingCustomer::create([
            'kode_internal' => 'SINTJOO F-007-T',
            'kode_external' => 'KTP-231',
            'nama_internal' => 'HERIYANTO',
            'nama_external' => 'HERIYANTO',
        ]);
        $this->addInvoice('DMXB25120391', 'KTP-231', 68198400, 61440000, 6758400);

        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXB25120391', 'payment_amount' => 61440000],
        ], ['sequence_no' => 'DBM-2601-0024']);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('findByNumber')->once()
            ->with('journal-voucher', 'DBM-2601-0024')
            ->andReturn(['id' => 77, 'number' => 'DBM-2601-0024']);
        $client->shouldNotReceive('post');

        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $result = app(PelunasanDbmService::class)->createReceiptJournal($receipt, null);

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['skipped'] ?? false);
        $receipt->refresh();
        $this->assertSame(DbmReceipt::STATUS_SENT, $receipt->status);
        $this->assertSame(DbmReceipt::CREATED_VIA_JOURNAL, $receipt->created_via);
        $this->assertSame(77, $receipt->accurate_id);
    }

    public function test_revert_jurnal_menghapus_journal_voucher(): void
    {
        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXS25122041', 'payment_amount' => 1060000],
        ], [
            'sequence_no' => 'DBM-2601-0062',
            'status' => DbmReceipt::STATUS_SENT,
            'created_via' => DbmReceipt::CREATED_VIA_JOURNAL,
            'accurate_id' => 555,
        ]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('journal-voucher', 'DBM-2601-0062')
            ->andReturn(['ok' => true, 'row' => ['id' => 555, 'number' => 'DBM-2601-0062'], 'message' => null]);
        $client->shouldReceive('delete')->once()
            ->with('journal-voucher', 555)
            ->andReturn(['ok' => true, 'status' => 200, 'body' => [], 'message' => null]);
        $client->shouldNotReceive('delete')->with('sales-receipt', Mockery::any());

        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $results = app(PelunasanDbmService::class)->revert([$receipt->id], null);

        $this->assertSame('reverted', $results[0]['status']);
        $receipt->refresh();
        $this->assertSame(DbmReceipt::STATUS_REVERTED, $receipt->status);
    }

    public function test_delete_range_jurnal_menghapus_journal_voucher(): void
    {
        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXS25122041', 'payment_amount' => 1060000],
        ], [
            'sequence_no' => 'DBM-2601-0062',
            'status' => DbmReceipt::STATUS_SENT,
            'created_via' => DbmReceipt::CREATED_VIA_JOURNAL,
            'accurate_id' => 555,
        ]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('journal-voucher', 'DBM-2601-0062')
            ->andReturn(['ok' => true, 'row' => ['id' => 555, 'number' => 'DBM-2601-0062'], 'message' => null]);
        $client->shouldReceive('delete')->once()
            ->with('journal-voucher', 555)
            ->andReturn(['ok' => true, 'status' => 200, 'body' => [], 'message' => null]);

        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $result = app(PelunasanDbmService::class)->deleteRangeChunk(
            \Illuminate\Support\Carbon::parse('2026-01-01'),
            \Illuminate\Support\Carbon::parse('2026-01-03'),
            0,
            10,
            null,
            $receipt->upload_id,
        );

        $this->assertTrue($result['done']);
        $this->assertDatabaseMissing('dbm_receipts', ['id' => $receipt->id]);
    }

    public function test_preview_journal_mengembalikan_rencana_dan_butuh_login(): void
    {
        $user = $this->makeAdmin();
        $this->addInvoice('DMXS25122041', 'KTP-231', 1060002, 954956, 105046);

        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXS25122041', 'payment_amount' => 1060000],
        ], ['sequence_no' => 'DBM-2601-0062']);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $this->postJson(route('pelunasan-dbm.journal-preview'), ['id' => $receipt->id])
            ->assertStatus(401);

        $this->actingAs($user)
            ->postJson(route('pelunasan-dbm.journal-preview'), ['id' => $receipt->id])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('plan.number', 'DBM-2601-0062')
            ->assertJsonPath('plan.customer_name', 'HERIYANTO');
    }

    public function test_bulk_journal_membuat_yang_layak_dan_skip_yang_tidak(): void
    {
        $user = $this->makeAdmin();

        $eligible = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXS25122041', 'payment_amount' => 1060000],
        ], ['sequence_no' => 'DBM-2601-0062']);

        $nonDbm = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXS25122042', 'payment_amount' => 500000],
        ], ['sequence_no' => 'DKM-2601-0001', 'cheque_amount' => 500000]);

        $stillInAccurate = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXB26011256', 'payment_amount' => 3690000],
        ], ['sequence_no' => 'DBM-2601-0053', 'cheque_amount' => 3690000]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('findByNumber')->once()
            ->with('journal-voucher', 'DBM-2601-0062')
            ->andReturn(null);
        $client->shouldReceive('post')->once()
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['d' => ['id' => 900, 'number' => 'DBM-2601-0062']],
                'message' => null,
            ]);

        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $response = $this->actingAs($user)
            ->postJson(route('pelunasan-dbm.journal-bulk'), [
                'ids' => [$eligible->id, $nonDbm->id, $stillInAccurate->id],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('counts.sent', 1)
            ->assertJsonPath('counts.skipped', 2)
            ->assertJsonPath('counts.failed', 0)
            ->assertJsonPath('results.0.status', 'sent')
            ->assertJsonPath('results.1.status', 'skipped')
            ->assertJsonPath('results.2.status', 'skipped');

        $json = $response->json();
        $this->assertStringContainsString('bukan DBM', (string) $json['results'][1]['message']);
        $this->assertStringContainsString('gunakan Kirim ke Accurate biasa', (string) $json['results'][2]['message']);

        $eligible->refresh();
        $this->assertSame(DbmReceipt::STATUS_SENT, $eligible->status);
        $this->assertSame(DbmReceipt::CREATED_VIA_JOURNAL, $eligible->created_via);
        $this->assertSame(900, $eligible->accurate_id);

        $nonDbm->refresh();
        $this->assertSame(DbmReceipt::STATUS_FAILED, $nonDbm->status);

        $stillInAccurate->refresh();
        $this->assertSame(DbmReceipt::STATUS_FAILED, $stillInAccurate->status);
    }

    public function test_bulk_journal_skip_baris_sudah_terkirim_dan_nomor_sudah_ada(): void
    {
        $user = $this->makeAdmin();

        $alreadySent = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXS25122041', 'payment_amount' => 1060000],
        ], [
            'sequence_no' => 'DBM-2601-0070',
            'status' => DbmReceipt::STATUS_SENT,
            'created_via' => DbmReceipt::CREATED_VIA_JOURNAL,
            'accurate_id' => 500,
        ]);

        $existingJournal = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXS25122043', 'payment_amount' => 750000],
        ], ['sequence_no' => 'DBM-2601-0071', 'cheque_amount' => 750000]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('findByNumber')->once()
            ->with('journal-voucher', 'DBM-2601-0071')
            ->andReturn(['id' => 77, 'number' => 'DBM-2601-0071']);
        $client->shouldNotReceive('post');

        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $this->actingAs($user)
            ->postJson(route('pelunasan-dbm.journal-bulk'), [
                'ids' => [$alreadySent->id, $existingJournal->id],
            ])
            ->assertOk()
            ->assertJsonPath('counts.skipped', 1)
            ->assertJsonPath('counts.exists', 1)
            ->assertJsonPath('results.0.status', 'skipped')
            ->assertJsonPath('results.1.status', 'exists');

        $alreadySent->refresh();
        $this->assertSame(DbmReceipt::STATUS_SENT, $alreadySent->status);
        $this->assertSame(500, $alreadySent->accurate_id);

        $existingJournal->refresh();
        $this->assertSame(DbmReceipt::STATUS_SENT, $existingJournal->status);
        $this->assertSame(77, $existingJournal->accurate_id);
    }

    public function test_bulk_journal_butuh_login_dan_membatasi_id(): void
    {
        $user = $this->makeAdmin();

        $this->postJson(route('pelunasan-dbm.journal-bulk'), ['ids' => [1]])
            ->assertStatus(401);

        $this->actingAs($user)
            ->postJson(route('pelunasan-dbm.journal-bulk'), ['ids' => range(1, 51)])
            ->assertStatus(422);
    }

    public function test_receipt_campuran_2025_dan_2026_dipecah_jurnal_plus_sales_receipt(): void
    {
        $receipt = $this->makeReceipt([
            ['ar_invoice_id' => 'DMXB25121108', 'payment_amount' => 480000],
            ['ar_invoice_id' => 'DMXB25121341', 'payment_amount' => 960000],
            [
                'ar_invoice_id' => 'DMXB26010027',
                'invoice_date' => '2026-01-02',
                'payment_amount' => 240000,
                'invoice_total' => 266400,
                'invoice_dpp' => 240000,
                'invoice_ppn' => 26400,
            ],
        ], [
            'sequence_no' => 'DBM-2601-0039',
            'payment_date' => '2026-01-02',
            'cheque_date' => '2026-01-02',
            'cheque_amount' => 1680000,
            'bill_to_id' => 'SINTJOO F-007-T',
            'bill_to_id_ext' => 'KTP-231',
        ]);

        $preview = app(PelunasanDbmService::class)->journalPlan($receipt, false);
        $this->assertTrue($preview['ok']);
        $this->assertSame(1440000.0, (float) $preview['totals']['debit']);
        $this->assertSame(1440000.0, (float) $preview['totals']['credit']);
        $this->assertSame('DBM-2601-0039-A', $preview['split']['sequence_no'] ?? null);
        $this->assertSame(['DMXB26010027'], $preview['split']['invoices'] ?? []);
        $this->assertNotEmpty($preview['warnings']);

        $journalPayloads = [];
        $salesPayloads = [];

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('getMany')->once()
            ->andReturnUsing(function (array $requests) {
                $out = [];
                foreach ($requests as $req) {
                    $no = $req['query']['filter.number.val'] ?? '';
                    $out[] = [
                        'ok' => true,
                        'body' => ['d' => $no === 'DMXB26010027' ? [['id' => 1122, 'number' => $no]] : []],
                        'message' => null,
                    ];
                }

                return $out;
            });
        $client->shouldReceive('findByNumber')->once()
            ->with('journal-voucher', 'DBM-2601-0039')
            ->andReturn(null);
        $client->shouldReceive('post')->once()
            ->with('/accurate/api/journal-voucher/save.do', Mockery::on(function ($payload) use (&$journalPayloads) {
                $journalPayloads[] = $payload;

                return true;
            }))
            ->andReturn([
                'ok' => true, 'status' => 200,
                'body' => ['d' => ['id' => 800, 'number' => 'DBM-2601-0039']],
                'message' => null,
            ]);
        $client->shouldReceive('get')->once()
            ->with('/accurate/api/sales-receipt/list.do', Mockery::type('array'))
            ->andReturn(['ok' => true, 'body' => ['d' => []], 'message' => null]);
        $client->shouldReceive('post')->once()
            ->with('/accurate/api/sales-receipt/save.do', Mockery::on(function ($payload) use (&$salesPayloads) {
                $salesPayloads[] = $payload;

                return true;
            }))
            ->andReturn([
                'ok' => true, 'status' => 200,
                'body' => ['d' => ['id' => 900, 'number' => 'DBM-2601-0039-A']],
                'message' => null,
            ]);

        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $result = app(PelunasanDbmService::class)->createReceiptJournal($receipt, null);

        $this->assertTrue($result['ok'] ?? false);
        $this->assertSame('sent', $result['status'] ?? null);
        $this->assertStringContainsString('DBM-2601-0039-A', (string) ($result['message'] ?? ''));

        $receipt->refresh()->load('lines');
        $this->assertSame(DbmReceipt::STATUS_SENT, $receipt->status);
        $this->assertSame(DbmReceipt::CREATED_VIA_JOURNAL, $receipt->created_via);
        $this->assertSame(800, $receipt->accurate_id);
        $this->assertSame(1440000.0, (float) $receipt->cheque_amount);
        $this->assertSame(
            ['DMXB25121108', 'DMXB25121341'],
            $receipt->lines->pluck('ar_invoice_id')->sort()->values()->all()
        );

        $child = DbmReceipt::with('lines')->where('parent_receipt_id', $receipt->id)->first();
        $this->assertNotNull($child);
        $this->assertSame('DBM-2601-0039-A', $child->sequence_no);
        $this->assertSame(DbmReceipt::STATUS_SENT, $child->status);
        $this->assertSame(900, $child->accurate_id);
        $this->assertSame(240000.0, (float) $child->cheque_amount);
        $this->assertSame(['DMXB26010027'], $child->lines->pluck('ar_invoice_id')->all());

        $this->assertCount(1, $journalPayloads);
        $jp = $journalPayloads[0];
        $this->assertSame('DBM-2601-0039', $jp['number']);
        $this->assertSame('02/01/2026', $jp['transDate']);
        $this->assertCount(3, $jp['detailJournalVoucher']);
        $this->assertSame('110201', $jp['detailJournalVoucher'][0]['accountNo']);
        $this->assertSame(1440000.0, (float) $jp['detailJournalVoucher'][0]['amount']);
        $this->assertSame('110301', $jp['detailJournalVoucher'][1]['accountNo']);
        $this->assertSame(480000.0, (float) $jp['detailJournalVoucher'][1]['amount']);
        $this->assertSame('110301', $jp['detailJournalVoucher'][2]['accountNo']);
        $this->assertSame(960000.0, (float) $jp['detailJournalVoucher'][2]['amount']);

        $this->assertCount(1, $salesPayloads);
        $sp = $salesPayloads[0];
        $this->assertSame('DBM-2601-0039-A', $sp['number']);
        $this->assertSame(240000.0, (float) $sp['chequeAmount']);
        $this->assertSame('DMXB26010027', $sp['detailInvoice'][0]['invoiceNo']);
        $this->assertSame(266400.0, (float) $sp['detailInvoice'][0]['paymentAmount']);
        $this->assertSame('210410', $sp['detailInvoice'][0]['detailDiscount'][0]['accountNo']);
        $this->assertSame(26400.0, (float) $sp['detailInvoice'][0]['detailDiscount'][0]['amount']);
    }
}
