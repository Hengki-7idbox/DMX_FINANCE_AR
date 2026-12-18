<?php

namespace Tests\Feature;

use App\Models\JournalVoucher;
use App\Models\JournalVoucherImport;
use App\Models\JournalVoucherLine;
use App\Models\MappingJournalAccount;
use App\Models\User;
use App\Services\AccurateApiClient;
use App\Services\JournalAccountMappingService;
use App\Services\JournalVoucherExternalService;
use App\Services\JournalVoucherXmlParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class JournalVoucherExternalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function xml(): string
    {
        return <<<'XML'
<?xml version="1.0"?>
<NMEXML EximID="2662" BranchCode="1127812608">
  <TRANSACTIONS OnError="CONTINUE">
    <JV operation="Add" REQUESTID="1">
      <TRANSACTIONID>523268</TRANSACTIONID>
      <ACCOUNTLINE operation="Add">
        <KeyID>0</KeyID><GLACCOUNT>600602</GLACCOUNT><GLAMOUNT>100000</GLAMOUNT>
        <DESCRIPTION>Biaya Tol</DESCRIPTION><RATE>1</RATE><PRIMEAMOUNT>100000</PRIMEAMOUNT>
        <CURRENCYNAME></CURRENCYNAME>
      </ACCOUNTLINE>
      <ACCOUNTLINE operation="Add">
        <KeyID>1</KeyID><GLACCOUNT>110101</GLACCOUNT><GLAMOUNT>-100000</GLAMOUNT>
        <DESCRIPTION/><RATE>1</RATE><PRIMEAMOUNT>-100000</PRIMEAMOUNT>
        <CURRENCYNAME>IDR</CURRENCYNAME>
      </ACCOUNTLINE>
      <JVNUMBER>DKK-TEST-001</JVNUMBER>
      <TRANSDATE>2026-01-02</TRANSDATE>
      <SOURCE>GL</SOURCE>
      <TRANSTYPE>journal voucher</TRANSTYPE>
      <TRANSDESCRIPTION>Biaya tol kendaraan</TRANSDESCRIPTION>
      <JVAMOUNT>100000</JVAMOUNT>
    </JV>
    <JV operation="Add" REQUESTID="1">
      <TRANSACTIONID>523269</TRANSACTIONID>
      <ACCOUNTLINE operation="Add">
        <KeyID>0</KeyID><GLACCOUNT>2104P4</GLACCOUNT><GLAMOUNT>1200000</GLAMOUNT>
        <DESCRIPTION>PPh final</DESCRIPTION><RATE>1</RATE><PRIMEAMOUNT>1200000</PRIMEAMOUNT>
        <CURRENCYNAME></CURRENCYNAME>
      </ACCOUNTLINE>
      <ACCOUNTLINE operation="Add">
        <KeyID>1</KeyID><GLACCOUNT>110202</GLACCOUNT><GLAMOUNT>-1200000</GLAMOUNT>
        <DESCRIPTION/><RATE>1</RATE><PRIMEAMOUNT>-1200000</PRIMEAMOUNT>
        <CURRENCYNAME>IDR</CURRENCYNAME>
      </ACCOUNTLINE>
      <JVNUMBER>SBY-DBK-TEST-002</JVNUMBER>
      <TRANSDATE>2026-01-03</TRANSDATE>
      <SOURCE>GL</SOURCE>
      <TRANSTYPE>journal voucher</TRANSTYPE>
      <TRANSDESCRIPTION>PPh final masa November</TRANSDESCRIPTION>
      <JVAMOUNT>1200000</JVAMOUNT>
    </JV>
  </TRANSACTIONS>
</NMEXML>
XML;
    }

    private function makeVoucher(array $lines, array $overrides = []): JournalVoucher
    {
        $import = JournalVoucherImport::create([
            'file_name' => 'test.xml',
            'voucher_count' => 1,
            'line_count' => count($lines),
            'total_amount' => 100000,
        ]);

        $voucher = JournalVoucher::create(array_merge([
            'upload_id' => $import->id,
            'number' => 'DKK-TEST-001',
            'trans_date' => '2026-01-02',
            'description' => 'Biaya tol kendaraan',
            'source' => 'GL',
            'trans_type' => 'journal voucher',
            'amount' => 100000,
            'status' => JournalVoucher::STATUS_READY,
        ], $overrides));

        foreach ($lines as $line) {
            $voucher->lines()->create($line);
        }

        return $voucher->fresh('lines');
    }

    private function fakeExternalAccounts(array $codes, array $currencies = []): void
    {
        $accounts = [];
        foreach ($codes as $code) {
            $accounts[$code] = [
                'no' => $code,
                'name' => 'Akun ' . $code,
                'account_type' => 'EXPENSE',
                'currency' => $currencies[$code] ?? 'IDR',
            ];
        }

        $mock = Mockery::mock(JournalAccountMappingService::class);
        $mock->shouldReceive('externalAccounts')->andReturn($accounts);
        $this->app->instance(JournalAccountMappingService::class, $mock);
    }

    public function test_parser_membaca_header_dan_baris_jv(): void
    {
        $parsed = (new JournalVoucherXmlParser())->parse($this->xml());

        $this->assertSame(2, $parsed['voucher_count']);
        $this->assertSame(4, $parsed['line_count']);
        $this->assertSame('2662', $parsed['exim_id']);

        $first = $parsed['vouchers'][0];
        $this->assertSame('DKK-TEST-001', $first['number']);
        $this->assertSame('2026-01-02', $first['trans_date']);
        $this->assertCount(2, $first['lines']);
        $this->assertSame(100000.0, $first['lines'][0]['debit']);
        $this->assertSame(100000.0, $first['lines'][1]['credit']);
    }

    public function test_store_memakai_mapping_akun_dan_menyimpan_baris(): void
    {
        MappingJournalAccount::updateOrCreate(
            ['kode_internal' => '2104P4'],
            [
                'kode_external' => '210404',
                'nama_internal' => 'PPh Final Pasal 4 YMH Dibayar',
                'nama_external' => 'PPh Final Pasal 4 YMH Dibayar',
                'match_type' => MappingJournalAccount::MATCH_MANUAL,
                'is_active' => true,
            ]
        );
        $this->fakeExternalAccounts(['600602', '110101', '110202']);

        $result = app(JournalVoucherExternalService::class)->store($this->xml(), 'test.xml', null);

        $this->assertSame(2, $result['created']);
        $this->assertSame(4, $result['line_count']);

        $voucher = JournalVoucher::with('lines')->where('number', 'SBY-DBK-TEST-002')->firstOrFail();
        $this->assertSame(JournalVoucher::STATUS_READY, $voucher->status);
        $this->assertSame('210404', $voucher->lines->firstWhere('account_internal', '2104P4')->account_external);
        $this->assertSame('110202', $voucher->lines->firstWhere('account_internal', '110202')->account_external);
    }

    public function test_store_menahan_akun_yang_belum_dimapping(): void
    {
        $xml = str_replace('110202', '999999', $this->xml());
        $this->fakeExternalAccounts(['600602', '110101']);

        $result = app(JournalVoucherExternalService::class)->store($xml, 'test.xml', null);

        $voucher = JournalVoucher::where('number', 'SBY-DBK-TEST-002')->firstOrFail();
        $this->assertSame(JournalVoucher::STATUS_SKIPPED, $voucher->status);
        $this->assertStringContainsString('999999', (string) $voucher->message);
        $this->assertNotEmpty($result['warnings']);
    }

    public function test_payload_memakai_akun_mapping_dan_customer_vendor(): void
    {
        $voucher = $this->makeVoucher([
            [
                'key_id' => 0,
                'account_internal' => '110388',
                'account_external' => '110388',
                'amount' => -6000,
                'debit' => 0,
                'credit' => 6000,
                'vendor_no' => 'V.LOGISTIK-045',
                'description' => 'Terima reimbursed',
            ],
            [
                'key_id' => 1,
                'account_internal' => '110201',
                'account_external' => '110201',
                'amount' => 6000,
                'debit' => 6000,
                'credit' => 0,
            ],
        ]);

        $payload = app(JournalVoucherExternalService::class)->payload($voucher);

        $this->assertSame('DKK-TEST-001', $payload['number']);
        $this->assertSame('02/01/2026', $payload['transDate']);
        $this->assertCount(2, $payload['detailJournalVoucher']);

        $this->assertSame('CREDIT', $payload['detailJournalVoucher'][0]['amountType']);
        $this->assertSame(6000.0, (float) $payload['detailJournalVoucher'][0]['amount']);
        $this->assertSame('V.LOGISTIK-045', $payload['detailJournalVoucher'][0]['vendorNo']);
        $this->assertSame('VENDOR', $payload['detailJournalVoucher'][0]['subsidiaryType']);
        $this->assertSame('DEBIT', $payload['detailJournalVoucher'][1]['amountType']);
    }

    public function test_payload_menyertakan_kurs_dan_keterangan_kurs(): void
    {
        $voucher = $this->makeVoucher([
            [
                'key_id' => 0,
                'account_internal' => '110103',
                'account_external' => '110103',
                'amount' => 1800000000,
                'debit' => 1800000000,
                'credit' => 0,
                'rate' => 18000,
                'prime_amount' => 100000,
                'currency' => 'USD',
            ],
            [
                'key_id' => 1,
                'account_internal' => '110201',
                'account_external' => '110201',
                'amount' => -1800000000,
                'debit' => 0,
                'credit' => 1800000000,
                'rate' => 1,
                'prime_amount' => -1800000000,
                'currency' => 'IDR',
            ],
        ], [
            'trans_date' => '2026-12-18',
            'description' => 'Pembelian valuta asing USD',
        ]);

        $payload = app(JournalVoucherExternalService::class)->payload($voucher);

        $this->assertSame(18000.0, (float) $payload['detailJournalVoucher'][0]['rate']);
        $this->assertEqualsWithDelta(100000.0, (float) $payload['detailJournalVoucher'][0]['primeAmount'], 0.01);
        $this->assertArrayNotHasKey('rate', $payload['detailJournalVoucher'][1]);
        $this->assertSame(
            'Pembelian valuta asing USD | USD : 18.000 - 20261218',
            $payload['description']
        );
    }

    public function test_validate_menolak_mata_uang_akun_external_tidak_cocok(): void
    {
        $voucher = $this->makeVoucher([
            [
                'key_id' => 0,
                'account_internal' => '110103',
                'account_external' => '110103',
                'amount' => 1800000000,
                'debit' => 1800000000,
                'credit' => 0,
                'rate' => 18000,
                'prime_amount' => 100000,
                'currency' => 'USD',
            ],
            [
                'key_id' => 1,
                'account_internal' => '110201',
                'account_external' => '110201',
                'amount' => -1800000000,
                'debit' => 0,
                'credit' => 1800000000,
                'rate' => 1,
                'prime_amount' => -1800000000,
                'currency' => 'IDR',
            ],
        ]);

        $this->fakeExternalAccounts(['110103', '110201'], ['110103' => 'CNY', '110201' => 'IDR']);

        $result = app(JournalVoucherExternalService::class)->validate($voucher);

        $this->assertFalse($result['ok']);
        $this->assertTrue(collect($result['issues'])->contains(
            fn ($issue) => str_contains($issue, 'Mata uang akun external 110103 (CNY) tidak cocok')
        ));
    }

    public function test_validate_menerima_alias_mata_uang_rmb_ke_cny(): void
    {
        $voucher = $this->makeVoucher([
            [
                'key_id' => 0,
                'account_internal' => '110103',
                'account_external' => '110103',
                'amount' => 255300000,
                'debit' => 255300000,
                'credit' => 0,
                'rate' => 2553,
                'prime_amount' => 100000,
                'currency' => 'RMB',
            ],
            [
                'key_id' => 1,
                'account_internal' => '110201',
                'account_external' => '110201',
                'amount' => -255300000,
                'debit' => 0,
                'credit' => 255300000,
                'rate' => 1,
                'prime_amount' => -255300000,
                'currency' => 'IDR',
            ],
        ]);

        $this->fakeExternalAccounts(['110103', '110201'], ['110103' => 'CNY', '110201' => 'IDR']);

        $result = app(JournalVoucherExternalService::class)->validate($voucher);

        $this->assertTrue($result['ok'], implode(' ', $result['issues']));
    }

    public function test_store_memetakan_akun_110103_usd_branch_538183507_ke_110104(): void
    {
        $xml = <<<'XML'
<?xml version="1.0"?>
<NMEXML EximID="1167" BranchCode="538183507">
  <TRANSACTIONS OnError="CONTINUE">
    <JV operation="Add" REQUESTID="1">
      <TRANSACTIONID>1342816</TRANSACTIONID>
      <ACCOUNTLINE operation="Add">
        <KeyID>0</KeyID><GLACCOUNT>110103</GLACCOUNT><GLAMOUNT>1800000000</GLAMOUNT>
        <DESCRIPTION/><RATE>18000</RATE><PRIMEAMOUNT>100000</PRIMEAMOUNT>
        <CURRENCYNAME>USD</CURRENCYNAME>
      </ACCOUNTLINE>
      <ACCOUNTLINE operation="Add">
        <KeyID>1</KeyID><GLACCOUNT>110201</GLACCOUNT><GLAMOUNT>-1800000000</GLAMOUNT>
        <DESCRIPTION/><RATE>1</RATE><PRIMEAMOUNT>-1800000000</PRIMEAMOUNT>
        <CURRENCYNAME>IDR</CURRENCYNAME>
      </ACCOUNTLINE>
      <JVNUMBER>DBK-TEST-BRANCH</JVNUMBER>
      <TRANSDATE>2026-12-10</TRANSDATE>
      <SOURCE>GL</SOURCE>
      <TRANSTYPE>journal voucher</TRANSTYPE>
      <TRANSDESCRIPTION>Pembelian valuta asing USD</TRANSDESCRIPTION>
      <JVAMOUNT>1800000000</JVAMOUNT>
    </JV>
  </TRANSACTIONS>
</NMEXML>
XML;

        $this->fakeExternalAccounts(
            ['110103', '110104', '110201'],
            ['110103' => 'CNY', '110104' => 'USD', '110201' => 'IDR']
        );

        app(JournalVoucherExternalService::class)->store($xml, 'test.xml', null);

        $voucher = JournalVoucher::with('lines')->where('number', 'DBK-TEST-BRANCH')->firstOrFail();
        $this->assertSame(JournalVoucher::STATUS_READY, $voucher->status);
        $this->assertSame('110104', $voucher->lines->firstWhere('account_internal', '110103')->account_external);
        $this->assertSame('110201', $voucher->lines->firstWhere('account_internal', '110201')->account_external);
    }

    public function test_validate_menolak_akun_belum_mapping_dan_tidak_seimbang(): void
    {
        $voucher = $this->makeVoucher([
            [
                'key_id' => 0,
                'account_internal' => '600602',
                'account_external' => null,
                'amount' => 100000,
                'debit' => 100000,
                'credit' => 0,
            ],
        ]);

        $result = app(JournalVoucherExternalService::class)->validate($voucher);

        $this->assertFalse($result['ok']);
        $this->assertTrue(collect($result['issues'])->contains(fn ($issue) => str_contains($issue, 'belum dimapping')));
        $this->assertTrue(collect($result['issues'])->contains(fn ($issue) => str_contains($issue, 'tidak seimbang')));
    }

    public function test_push_melewati_nomor_yang_sudah_ada_di_accurate(): void
    {
        $voucher = $this->makeVoucher([
            ['account_internal' => '600602', 'account_external' => '600602', 'amount' => 100000, 'debit' => 100000, 'credit' => 0],
            ['account_internal' => '110101', 'account_external' => '110101', 'amount' => -100000, 'debit' => 0, 'credit' => 100000],
        ]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('journal-voucher', 'DKK-TEST-001')
            ->andReturn(['ok' => true, 'row' => ['id' => 77, 'number' => 'DKK-TEST-001'], 'message' => null]);
        $client->shouldNotReceive('post');
        $this->app->instance(AccurateApiClient::class, $client);

        $results = app(JournalVoucherExternalService::class)->push([$voucher->id], false, null);

        $this->assertSame('exists', $results[0]['status']);
        $voucher->refresh();
        $this->assertSame(JournalVoucher::STATUS_EXISTS, $voucher->status);
        $this->assertSame(77, $voucher->accurate_id);
    }

    public function test_push_membuat_jurnal_voucher_baru(): void
    {
        $voucher = $this->makeVoucher([
            ['account_internal' => '600602', 'account_external' => '600602', 'amount' => 100000, 'debit' => 100000, 'credit' => 0],
            ['account_internal' => '110101', 'account_external' => '110101', 'amount' => -100000, 'debit' => 0, 'credit' => 100000],
        ]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('lookupByNumber')->once()
            ->with('journal-voucher', 'DKK-TEST-001')
            ->andReturn(['ok' => true, 'row' => null, 'message' => null]);
        $client->shouldReceive('post')->once()
            ->with('/accurate/api/journal-voucher/save.do', Mockery::on(function ($payload) {
                return ($payload['number'] ?? null) === 'DKK-TEST-001'
                    && ($payload['transDate'] ?? null) === '02/01/2026'
                    && count($payload['detailJournalVoucher'] ?? []) === 2;
            }))
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['d' => ['id' => 555, 'number' => 'DKK-TEST-001']],
                'message' => null,
            ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $results = app(JournalVoucherExternalService::class)->push([$voucher->id], false, null);

        $this->assertSame('sent', $results[0]['status']);
        $voucher->refresh();
        $this->assertSame(JournalVoucher::STATUS_SENT, $voucher->status);
        $this->assertSame(555, $voucher->accurate_id);
    }

    public function test_detail_jv_mengembalikan_baris_akun(): void
    {
        $voucher = $this->makeVoucher([
            ['account_internal' => '600602', 'account_external' => '600602', 'amount' => 100000, 'debit' => 100000, 'credit' => 0, 'description' => 'Biaya Tol'],
            ['account_internal' => '110101', 'account_external' => '110101', 'amount' => -100000, 'debit' => 0, 'credit' => 100000],
        ]);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($user)
            ->getJson(route('internal-journal-vouchers.detail', $voucher))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('voucher.number', 'DKK-TEST-001')
            ->assertJsonCount(2, 'voucher.lines');
    }

    public function test_halaman_journal_voucher_bisa_dibuka(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($user)->get(route('internal-journal-vouchers.index'))
            ->assertOk()
            ->assertSee('External Lama')
            ->assertSee('Journal Voucher');
    }
}
