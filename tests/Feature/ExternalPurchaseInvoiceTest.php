<?php

namespace Tests\Feature;

use App\Models\ExternalPurchaseInvoice;
use App\Models\MappingJournalAccount;
use App\Models\MappingProduct;
use App\Models\MappingSupplier;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccurateApiClient;
use App\Services\ExternalPurchaseInvoiceService;
use App\Services\ExternalPurchaseInvoiceXmlParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExternalPurchaseInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_parser_mengambil_add_menghitung_del_dan_membaca_apinvdet(): void
    {
        $parsed = app(ExternalPurchaseInvoiceXmlParser::class)->parseString($this->xml());

        $this->assertSame(1, $parsed['ignored_del_count']);
        $this->assertCount(2, $parsed['documents']);

        $first = $parsed['documents'][0];
        $this->assertSame('DN01-260100232C', $first['invoice_number']);
        $this->assertSame('V.CHINA-001', $first['vendor_no']);
        $this->assertSame('2026-01-15', $first['trans_date']);
        $this->assertSame('2026-01-10', $first['ship_date']);
        $this->assertSame('2026-01-15', $first['tax_date']);
        $this->assertSame('IDR', $first['currency_code']);
        $this->assertTrue($first['taxable']);
        $this->assertSame('INV-FP-001', $first['inv_tax_no1']);
        $this->assertCount(1, $first['lines']);
        $this->assertSame('LP001.0.2', $first['lines'][0]['item_no']);
        $this->assertSame(2.0, $first['lines'][0]['quantity']);
        $this->assertSame('Crt', $first['lines'][0]['item_unit']);
        $this->assertSame(100.0, $first['lines'][0]['bruto_unit_price']);
        $this->assertSame('L', $first['lines'][0]['tax_code']);
        $this->assertSame('RI-0001', $first['lines'][0]['receive_item_number']);
        $this->assertCount(2, $first['expenses']);
        $this->assertSame('580007', $first['expenses'][0]['gl_account']);
        $this->assertSame(50.0, $first['expenses'][0]['gl_amount']);
        $this->assertSame('110610', $first['expenses'][1]['gl_account']);

        $second = $parsed['documents'][1];
        $this->assertCount(0, $second['lines']);
        $this->assertCount(1, $second['expenses']);
        $this->assertSame('GMP-B-XII-022A', $second['invoice_number']);
    }

    public function test_build_payload_memakai_detail_expense_ppn_dan_tanpa_tax_number(): void
    {
        Setting::put('accurate_warehouse_name', 'Utama');

        MappingSupplier::create([
            'kode_internal' => 'V.CHINA-001',
            'kode_external' => 'V.IMPORT-001',
            'nama_internal' => 'CHINA',
            'nama_external' => 'IMPORT',
        ]);
        MappingProduct::create([
            'kode_item_internal' => 'LP001.0.2',
            'kode_item_external' => 'W030.1',
            'nama_item_internal' => 'LP',
            'nama_item_external' => 'W',
        ]);

        $invoice = $this->makeInvoice([
            'vendor_no' => 'V.CHINA-001',
            'invoice_number' => 'INV-PAYLOAD',
            'taxable' => true,
            'tax1_code' => 'L',
            'inv_tax_no1' => 'INV-FP-001',
        ]);

        $invoice->lines()->create([
            'line_no' => 1,
            'item_no' => 'LP001.0.2',
            'mapped_item_no' => 'LP001.0.2',
            'description' => 'Produk Uji',
            'quantity' => 2,
            'item_unit' => 'Crt',
            'unit_ratio' => 1,
            'bruto_unit_price' => 100,
            'unit_price' => 100,
            'tax_code' => 'L',
            'receive_item_number' => 'RI-0001',
            'raw_data' => json_encode(['ITEMDISCPC' => '']),
        ]);
        $invoice->expenses()->create([
            'line_no' => 1,
            'gl_account' => '580007',
            'mapped_account' => '580007',
            'gl_amount' => 50,
            'description' => 'Biaya Uji',
        ]);

        $payload = app(ExternalPurchaseInvoiceService::class)->buildPayload($invoice->fresh(['lines', 'expenses']));

        $this->assertSame('INV-PAYLOAD', $payload['number']);
        $this->assertSame('INV-PAYLOAD', $payload['billNumber']);
        $this->assertSame('V.IMPORT-001', $payload['vendorNo']);
        $this->assertFalse($payload['taxable']);
        $this->assertFalse($payload['inclusiveTax']);
        $this->assertArrayNotHasKey('taxNumber', $payload);

        $this->assertCount(1, $payload['detailItem']);
        $this->assertSame('W030.1', $payload['detailItem'][0]['itemNo']);
        $this->assertSame('Utama', $payload['detailItem'][0]['warehouseName']);
        $this->assertSame('RI-0001', $payload['detailItem'][0]['receiveItemNumber']);
        $this->assertFalse($payload['detailItem'][0]['useTax1']);
        $this->assertFalse($payload['detailItem'][0]['useTax2']);
        $this->assertFalse($payload['detailItem'][0]['useTax3']);

        // APINVDET 580007 dikirim apa adanya + PPN 11% (2 x 100 x 11% = 22) ke 110610.
        $this->assertCount(2, $payload['detailExpense']);
        $this->assertSame('580007', $payload['detailExpense'][0]['accountNo']);
        $this->assertSame(50.0, $payload['detailExpense'][0]['expenseAmount']);
        $this->assertSame('110610', $payload['detailExpense'][1]['accountNo']);
        $this->assertSame(22.0, $payload['detailExpense'][1]['expenseAmount']);
    }

    public function test_import_memakai_mapping_dan_deteksi_dokumen_sudah_ada(): void
    {
        MappingSupplier::create([
            'kode_internal' => 'V.CHINA-001',
            'kode_external' => 'V.IMPORT-001',
            'nama_internal' => 'CHINA',
            'nama_external' => 'IMPORT',
        ]);
        MappingProduct::create([
            'kode_item_internal' => 'LP001.0.2',
            'kode_item_external' => 'W030.1',
            'nama_item_internal' => 'LP',
            'nama_item_external' => 'W',
        ]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('get')->andReturnUsing(function (string $path, array $query) {
            if ($path === '/accurate/api/item/list.do') {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['d' => [[
                        'id' => 1,
                        'no' => 'W030.1',
                        'name' => 'Tahu',
                        'unit1' => ['name' => 'Crt'],
                        'unit2' => null,
                        'ratio2' => 0,
                    ]]],
                    'message' => null,
                ];
            }

            if ($path === '/accurate/api/purchase-invoice/list.do') {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['d' => [[
                        'id' => 777,
                        'number' => 'PI.2026.01.99999',
                        'billNumber' => 'DN01-260100232C',
                        'transDate' => '15/01/2026',
                        'vendor' => ['vendorNo' => 'V.IMPORT-001'],
                    ]], 'sp' => ['pageCount' => 1]],
                    'message' => null,
                ];
            }

            if ($path === '/accurate/api/receive-item/list.do') {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['d' => [[
                        'id' => 888,
                        'number' => 'RI.2026.01.00001',
                        'receiveNumber' => 'RI-0001',
                        'vendor' => ['vendorNo' => 'V.IMPORT-001'],
                    ]], 'sp' => ['pageCount' => 1]],
                    'message' => null,
                ];
            }

            if ($path === '/accurate/api/vendor/list.do') {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['d' => [[
                        'id' => 10,
                        'vendorNo' => 'V.IMPORT-001',
                        'name' => 'Vendor Import',
                    ]], 'sp' => ['pageCount' => 1]],
                    'message' => null,
                ];
            }

            return ['ok' => true, 'status' => 200, 'body' => ['d' => [], 'sp' => ['pageCount' => 1]], 'message' => null];
        });
        $this->app->instance(AccurateApiClient::class, $client);

        $path = tempnam(sys_get_temp_dir(), 'pi_');
        file_put_contents($path, $this->xml());

        try {
            $result = app(ExternalPurchaseInvoiceService::class)->import($path, 'Purchase Invoice 202601.xml', 1);
        } finally {
            @unlink($path);
        }

        $this->assertSame(2, $result['total_add']);
        $this->assertSame(1, $result['ignored_del']);
        $this->assertSame(1, $result['exists']);
        $this->assertSame(1, $result['new']);
        $this->assertSame(0, $result['warning_lines']);

        $existing = ExternalPurchaseInvoice::where('invoice_number', 'DN01-260100232C')->with(['lines', 'expenses'])->firstOrFail();
        $this->assertSame(ExternalPurchaseInvoice::STATUS_EXISTS, $existing->status);
        $this->assertSame(777, $existing->accurate_id);
        $this->assertSame('V.IMPORT-001', $existing->vendor_no_mapped);
        $this->assertSame('W030.1', $existing->lines->first()->mapped_item_no);
        $this->assertSame('INV-FP-001', $existing->inv_tax_no1);
        $this->assertCount(2, $existing->expenses);

        $new = ExternalPurchaseInvoice::where('invoice_number', 'GMP-B-XII-022A')->with(['lines', 'expenses'])->firstOrFail();
        $this->assertSame(ExternalPurchaseInvoice::STATUS_NEW, $new->status);
        $this->assertCount(0, $new->lines);
        $this->assertCount(1, $new->expenses);
    }

    public function test_submit_riid_strict_menandai_perlu_perbaikan_dan_tidak_mengirim(): void
    {
        $invoice = $this->makeSimpleInvoice('INV-RI-MISSING', [], [
            'receive_item_number' => 'RI-BELUM-ADA',
        ]);

        $client = $this->baseSubmitClient($invoice->vendor_no);
        $client->shouldReceive('bulkSaveMany')->never();
        $client->shouldReceive('post')->never();
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(ExternalPurchaseInvoiceService::class)->submitDrafts([$invoice->id], true);

        $this->assertTrue($result['ok']);
        $this->assertSame([], $result['results']);
        $this->assertCount(1, $result['skipped']);
        $this->assertStringContainsString("Receive Item 'RI-BELUM-ADA' belum ada", $result['skipped'][0]['message']);

        $invoice->refresh();
        $this->assertSame(ExternalPurchaseInvoice::STATUS_INVALID, $invoice->status);
        $this->assertFalse($invoice->canSubmit());
    }

    public function test_submit_membuat_akun_gl_otomatis_dan_kirim_bulk_per_empat(): void
    {
        $invoices = [];
        for ($i = 1; $i <= 5; $i++) {
            $invoice = $this->makeSimpleInvoice('INV-' . $i, [
                'invoice_number' => 'INV-' . $i,
            ]);
            $invoice->expenses()->create([
                'line_no' => 1,
                'gl_account' => '580007',
                'mapped_account' => '580007',
                'gl_amount' => 50,
                'description' => 'Biaya Lama',
            ]);
            $invoices[] = $invoice;
        }

        $client = $this->baseSubmitClient($invoices[0]->vendor_no);

        $createdPayloads = [];
        $client->shouldReceive('post')
            ->once()
            ->with('/accurate/api/glaccount/save.do', Mockery::on(function ($payload) use (&$createdPayloads) {
                $createdPayloads[] = $payload;

                return ($payload['no'] ?? null) === '580007';
            }))
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['s' => true, 'd' => ['id' => 9001, 'no' => '580007']],
                'message' => null,
            ]);

        $client->shouldReceive('bulkSaveMany')
            ->once()
            ->with('purchase-invoice', Mockery::on(fn ($groups) => count($groups) === 2 && count($groups[0]) === 4 && count($groups[1]) === 1), 6)
            ->andReturnUsing(function (string $module, array $groups) {
                $responses = [];
                $nextId = 500;
                foreach ($groups as $group) {
                    $rows = [];
                    foreach ($group as $payload) {
                        $nextId++;
                        $rows[] = [
                            'ok' => true,
                            'doc' => ['id' => $nextId, 'number' => $payload['number'], 'statusName' => 'APPROVED'],
                            'message' => null,
                            'body' => ['s' => true],
                        ];
                    }
                    $responses[] = ['ok' => true, 'status' => 200, 'unsupported' => false, 'results' => $rows, 'message' => null];
                }

                return $responses;
            });
        $this->app->instance(AccurateApiClient::class, $client);

        $ids = array_map(fn (ExternalPurchaseInvoice $invoice) => $invoice->id, $invoices);
        $result = app(ExternalPurchaseInvoiceService::class)->submitDrafts($ids, true);

        $this->assertTrue($result['ok']);
        $this->assertCount(5, $result['results']);
        $this->assertSame([], $result['skipped']);

        $this->assertCount(1, $createdPayloads);
        $this->assertSame('580007', $createdPayloads[0]['no']);
        $this->assertSame('IDR', $createdPayloads[0]['currencyCode']);

        foreach ($invoices as $invoice) {
            $invoice->refresh();
            $this->assertSame(ExternalPurchaseInvoice::STATUS_SUBMITTED, $invoice->status);
            $this->assertNotNull($invoice->accurate_id);
            $this->assertSame('APPROVED', $invoice->accurate_status);
            $this->assertNotNull($invoice->submitted_at);

            $payload = json_decode((string) $invoice->payload, true);
            $this->assertFalse($payload['taxable']);
            $accounts = array_column($payload['detailExpense'], 'accountNo');
            $this->assertContains('580007', $accounts);
            $this->assertContains('110610', $accounts);
        }
    }

    public function test_delete_menghapus_di_accurate_lalu_lokal(): void
    {
        Setting::put('accurate_api_token', 'token');
        Setting::put('accurate_signature_secret', 'secret');
        Setting::put('accurate_host', 'https://example.test');

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('host')->andReturn('https://example.test');
        $this->app->instance(AccurateApiClient::class, $client);

        Http::fake([
            'https://example.test/accurate/api/purchase-invoice/delete.do?id=55' => Http::response(['s' => true], 200),
        ]);

        $invoice = $this->makeSimpleInvoice('INV-DELETE', [
            'status' => ExternalPurchaseInvoice::STATUS_SUBMITTED,
            'accurate_id' => 55,
            'accurate_number' => 'PI-55',
        ]);

        $result = app(ExternalPurchaseInvoiceService::class)->deleteItem($invoice->fresh());

        $this->assertTrue($result['ok']);
        $this->assertDatabaseMissing('external_purchase_invoices', ['id' => $invoice->id]);
        $this->assertDatabaseMissing('external_purchase_invoice_lines', ['external_purchase_invoice_id' => $invoice->id]);

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_contains($request->url(), '/accurate/api/purchase-invoice/delete.do?id=55'));
    }

    public function test_delete_lokal_saja_jika_belum_ada_di_accurate(): void
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $this->app->instance(AccurateApiClient::class, $client);

        Http::fake();

        $invoice = $this->makeSimpleInvoice('INV-LOCAL');
        $result = app(ExternalPurchaseInvoiceService::class)->deleteItem($invoice);

        $this->assertTrue($result['ok']);
        $this->assertDatabaseMissing('external_purchase_invoices', ['id' => $invoice->id]);
        Http::assertNothingSent();
    }

    public function test_halaman_filter_default_bulan_berjalan_dan_filter_semua(): void
    {
        $this->makeSimpleInvoice('INV-CURRENT', ['trans_date' => now()->startOfMonth()->toDateString()]);
        $this->makeSimpleInvoice('INV-OLD', ['trans_date' => now()->subMonthNoOverflow()->startOfMonth()->toDateString()]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($admin)
            ->get(route('external-purchase-invoices.index'))
            ->assertOk()
            ->assertSee('Upload XML')
            ->assertSee('INV-CURRENT')
            ->assertDontSee('INV-OLD');

        $this->actingAs($admin)
            ->get(route('external-purchase-invoices.index', ['month' => 'all', 'year' => 'all']))
            ->assertOk()
            ->assertSee('INV-CURRENT')
            ->assertSee('INV-OLD');
    }

    public function test_upload_endpoint_menampilkan_ringkasan_tanpa_langsung_kirim(): void
    {
        $service = Mockery::mock(ExternalPurchaseInvoiceService::class);
        $service->shouldReceive('import')->once()->andReturn([
            'total_add' => 2,
            'ignored_del' => 1,
            'new' => 1,
            'exists' => 1,
            'submitted_preserved' => 0,
            'warning_lines' => 1,
            'duplicate_check_ok' => true,
            'duplicate_check_message' => null,
            'item_check_ok' => true,
            'item_check_message' => null,
            'vendor_check_ok' => true,
            'vendor_check_message' => null,
            'receive_check_ok' => true,
            'receive_check_message' => null,
        ]);
        $this->app->instance(ExternalPurchaseInvoiceService::class, $service);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        $file = UploadedFile::fake()->createWithContent('Purchase Invoice 202601.xml', $this->xml());

        $response = $this->actingAs($admin)->post(route('external-purchase-invoices.upload'), [
            'file' => $file,
        ]);

        $response->assertRedirect(route('external-purchase-invoices.index'));
        $response->assertSessionHas('success');
        $this->assertStringContainsString('2 dokumen Add diproses', (string) session('success'));
        $this->assertStringContainsString('1 node Del diabaikan', (string) session('success'));
        $this->assertStringContainsString('1 baris punya peringatan', (string) session('success'));
    }

    public function test_detail_mengembalikan_nama_akun_gl_dari_accurate_online(): void
    {
        Cache::put('accurate.glaccounts.map', [
            '110622' => [
                'id' => 358,
                'no' => '110622',
                'name' => 'PPh Pasal 22 Dibayar Dimuka',
                'accountType' => 'OTHER_CURRENT_ASSET',
            ],
            '110610' => [
                'id' => 750,
                'no' => '110610',
                'name' => 'PPN Masukan',
                'accountType' => 'OTHER_CURRENT_ASSET',
            ],
        ], 600);

        $invoice = $this->makeSimpleInvoice('DN01-TEST-GL', [
            'ap_account' => '210119',
            'status' => ExternalPurchaseInvoice::STATUS_EXISTS,
            'compared_at' => now(),
        ]);

        $invoice->expenses()->create([
            'line_no' => 1,
            'key_id' => 1,
            'gl_account' => '110622',
            'mapped_account' => '110622',
            'gl_amount' => 5117875,
            'description' => '',
            'apply_to_item' => 0,
            'charge_to_vendor' => 0,
            'raw_data' => json_encode([]),
        ]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($admin)
            ->get(route('external-purchase-invoices.detail', ['item' => $invoice->id]))
            ->assertOk()
            ->assertJsonPath('gl_accounts.110622', 'PPh Pasal 22 Dibayar Dimuka')
            ->assertJsonPath('gl_accounts.110610', 'PPN Masukan')
            ->assertJsonMissingPath('gl_accounts.210119');
    }

    public function test_compare_menyimpan_akun_ap_aktual_dari_accurate_online(): void
    {
        $invoice = $this->makeSimpleInvoice('DN01-TEST-AP', [
            'status' => ExternalPurchaseInvoice::STATUS_EXISTS,
            'accurate_id' => 2022,
            'ap_account' => '210119',
        ]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('get')
            ->with('/accurate/api/purchase-invoice/detail.do', ['id' => 2022])
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'message' => null,
                'body' => ['d' => [
                    'id' => 2022,
                    'number' => 'DN01-TEST-AP',
                    'apAccount' => ['no' => '210114', 'name' => 'Hutang Forwarder - IDR'],
                    'detailItem' => [],
                    'detailExpense' => [],
                ]],
            ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(ExternalPurchaseInvoiceService::class)->compareExisting($invoice, true);

        $this->assertTrue($result['ok']);
        $invoice->refresh();
        $compare = json_decode((string) $invoice->compare_data, true);
        $this->assertSame('210114', $compare['ap_account_no'] ?? null);
        $this->assertSame('Hutang Forwarder - IDR', $compare['ap_account_name'] ?? null);
    }

    public function test_gl_account_name_map_fallback_ke_mapping_journal_accounts(): void
    {
        MappingJournalAccount::create([
            'kode_internal' => '602500',
            'nama_internal' => 'Beban Sewa',
            'kode_external' => '602500',
            'nama_external' => 'Biaya Sewa Rumah',
            'match_type' => 'code',
            'is_active' => true,
        ]);

        $service = app(ExternalPurchaseInvoiceService::class);
        $names = $service->glAccountNameMap(['602500', '']);

        $this->assertSame('Biaya Sewa Rumah', $names['602500']);
    }

    private function baseSubmitClient(string $vendorNo): Mockery\MockInterface
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('get')->andReturnUsing(function (string $path, array $query) use ($vendorNo) {
            if ($path === '/accurate/api/item/list.do') {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['d' => [[
                        'id' => 1,
                        'no' => 'J004-5',
                        'name' => 'Buna Shimeji',
                        'unit1' => ['name' => 'Crt'],
                        'unit2' => null,
                        'ratio2' => 0,
                    ]]],
                    'message' => null,
                ];
            }

            if ($path === '/accurate/api/vendor/list.do') {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['d' => [[
                        'id' => 10,
                        'vendorNo' => $vendorNo,
                        'name' => 'Vendor Uji',
                    ]], 'sp' => ['pageCount' => 1]],
                    'message' => null,
                ];
            }

            if ($path === '/accurate/api/glaccount/list.do') {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['d' => [
                        ['id' => 2, 'no' => '110610', 'name' => 'PPN Masukan', 'accountType' => 'OTHER_CURRENT_ASSET'],
                    ], 'sp' => ['pageCount' => 1]],
                    'message' => null,
                ];
            }

            return ['ok' => true, 'status' => 200, 'body' => ['d' => [], 'sp' => ['pageCount' => 1]], 'message' => null];
        });

        return $client;
    }

    /**
     * @param  array<string,mixed>  $overrides
     */
    private function makeInvoice(array $overrides = []): ExternalPurchaseInvoice
    {
        $attributes = array_merge([
            'vendor_no' => 'V.TEST-001',
            'vendor_no_mapped' => 'V.TEST-001',
            'invoice_number' => 'INV-1',
            'trans_date' => '2026-01-15',
            'ship_date' => '2026-01-10',
            'tax_date' => '2026-01-15',
            'currency_code' => 'IDR',
            'rate' => 1,
            'fiscal_rate' => 1,
            'taxable' => false,
            'inclusive_tax' => false,
            'payment_term_name' => 'C.O.D',
            'warehouse_name' => 'CENTRE',
            'description' => 'Test',
            'total_amount' => 272,
            'status' => ExternalPurchaseInvoice::STATUS_NEW,
            'raw_data' => json_encode(['CASHDISCOUNT' => '0', 'CASHDISCPC' => '']),
        ], $overrides);

        if (is_array($attributes['raw_data'] ?? null)) {
            $attributes['raw_data'] = json_encode($attributes['raw_data']);
        }

        return ExternalPurchaseInvoice::create($attributes);
    }

    /**
     * @param  array<string,mixed>  $overrides
     * @param  array<string,mixed>  $lineOverrides
     */
    private function makeSimpleInvoice(string $invoiceNumber, array $overrides = [], array $lineOverrides = []): ExternalPurchaseInvoice
    {
        $invoice = $this->makeInvoice(array_merge([
            'vendor_no' => 'V.TEST-001',
            'vendor_no_mapped' => 'V.TEST-001',
            'invoice_number' => $invoiceNumber,
            'trans_date' => '2026-12-15',
            'total_amount' => 272,
            'status' => ExternalPurchaseInvoice::STATUS_NEW,
        ], $overrides));

        $invoice->lines()->create(array_merge([
            'line_no' => 1,
            'item_no' => 'J004-5',
            'mapped_item_no' => 'J004-5',
            'description' => 'Buna Shimeji',
            'quantity' => 2,
            'item_unit' => 'Crt',
            'unit_ratio' => 1,
            'bruto_unit_price' => 100,
            'unit_price' => 100,
            'disc_percent' => null,
            'tax_code' => 'L',
            'warehouse_id' => 'CENTRE',
            'receive_item_number' => null,
            'raw_data' => json_encode(['ITEMDISCPC' => '']),
        ], $lineOverrides));

        return $invoice->fresh('lines');
    }

    private function xml(): string
    {
        return <<<'XML'
<?xml version="1.0"?>
<NMEXML EximID="2674" BranchCode="1127812608">
  <TRANSACTIONS OnError="CONTINUE">
    <PURCHASEINVOICE operation="Del" REQUESTID="1">
      <TRANSACTIONID>1</TRANSACTIONID>
      <INVOICENO>DEL-OLD</INVOICENO>
    </PURCHASEINVOICE>
    <PURCHASEINVOICE operation="Add" REQUESTID="1">
      <TRANSACTIONID>708311</TRANSACTIONID>
      <INVOICENO>DN01-260100232C</INVOICENO>
      <INVOICEDATE>2026-01-15</INVOICEDATE>
      <TAX1CODE>L</TAX1CODE>
      <TAX2CODE/>
      <TAX1RATE>11</TAX1RATE>
      <TAX2RATE>0</TAX2RATE>
      <RATE>1</RATE>
      <INCLUSIVETAX>0</INCLUSIVETAX>
      <INVOICEISTAXABLE>1</INVOICEISTAXABLE>
      <CASHDISCOUNT>0</CASHDISCOUNT>
      <CASHDISCPC/>
      <INVOICEAMOUNT>272</INVOICEAMOUNT>
      <TERMSID>C.O.D</TERMSID>
      <WAREHOUSEID>CENTRE</WAREHOUSEID>
      <DESCRIPTION>Catatan dokumen</DESCRIPTION>
      <SHIPDATE>2026-01-10</SHIPDATE>
      <TAXDATE>2026-01-15</TAXDATE>
      <VENDORID>V.CHINA-001</VENDORID>
      <SEQUENCENO>SEQ-001</SEQUENCENO>
      <APACCOUNT>210423</APACCOUNT>
      <INVTAXNO1>INV-FP-001</INVTAXNO1>
      <INVTAXNO2/>
      <ITEMLINE operation="Add">
        <KeyID>1</KeyID>
        <ITEMNO>LP001.0.2</ITEMNO>
        <QUANTITY>2</QUANTITY>
        <ITEMUNIT>Crt</ITEMUNIT>
        <UNITRATIO>1</UNITRATIO>
        <ITEMOVDESC>Produk Uji</ITEMOVDESC>
        <UNITPRICE/>
        <ITEMDISCPC/>
        <BRUTOUNITPRICE>100</BRUTOUNITPRICE>
        <TAXCODES>L</TAXCODES>
        <WAREHOUSEID>CENTRE</WAREHOUSEID>
        <RISEQ>1</RISEQ>
        <RIID>RI-0001</RIID>
      </ITEMLINE>
      <APINVDET operation="Add">
        <KeyID>1</KeyID>
        <GLACCOUNT>580007</GLACCOUNT>
        <GLAMOUNT>50</GLAMOUNT>
        <DESCRIPTION>Biaya Uji</DESCRIPTION>
        <APPLYTOITEM>0</APPLYTOITEM>
        <CHARGETOVENDOR>0</CHARGETOVENDOR>
      </APINVDET>
      <APINVDET operation="Add">
        <KeyID>2</KeyID>
        <GLACCOUNT>110610</GLACCOUNT>
        <GLAMOUNT>22</GLAMOUNT>
        <DESCRIPTION>PPN Masukan</DESCRIPTION>
        <APPLYTOITEM>0</APPLYTOITEM>
        <CHARGETOVENDOR>0</CHARGETOVENDOR>
      </APINVDET>
    </PURCHASEINVOICE>
    <PURCHASEINVOICE operation="Add" REQUESTID="1">
      <TRANSACTIONID>708313</TRANSACTIONID>
      <INVOICENO>GMP-B-XII-022A</INVOICENO>
      <INVOICEDATE>2026-12-20</INVOICEDATE>
      <TAX1CODE/>
      <TAX2CODE/>
      <RATE>1</RATE>
      <INCLUSIVETAX>0</INCLUSIVETAX>
      <INVOICEISTAXABLE>0</INVOICEISTAXABLE>
      <CASHDISCOUNT>0</CASHDISCOUNT>
      <INVOICEAMOUNT>75</INVOICEAMOUNT>
      <TERMSID>C.O.D</TERMSID>
      <WAREHOUSEID>CENTRE</WAREHOUSEID>
      <DESCRIPTION/>
      <SHIPDATE>2026-12-20</SHIPDATE>
      <TAXDATE>2026-12-20</TAXDATE>
      <VENDORID>V.CHINA-001</VENDORID>
      <SEQUENCENO>SEQ-002</SEQUENCENO>
      <APACCOUNT>210423</APACCOUNT>
      <APINVDET operation="Add">
        <KeyID>1</KeyID>
        <GLACCOUNT>580007</GLACCOUNT>
        <GLAMOUNT>75</GLAMOUNT>
        <DESCRIPTION>Biaya Tanpa Item</DESCRIPTION>
        <APPLYTOITEM>0</APPLYTOITEM>
        <CHARGETOVENDOR>0</CHARGETOVENDOR>
      </APINVDET>
    </PURCHASEINVOICE>
  </TRANSACTIONS>
</NMEXML>
XML;
    }
}
