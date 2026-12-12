<?php

namespace Tests\Feature;

use App\Models\InternalPayment;
use App\Models\InternalPaymentExternal;
use App\Models\MappingJournalAccount;
use App\Models\User;
use App\Services\AccurateApiClient;
use App\Services\JournalVoucherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class JournalVoucherServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_payload_pembayaran_memakai_bank_dan_detail_account(): void
    {
        $payment = $this->payment([
            ['600602', -62000, 'Biaya Tol'],
            ['600603', 25000, 'Biaya Parkir'],
            ['600604', 20000, 'Biaya Bongkar'],
        ], -17000, '110101');

        $this->mapAccounts(['600602', '600603', '600604', '110101']);

        $payload = app(JournalVoucherService::class)->buildPayload($payment);

        $this->assertSame('02/01/2026', $payload['transDate']);
        $this->assertSame('JV-TEST-001', $payload['number']);
        $this->assertSame('110101', $payload['bankNo']);
        $this->assertSame('Toko Test', $payload['payee']);
        $this->assertArrayNotHasKey('detailJournalVoucher', $payload);
        $this->assertCount(3, $payload['detailAccount']);

        $entries = collect($payload['detailAccount'])->keyBy('accountNo');

        $this->assertSame(-62000.0, (float) $entries['600602']['amount']);
        $this->assertSame(25000.0, (float) $entries['600603']['amount']);
        $this->assertSame(20000.0, (float) $entries['600604']['amount']);
        $this->assertSame('Akun 600602', $entries['600602']['expenseName']);
        $this->assertArrayNotHasKey('110101', $entries->all());

        $this->assertEqualsWithDelta(
            (float) $payment->amount,
            array_sum(array_column($payload['detailAccount'], 'amount')),
            0.01
        );
    }

    public function test_payload_menolak_akun_yang_belum_dimapping(): void
    {
        $payment = $this->payment([
            ['600602', 10000, 'Biaya Tol'],
        ], 10000, '110101');

        $this->mapAccounts(['110101']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('600602');

        app(JournalVoucherService::class)->buildPayload($payment);
    }

    public function test_payload_menolak_bila_total_baris_tidak_sama_dengan_nilai_payment(): void
    {
        $payment = $this->payment([
            ['600602', 90000, 'Biaya Tol'],
        ], 100000, '110101');

        $this->mapAccounts(['600602', '110101']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tidak sama');

        app(JournalVoucherService::class)->buildPayload($payment);
    }

    public function test_create_memanggil_other_payment_save_dan_revert_menghapus(): void
    {
        $payment = $this->payment([
            ['600602', 100000, 'Biaya Tol'],
        ], 100000, '110101');
        $this->mapAccounts(['600602', '110101']);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('other-payment', 'JV-TEST-001')
            ->andReturn(['ok' => true, 'row' => null, 'message' => null]);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('journal-voucher', 'JV-TEST-001')
            ->andReturn(['ok' => true, 'row' => null, 'message' => null]);
        $client->shouldReceive('post')->once()
            ->with('/accurate/api/other-payment/save.do', Mockery::on(function ($payload) {
                return ($payload['bankNo'] ?? null) === '110101'
                    && ($payload['number'] ?? null) === 'JV-TEST-001'
                    && count($payload['detailAccount'] ?? []) === 1
                    && (float) $payload['detailAccount'][0]['amount'] === 100000.0;
            }))
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['d' => ['id' => 555]],
                'message' => null,
            ]);
        $client->shouldReceive('delete')->once()->with('other-payment', 555)->andReturn([
            'ok' => true,
            'status' => 200,
            'body' => [],
            'message' => null,
        ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $service = app(JournalVoucherService::class);

        $created = $service->create($payment, null);
        $this->assertTrue($created['ok']);
        $this->assertSame(InternalPaymentExternal::STATUS_CREATED, $created['status']);

        $record = InternalPaymentExternal::where('internal_payment_id', $payment->id)->firstOrFail();
        $this->assertSame(555, $record->accurate_id);
        $this->assertSame(InternalPaymentExternal::SOURCE_APP, $record->source);

        $reverted = $service->revert($payment, null);
        $this->assertTrue($reverted['ok']);

        $record->refresh();
        $this->assertSame(InternalPaymentExternal::STATUS_REVERTED, $record->status);
        $this->assertNull($record->accurate_id);
        $this->assertNotNull($record->reverted_at);
    }

    public function test_create_melewati_pembayaran_yang_sudah_ada(): void
    {
        $payment = $this->payment([
            ['600602', 100000, 'Biaya Tol'],
        ], 100000, '110101');
        $this->mapAccounts(['600602', '110101']);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('other-payment', 'JV-TEST-001')
            ->andReturn([
                'ok' => true,
                'row' => ['id' => 777, 'number' => 'JV-TEST-001'],
                'message' => null,
            ]);
        $client->shouldReceive('get')->once()
            ->with('/accurate/api/other-payment/detail.do', ['id' => 777])
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['d' => [[
                    'id' => 777,
                    'number' => 'JV-TEST-001',
                    'transDate' => '02/01/2026',
                    'bank' => ['no' => '110101'],
                    'detailAccount' => [
                        ['account' => ['no' => '600602'], 'amount' => 100000],
                    ],
                ]]],
                'message' => null,
            ]);
        $client->shouldReceive('post')->never();
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(JournalVoucherService::class)->create($payment, null);

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['skipped']);

        $record = InternalPaymentExternal::where('internal_payment_id', $payment->id)->firstOrFail();
        $this->assertSame(InternalPaymentExternal::STATUS_EXISTS, $record->status);
        $this->assertSame(InternalPaymentExternal::SOURCE_EXISTING, $record->source);
        $this->assertSame(InternalPaymentExternal::MATCH_SAME, $record->match_status);
        $this->assertSame(777, $record->accurate_id);
    }

    public function test_create_menolak_bila_nomor_masih_ada_sebagai_jurnal_voucher(): void
    {
        $payment = $this->payment([
            ['600602', 100000, 'Biaya Tol'],
        ], 100000, '110101');
        $this->mapAccounts(['600602', '110101']);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('other-payment', 'JV-TEST-001')
            ->andReturn(['ok' => true, 'row' => null, 'message' => null]);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('journal-voucher', 'JV-TEST-001')
            ->andReturn([
                'ok' => true,
                'row' => ['id' => 9000, 'number' => 'JV-TEST-001'],
                'message' => null,
            ]);
        $client->shouldReceive('post')->never();
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(JournalVoucherService::class)->create($payment, null);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Jurnal Voucher', $result['message']);

        $record = InternalPaymentExternal::where('internal_payment_id', $payment->id)->firstOrFail();
        $this->assertSame(InternalPaymentExternal::STATUS_FAILED, $record->status);
        $this->assertStringContainsString('id 9000', (string) $record->last_error);
    }

    public function test_create_tidak_menurunkan_status_beda_yang_sudah_ada(): void
    {
        $payment = $this->payment([
            ['600602', 100000, 'Biaya Tol'],
        ], 100000, '110101');
        $this->mapAccounts(['600602', '110101']);

        InternalPaymentExternal::create([
            'internal_payment_id' => $payment->id,
            'jv_number' => $payment->jv_number,
            'accurate_id' => 777,
            'status' => InternalPaymentExternal::STATUS_MISMATCH,
            'source' => InternalPaymentExternal::SOURCE_EXISTING,
            'match_status' => InternalPaymentExternal::MATCH_DIFFERENT,
        ]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('other-payment', 'JV-TEST-001')
            ->andReturn([
                'ok' => true,
                'row' => ['id' => 777, 'number' => 'JV-TEST-001'],
                'message' => null,
            ]);
        $client->shouldReceive('get')->once()
            ->with('/accurate/api/other-payment/detail.do', ['id' => 777])
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['d' => [[
                    'id' => 777,
                    'number' => 'JV-TEST-001',
                    'transDate' => '02/01/2026',
                    'bank' => ['no' => '110101'],
                    'detailAccount' => [
                        ['account' => ['no' => '600602'], 'amount' => 90000],
                    ],
                ]]],
                'message' => null,
            ]);
        $client->shouldReceive('post')->never();
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(JournalVoucherService::class)->create($payment, null);

        $this->assertTrue($result['ok']);
        $record = InternalPaymentExternal::where('internal_payment_id', $payment->id)->firstOrFail();
        $this->assertSame(InternalPaymentExternal::STATUS_MISMATCH, $record->status);
        $this->assertSame(InternalPaymentExternal::MATCH_DIFFERENT, $record->match_status);
        $this->assertNotNull($record->compare_note);
    }

    public function test_refresh_menandai_sama_dan_beda(): void
    {
        $payment = $this->payment([
            ['600602', 100000, 'Biaya Tol'],
        ], 100000, '110101');
        $this->mapAccounts(['600602', '110101']);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('get')->once()->andReturn([
            'ok' => true,
            'status' => 200,
            'body' => ['d' => [['id' => 888, 'number' => 'JV-TEST-001', 'transDate' => '02/01/2026']]],
            'message' => null,
        ]);
        $client->shouldReceive('getMany')->once()->andReturn([
            0 => [
                'ok' => true,
                'status' => 200,
                'body' => ['d' => [
                    'transDate' => '02/01/2026',
                    'bank' => ['no' => '110101'],
                    'detailAccount' => [
                        ['account' => ['no' => '600602'], 'amount' => 100000],
                    ],
                ]],
                'message' => null,
            ],
        ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(JournalVoucherService::class)->refreshMany([$payment], null);

        $this->assertSame(1, $result['same']);
        $this->assertSame(0, $result['different']);

        $record = InternalPaymentExternal::where('internal_payment_id', $payment->id)->firstOrFail();
        $this->assertSame(InternalPaymentExternal::STATUS_EXISTS, $record->status);
        $this->assertSame(InternalPaymentExternal::MATCH_SAME, $record->match_status);
    }

    public function test_refresh_menandai_beda_jika_nilai_berbeda(): void
    {
        $payment = $this->payment([
            ['600602', 100000, 'Biaya Tol'],
        ], 100000, '110101');
        $this->mapAccounts(['600602', '110101']);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('get')->once()->andReturn([
            'ok' => true,
            'status' => 200,
            'body' => ['d' => [['id' => 999, 'number' => 'JV-TEST-001', 'transDate' => '02/01/2026']]],
            'message' => null,
        ]);
        $client->shouldReceive('getMany')->once()->andReturn([
            0 => [
                'ok' => true,
                'status' => 200,
                'body' => ['d' => [
                    'transDate' => '02/01/2026',
                    'bank' => ['no' => '110101'],
                    'detailAccount' => [
                        ['account' => ['no' => '600602'], 'amount' => 90000],
                    ],
                ]],
                'message' => null,
            ],
        ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(JournalVoucherService::class)->refreshMany([$payment], null);

        $this->assertSame(0, $result['same']);
        $this->assertSame(1, $result['different']);

        $record = InternalPaymentExternal::where('internal_payment_id', $payment->id)->firstOrFail();
        $this->assertSame(InternalPaymentExternal::STATUS_MISMATCH, $record->status);
        $this->assertSame(InternalPaymentExternal::MATCH_DIFFERENT, $record->match_status);
        $this->assertNotNull($record->compare_note);
    }

    public function test_tombol_per_periode_memakai_semua_id_eligible_dari_server(): void
    {
        // 30 transaksi siap dibuat: melebihi satu halaman DataTables (25 baris),
        // jadi daftar ID tidak boleh diambil dari DOM.
        $siap = [];
        for ($i = 1; $i <= 30; $i++) {
            $p = $this->payment([
                ['600602', 100000, 'Biaya Tol'],
            ], 100000, '110101');
            $p->update([
                'jv_number' => 'JV-PERIODE-' . $i,
                'transaction_id' => 'T-PERIODE-' . $i,
            ]);
            $siap[] = $p->id;
        }

        foreach ([
            InternalPaymentExternal::STATUS_CREATED,
            InternalPaymentExternal::STATUS_EXISTS,
            InternalPaymentExternal::STATUS_MISMATCH,
        ] as $i => $status) {
            $p = $this->payment([
                ['600602', 50000, 'Biaya Tol'],
            ], 50000, '110101');
            $p->update([
                'jv_number' => 'JV-SKIP-' . $i,
                'transaction_id' => 'T-SKIP-' . $i,
            ]);
            InternalPaymentExternal::create([
                'internal_payment_id' => $p->id,
                'jv_number' => 'JV-SKIP-' . $i,
                'accurate_id' => 900 + $i,
                'status' => $status,
                'source' => InternalPaymentExternal::SOURCE_EXISTING,
                'match_status' => InternalPaymentExternal::MATCH_SAME,
            ]);
        }

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));

        $response = $this->actingAs($user)->get(route('internal-payments.index'));

        $response->assertOk()->assertSee('Create Payment Per Periode');

        $html = $response->getContent();

        $this->assertSame(1, preg_match('/const periodEligibleIds = (\[[^\]]*\]);/', $html, $m));
        $ids = array_map('intval', json_decode($m[1], true));
        sort($ids);
        sort($siap);
        $this->assertSame($siap, $ids, 'ID eligible harus mencakup semua baris filter, bukan hanya halaman aktif.');

        $this->assertSame(1, preg_match('/const filteredPaymentIds = (\[[^\]]*\]);/', $html, $f));
        $this->assertCount(33, json_decode($f[1], true));
    }

    public function test_halaman_payment_dan_mapping_bisa_dibuka(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($user)->get(route('internal-payments.index'))->assertOk()->assertSee('Create Payment Terpilih');
        $this->actingAs($user)->get(route('internal-payments.index'))->assertOk()->assertSee('Create Payment Per Periode');
        $this->actingAs($user)->get(route('internal-payments.index', ['tab' => 'external']))->assertOk()->assertSee('Refresh Semua Filter');

        $mappingService = Mockery::mock(\App\Services\JournalAccountMappingService::class);
        $mappingService->shouldReceive('externalAccounts')->once()->andReturn([
            '600602' => ['no' => '600602', 'name' => 'Biaya Tol', 'account_type' => 'EXPENSE'],
        ]);
        $this->app->instance(\App\Services\JournalAccountMappingService::class, $mappingService);

        $this->actingAs($user)
            ->get(route('mapping-journal-accounts.index'))
            ->assertOk()
            ->assertSee('Mapping Jurnal Voucher');
    }

    /**
     * @param  array<int,array{0:string,1:float,2:string}>  $lines
     */
    private function payment(array $lines, float $total, string $bank): InternalPayment
    {
        $payment = InternalPayment::create([
            'upload_id' => null,
            'transaction_id' => 'T-' . uniqid(),
            'jv_number' => 'JV-TEST-001',
            'trans_date' => '2026-01-02',
            'branch' => 'JKT',
            'cash_bank_account' => $bank,
            'payee' => 'Toko Test',
            'description' => 'Test JV',
            'amount' => $total,
            'cheque_no' => null,
            'void_cheque' => false,
            'source' => 'GL',
            'trans_type' => 'other payment',
            'rate' => 1,
        ]);

        foreach ($lines as $line) {
            $payment->lines()->create([
                'key_id' => 1,
                'gl_account' => $line[0],
                'amount' => $line[1],
                'prime_amount' => $line[1],
                'description' => $line[2],
                'rate' => 1,
                'currency' => 'IDR',
                'tax_date' => null,
                'posted' => false,
            ]);
        }

        return $payment->fresh('lines');
    }

    /**
     * @param  array<int,string>  $codes
     */
    private function mapAccounts(array $codes): void
    {
        foreach ($codes as $code) {
            MappingJournalAccount::create([
                'kode_internal' => $code,
                'nama_internal' => null,
                'kode_external' => $code,
                'nama_external' => 'Akun ' . $code,
                'match_type' => MappingJournalAccount::MATCH_CODE,
                'is_active' => true,
            ]);
        }
    }
}
