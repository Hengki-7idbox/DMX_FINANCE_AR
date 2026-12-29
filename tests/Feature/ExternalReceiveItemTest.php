<?php

namespace Tests\Feature;

use App\Models\ExternalReceiveItem;
use App\Models\ExternalReceiveItemLine;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccurateApiClient;
use App\Services\ExternalReceiveItemService;
use App\Services\ExternalReceiveItemXmlParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExternalReceiveItemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_parser_hanya_mengambil_operation_add_dan_menghitung_del(): void
    {
        $parsed = app(ExternalReceiveItemXmlParser::class)->parseString($this->xml());

        $this->assertSame(1, $parsed['ignored_del_count']);
        $this->assertCount(2, $parsed['documents']);

        $first = $parsed['documents'][0];
        $this->assertSame('JKT1645', $first['receive_number']);
        $this->assertSame('V.IMPORT-001', $first['vendor_no']);
        $this->assertSame('2026-11-17', $first['trans_date']);
        $this->assertSame('2026-11-05', $first['ship_date']);
        $this->assertSame(18158.75, $first['rate']);
        $this->assertSame('USD', $first['currency_code']);
        $this->assertSame('210113', $first['ap_account']);
        $this->assertCount(1, $first['lines']);
        $this->assertSame('J004-5', $first['lines'][0]['item_no']);
        $this->assertSame(900.0, $first['lines'][0]['quantity']);
        $this->assertSame('Crt', $first['lines'][0]['item_unit']);
        $this->assertSame(16.53, $first['lines'][0]['bruto_unit_price']);
        $this->assertSame('1', $first['raw_data']['_request_id']);
        $this->assertSame('900', (string) $first['lines'][0]['raw_data']['QUANTITY']);
    }

    public function test_build_payload_mengirim_nilai_xml_apa_adanya_termasuk_pajak(): void
    {
        Setting::put('accurate_warehouse_name', 'Utama');

        $item = $this->makeItem([
            'vendor_no' => 'V.LOKAL-100',
            'receive_number' => 'G-SI-2601020045',
            'trans_date' => '2026-01-02',
            'ship_date' => '2026-01-01',
            'currency_code' => 'IDR',
            'rate' => 1,
            'taxable' => true,
            'inclusive_tax' => false,
            'tax1_code' => 'P',
            'tax2_code' => 'J',
            'tax1_rate' => 11,
            'tax2_rate' => 12,
            'payment_term_name' => 'C.O.D',
            'warehouse_name' => 'CENTRE',
            'description' => 'Catatan XML',
            'raw_data' => ['CASHDISCOUNT' => '0', 'CASHDISCPC' => ''],
        ]);

        $line = $item->lines()->create([
            'line_no' => 1,
            'item_no' => 'W030.1',
            'description' => 'Tofu Rasa Udang - 200pcs*140gr',
            'quantity' => 1600,
            'item_unit' => 'Crt',
            'unit_ratio' => 1,
            'bruto_unit_price' => 5700,
            'unit_price' => 5700,
            'disc_percent' => null,
            'warehouse_id' => 'CENTRE',
            'raw_data' => json_encode(['ITEMDISCPC' => '']),
        ]);

        $payload = app(ExternalReceiveItemService::class)->buildPayload($item->fresh('lines'));

        $this->assertSame('G-SI-2601020045', $payload['receiveNumber']);
        $this->assertSame('02/01/2026', $payload['transDate']);
        $this->assertSame('V.LOKAL-100', $payload['vendorNo']);
        $this->assertSame('IDR', $payload['currencyCode']);
        $this->assertSame(1.0, $payload['rate']);
        $this->assertTrue($payload['taxable']);
        $this->assertFalse($payload['inclusiveTax']);
        $this->assertSame('C.O.D', $payload['paymentTermName']);
        $this->assertSame('01/01/2026', $payload['shipDate']);
        $this->assertSame('Catatan XML', $payload['description']);
        $this->assertCount(1, $payload['detailItem']);

        $detail = $payload['detailItem'][0];
        $this->assertSame('W030.1', $detail['itemNo']);
        $this->assertSame(1600.0, $detail['quantity']);
        $this->assertSame('Crt', $detail['itemUnitName']);
        $this->assertSame(5700.0, $detail['unitPrice']);
        $this->assertSame('Tofu Rasa Udang - 200pcs*140gr', $detail['detailName']);
        $this->assertSame('Utama', $detail['warehouseName']);
        $this->assertSame('CENTRE', $item->lines->first()->warehouse_id);
        $this->assertTrue($detail['useTax1']);
        $this->assertTrue($detail['useTax2']);
        $this->assertFalse($detail['useTax3']);
    }

    public function test_import_skip_yang_sudah_ada_dan_beri_peringatan_ratio_tanpa_konversi(): void
    {
        Setting::put('accurate_warehouse_name', 'Utama');

        $client = $this->mockClient(
            [
                [
                    'id' => 1,
                    'no' => 'J004-5',
                    'name' => 'Buna Shimeji',
                    'unit1' => ['name' => 'Crt'],
                    'unit2' => ['name' => 'Pcs'],
                    'ratio2' => 0.025,
                ],
                [
                    'id' => 2,
                    'no' => 'W106',
                    'name' => 'Ikan Asin',
                    'unit1' => ['name' => 'Crt'],
                    'unit2' => ['name' => 'Pck'],
                    'ratio2' => 4,
                ],
            ],
            [
                [
                    'id' => 777,
                    'number' => 'RI.2026.11.00001',
                    'receiveNumber' => 'JKT1645',
                    'transDate' => '17/11/2026',
                    'vendor' => ['vendorNo' => 'V.IMPORT-001', 'name' => 'SHENZHEN'],
                ],
            ]
        );
        $this->app->instance(AccurateApiClient::class, $client);

        $path = tempnam(sys_get_temp_dir(), 'ers_');
        file_put_contents($path, $this->xml());

        try {
            $result = app(ExternalReceiveItemService::class)->import($path, 'Purchase Receive Item - 2026.xml', 1);
        } finally {
            @unlink($path);
        }

        $this->assertSame(2, $result['total_add']);
        $this->assertSame(1, $result['ignored_del']);
        $this->assertSame(1, $result['exists']);
        $this->assertSame(1, $result['new']);
        $this->assertSame(1, $result['warning_lines']);

        $existing = ExternalReceiveItem::where('receive_number', 'JKT1645')->firstOrFail();
        $this->assertSame(ExternalReceiveItem::STATUS_EXISTS, $existing->status);
        $this->assertSame(777, $existing->accurate_id);
        $this->assertSame('RI.2026.11.00001', $existing->accurate_number);
        $this->assertSame(0, $existing->warning_count);

        $new = ExternalReceiveItem::where('receive_number', 'JKT-NEW')->with('lines')->firstOrFail();
        $this->assertSame(ExternalReceiveItem::STATUS_NEW, $new->status);
        $this->assertSame(1, $new->warning_count);
        $line = $new->lines->first();
        $this->assertSame('W106', $line->item_no);
        $this->assertSame(1.0, $line->quantity);
        $this->assertSame('Pck', $line->item_unit);
        $this->assertSame(1.0, $line->unit_ratio);
        $this->assertSame(4.0, $line->unit_price);
        $this->assertStringContainsString('ratio2=4', (string) $line->accurate_unit_info);
        $this->assertStringContainsString('berbeda dengan rasio master Accurate (4)', (string) $line->validation_warning);

        // Re-upload file yang sama tidak membuat duplikat.
        $client2 = Mockery::mock(AccurateApiClient::class);
        $client2->shouldReceive('get')->andReturnUsing(function (string $path, array $query) {
            if ($path === '/accurate/api/item/list.do') {
                return ['ok' => true, 'status' => 200, 'body' => ['d' => []], 'message' => null];
            }

            return ['ok' => true, 'status' => 200, 'body' => ['d' => [], 'sp' => ['pageCount' => 1]], 'message' => null];
        });
        $this->app->instance(AccurateApiClient::class, $client2);

        $path2 = tempnam(sys_get_temp_dir(), 'ers_');
        file_put_contents($path2, $this->xml());
        try {
            app(ExternalReceiveItemService::class)->import($path2, 'Purchase Receive Item - 2026.xml', 1);
        } finally {
            @unlink($path2);
        }

        $this->assertSame(2, ExternalReceiveItem::count());
        $this->assertSame(2, ExternalReceiveItemLine::count());
    }

    public function test_submit_bulk_per_empat_dokumen_dan_skip_duplikat(): void
    {
        $items = [];
        for ($i = 1; $i <= 5; $i++) {
            $item = $this->makeSimpleItem('INV-'.$i, 'V.TEST-001');
            $items[] = $item;
        }

        $duplicate = $this->makeSimpleItem('INV-DUP', 'V.TEST-001');

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('get')->once()
            ->with('/accurate/api/receive-item/list.do', Mockery::on(fn ($query) => (int) ($query['sp.page'] ?? 0) === 1))
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => [
                    'd' => [[
                        'id' => 999,
                        'number' => 'RI-DUP',
                        'receiveNumber' => 'INV-DUP',
                        'transDate' => '01/01/2026',
                        'vendor' => ['vendorNo' => 'V.TEST-001'],
                    ]],
                    'sp' => ['pageCount' => 1],
                ],
                'message' => null,
            ]);

        $client->shouldReceive('bulkSaveMany')->once()
            ->with('receive-item', Mockery::on(fn ($groups) => count($groups) === 2 && count($groups[0]) === 4 && count($groups[1]) === 1), 6)
            ->andReturnUsing(function (string $module, array $groups) {
                $responses = [];
                $nextId = 500;
                foreach ($groups as $group) {
                    $rows = [];
                    foreach ($group as $payload) {
                        $nextId++;
                        $rows[] = [
                            'ok' => true,
                            'doc' => ['id' => $nextId, 'number' => 'RI-'.$nextId, 'statusName' => 'APPROVED'],
                            'message' => null,
                            'body' => ['s' => true],
                        ];
                    }
                    $responses[] = ['ok' => true, 'status' => 200, 'unsupported' => false, 'results' => $rows, 'message' => null];
                }

                return $responses;
            });

        $this->app->instance(AccurateApiClient::class, $client);

        $ids = array_map(fn (ExternalReceiveItem $item) => $item->id, array_merge($items, [$duplicate]));
        $result = app(ExternalReceiveItemService::class)->submitDrafts($ids, true);

        $this->assertTrue($result['ok']);
        $this->assertCount(5, $result['results']);
        $this->assertCount(1, $result['skipped']);
        $this->assertSame($duplicate->receive_number, $result['skipped'][0]['receive_number']);

        foreach ($items as $item) {
            $item->refresh();
            $this->assertSame(ExternalReceiveItem::STATUS_SUBMITTED, $item->status);
            $this->assertNotNull($item->accurate_id);
            $this->assertSame('APPROVED', $item->accurate_status);
            $this->assertNotNull($item->submitted_at);
            $this->assertNotEmpty($item->payload);
        }

        $duplicate->refresh();
        $this->assertSame(ExternalReceiveItem::STATUS_EXISTS, $duplicate->status);
        $this->assertSame(999, $duplicate->accurate_id);
    }

    public function test_delete_menghapus_di_accurate_online_lalu_lokal(): void
    {
        Setting::put('accurate_api_token', 'token');
        Setting::put('accurate_signature_secret', 'secret');
        Setting::put('accurate_host', 'https://example.test');

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('host')->andReturn('https://example.test');
        $this->app->instance(AccurateApiClient::class, $client);

        Http::fake([
            'https://example.test/accurate/api/receive-item/delete.do?id=55' => Http::response(['s' => true], 200),
        ]);

        $item = $this->makeSimpleItem('INV-DELETE', 'V.TEST-001');
        $item->update([
            'status' => ExternalReceiveItem::STATUS_SUBMITTED,
            'accurate_id' => 55,
            'accurate_number' => 'RI-55',
        ]);

        $result = app(ExternalReceiveItemService::class)->deleteItem($item->fresh());

        $this->assertTrue($result['ok']);
        $this->assertDatabaseMissing('external_receive_items', ['id' => $item->id]);
        $this->assertDatabaseMissing('external_receive_item_lines', ['external_receive_item_id' => $item->id]);

        Http::assertSent(function ($request) {
            return $request->method() === 'DELETE'
                && str_contains($request->url(), '/accurate/api/receive-item/delete.do?id=55');
        });
    }

    public function test_delete_lokal_saja_jika_belum_ada_di_accurate(): void
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $this->app->instance(AccurateApiClient::class, $client);

        Http::fake();

        $item = $this->makeSimpleItem('INV-LOCAL', 'V.TEST-001');
        $result = app(ExternalReceiveItemService::class)->deleteItem($item);

        $this->assertTrue($result['ok']);
        $this->assertDatabaseMissing('external_receive_items', ['id' => $item->id]);
        Http::assertNothingSent();
    }

    public function test_delete_gagal_di_accurate_data_lokal_tetap_ada(): void
    {
        Setting::put('accurate_api_token', 'token');
        Setting::put('accurate_signature_secret', 'secret');
        Setting::put('accurate_host', 'https://example.test');

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('host')->andReturn('https://example.test');
        $this->app->instance(AccurateApiClient::class, $client);

        Http::fake([
            'https://example.test/accurate/api/receive-item/delete.do?id=66' => Http::response(['s' => false, 'd' => ['Dokumen tidak bisa dihapus']], 422),
        ]);

        $item = $this->makeSimpleItem('INV-FAIL-DEL', 'V.TEST-001');
        $item->update([
            'status' => ExternalReceiveItem::STATUS_SUBMITTED,
            'accurate_id' => 66,
        ]);

        $result = app(ExternalReceiveItemService::class)->deleteItem($item->fresh());

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Dokumen tidak bisa dihapus', $result['message']);
        $this->assertDatabaseHas('external_receive_items', ['id' => $item->id]);
    }

    public function test_halaman_filter_default_bulan_berjalan_dan_filter_semua(): void
    {
        $current = $this->makeSimpleItem('INV-CURRENT', 'V.TEST-001', ['trans_date' => now()->startOfMonth()->toDateString()]);
        $old = $this->makeSimpleItem('INV-OLD', 'V.TEST-001', ['trans_date' => now()->subMonthNoOverflow()->startOfMonth()->toDateString()]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($admin)
            ->get(route('external-purchase-receive-items.index'))
            ->assertOk()
            ->assertSee('Upload XML')
            ->assertSee('INV-CURRENT')
            ->assertDontSee('INV-OLD');

        $this->actingAs($admin)
            ->get(route('external-purchase-receive-items.index', ['month' => 'all', 'year' => 'all']))
            ->assertOk()
            ->assertSee('INV-CURRENT')
            ->assertSee('INV-OLD');
    }

    public function test_upload_endpoint_menampilkan_ringkasan_tanpa_langsung_kirim(): void
    {
        $service = Mockery::mock(ExternalReceiveItemService::class);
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
        ]);
        $this->app->instance(ExternalReceiveItemService::class, $service);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        $file = UploadedFile::fake()->createWithContent('Purchase Receive Item - 2026.xml', $this->xml());

        $response = $this->actingAs($admin)->post(route('external-purchase-receive-items.upload'), [
            'file' => $file,
        ]);

        $response->assertRedirect(route('external-purchase-receive-items.index'));
        $response->assertSessionHas('success');
        $this->assertStringContainsString('2 dokumen Add diproses', (string) session('success'));
        $this->assertStringContainsString('1 node Del diabaikan', (string) session('success'));
        $this->assertStringContainsString('1 baris punya peringatan', (string) session('success'));
    }

    public function test_compare_existing_item_sama_tetap_status_exists(): void
    {
        $item = $this->makeSimpleItem('INV-SAME', 'V.TEST-001', [
            'status' => ExternalReceiveItem::STATUS_EXISTS,
            'accurate_id' => 201,
            'accurate_number' => 'RI-201',
        ]);

        $client = $this->mockDetailClient(201, 'RI-201', [
            [
                'seq' => 1,
                'item' => ['no' => 'J004-5'],
                'quantity' => 2,
                'itemUnit' => ['name' => 'Crt'],
                'unitPrice' => 50,
                'itemDiscPercent' => '',
            ],
        ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(ExternalReceiveItemService::class)->compareExisting($item, true);

        $this->assertTrue($result['ok']);
        $this->assertSame(ExternalReceiveItem::STATUS_EXISTS, $result['status']);
        $this->assertSame(0, $result['diff_count']);

        $item->refresh();
        $this->assertSame(ExternalReceiveItem::STATUS_EXISTS, $item->status);
        $this->assertNotNull($item->compared_at);
        $this->assertStringContainsString('item sama', (string) $item->message);
        $compare = json_decode((string) $item->compare_data, true);
        $this->assertSame(0, $compare['diff_count']);
        $this->assertSame([], $compare['diffs']);
    }

    public function test_compare_existing_item_berbeda_menandai_exists_diff(): void
    {
        $item = $this->makeSimpleItem('INV-DIFF', 'V.TEST-001', [
            'status' => ExternalReceiveItem::STATUS_EXISTS,
            'accurate_id' => 202,
            'accurate_number' => 'RI-202',
        ]);

        $client = $this->mockDetailClient(202, 'RI-202', [
            [
                'seq' => 1,
                'item' => ['no' => 'J004-5'],
                'quantity' => 3,
                'itemUnit' => ['name' => 'Pcs'],
                'unitPrice' => 55,
                'itemDiscPercent' => 5,
            ],
        ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(ExternalReceiveItemService::class)->compareExisting($item, true);

        $this->assertTrue($result['ok']);
        $this->assertSame(ExternalReceiveItem::STATUS_EXISTS_DIFF, $result['status']);
        $this->assertSame(1, $result['diff_count']);

        $item->refresh();
        $this->assertSame(ExternalReceiveItem::STATUS_EXISTS_DIFF, $item->status);
        $this->assertStringContainsString('item berbeda', (string) $item->message);
        $this->assertFalse($item->canSubmit());
        $this->assertTrue($item->isReadOnly());

        $compare = json_decode((string) $item->compare_data, true);
        $diff = $compare['diffs'][0];
        $this->assertSame('changed', $diff['type']);
        $this->assertSame('J004-5', $diff['item_no']);
        $this->assertSame(['quantity', 'item_unit', 'unit_price', 'disc_percent'], array_keys($diff['changes']));
    }

    public function test_compare_existing_menandai_item_hanya_di_xml_dan_hanya_di_accurate(): void
    {
        $item = $this->makeSimpleItem('INV-MISSING', 'V.TEST-001', [
            'status' => ExternalReceiveItem::STATUS_EXISTS,
            'accurate_id' => 203,
        ]);

        $client = $this->mockDetailClient(203, 'RI-203', [
            [
                'seq' => 1,
                'item' => ['no' => 'ITEM-LAIN'],
                'quantity' => 1,
                'itemUnit' => ['name' => 'Crt'],
                'unitPrice' => 10,
                'itemDiscPercent' => '',
            ],
        ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $result = app(ExternalReceiveItemService::class)->compareExisting($item, true);

        $this->assertTrue($result['ok']);
        $this->assertSame(ExternalReceiveItem::STATUS_EXISTS_DIFF, $result['status']);
        $this->assertSame(2, $result['diff_count']);

        $types = array_column($result['compare']['diffs'], 'type');
        $this->assertContains('missing_in_accurate', $types);
        $this->assertContains('extra_in_accurate', $types);
    }

    public function test_detail_dokumen_exists_otomatis_compare_item(): void
    {
        $item = $this->makeSimpleItem('INV-AUTO', 'V.TEST-001', [
            'status' => ExternalReceiveItem::STATUS_EXISTS,
            'accurate_id' => 204,
            'accurate_number' => 'RI-204',
        ]);

        $client = $this->mockDetailClient(204, 'RI-204', [
            [
                'seq' => 1,
                'item' => ['no' => 'J004-5'],
                'quantity' => 2,
                'itemUnit' => ['name' => 'Crt'],
                'unitPrice' => 50,
                'itemDiscPercent' => '',
            ],
        ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($admin)
            ->getJson(route('external-purchase-receive-items.detail', ['item' => $item->id]))
            ->assertOk()
            ->assertJsonPath('item.status', ExternalReceiveItem::STATUS_EXISTS)
            ->assertJsonPath('item.compare_data.diff_count', 0);

        $item->refresh();
        $this->assertNotNull($item->compared_at);
    }

    public function test_delete_dokumen_exists_diff_tetap_menghapus_di_accurate(): void
    {
        Setting::put('accurate_api_token', 'token');
        Setting::put('accurate_signature_secret', 'secret');
        Setting::put('accurate_host', 'https://example.test');

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('host')->andReturn('https://example.test');
        $this->app->instance(AccurateApiClient::class, $client);

        Http::fake([
            'https://example.test/accurate/api/receive-item/delete.do?id=88' => Http::response(['s' => true], 200),
        ]);

        $item = $this->makeSimpleItem('INV-DIFF-DEL', 'V.TEST-001', [
            'status' => ExternalReceiveItem::STATUS_EXISTS_DIFF,
            'accurate_id' => 88,
        ]);

        $result = app(ExternalReceiveItemService::class)->deleteItem($item);

        $this->assertTrue($result['ok']);
        $this->assertDatabaseMissing('external_receive_items', ['id' => $item->id]);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'receive-item/delete.do?id=88'));
    }

    private function mockDetailClient(int $id, string $number, array $detailItems): Mockery\MockInterface
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('get')
            ->once()
            ->with('/accurate/api/receive-item/detail.do', ['id' => $id])
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => [
                    'd' => [
                        'id' => $id,
                        'number' => $number,
                        'detailItem' => $detailItems,
                    ],
                ],
                'message' => null,
            ]);

        return $client;
    }

    private function mockClient(array $items, array $existingRows): Mockery\MockInterface
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('get')->andReturnUsing(function (string $path, array $query) use ($items, $existingRows) {
            if ($path === '/accurate/api/item/list.do') {
                return ['ok' => true, 'status' => 200, 'body' => ['d' => $items], 'message' => null];
            }

            if ($path === '/accurate/api/receive-item/list.do') {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['d' => $existingRows, 'sp' => ['pageCount' => 1]],
                    'message' => null,
                ];
            }

            return ['ok' => false, 'status' => 404, 'body' => [], 'message' => 'Endpoint tidak dikenal'];
        });

        return $client;
    }

    /**
     * @param  array<string,mixed>  $overrides
     */
    private function makeItem(array $overrides = []): ExternalReceiveItem
    {
        $attributes = array_merge([
            'vendor_no' => 'V.TEST-001',
            'receive_number' => 'INV-1',
            'trans_date' => '2026-01-02',
            'ship_date' => '2026-01-01',
            'currency_code' => 'IDR',
            'rate' => 1,
            'taxable' => false,
            'inclusive_tax' => false,
            'payment_term_name' => 'C.O.D',
            'warehouse_name' => 'CENTRE',
            'description' => 'Test',
            'total_amount' => 100,
            'status' => ExternalReceiveItem::STATUS_NEW,
            'raw_data' => json_encode(['CASHDISCOUNT' => '0', 'CASHDISCPC' => '']),
        ], $overrides);

        if (is_array($attributes['raw_data'] ?? null)) {
            $attributes['raw_data'] = json_encode($attributes['raw_data']);
        }

        return ExternalReceiveItem::create($attributes);
    }

    /**
     * @param  array<string,mixed>  $overrides
     */
    private function makeSimpleItem(string $invoice, string $vendor, array $overrides = []): ExternalReceiveItem
    {
        $item = $this->makeItem(array_merge([
            'vendor_no' => $vendor,
            'receive_number' => $invoice,
            'trans_date' => '2026-12-15',
            'total_amount' => 100,
            'status' => ExternalReceiveItem::STATUS_NEW,
        ], $overrides));

        $item->lines()->create([
            'line_no' => 1,
            'item_no' => 'J004-5',
            'description' => 'Buna Shimeji',
            'quantity' => 2,
            'item_unit' => 'Crt',
            'unit_ratio' => 1,
            'bruto_unit_price' => 50,
            'unit_price' => 50,
            'disc_percent' => null,
            'warehouse_id' => 'CENTRE',
            'raw_data' => json_encode(['ITEMDISCPC' => '']),
        ]);

        return $item->fresh('lines');
    }

    private function xml(): string
    {
        return <<<'XML'
<?xml version="1.0"?>
<NMEXML EximID="2674" BranchCode="1127812608">
  <TRANSACTIONS OnError="CONTINUE">
    <RECIEVEITEM operation="Del" REQUESTID="1">
      <TRANSACTIONID>527895</TRANSACTIONID>
      <INVOICENO/>
    </RECIEVEITEM>
    <RECIEVEITEM operation="Add" REQUESTID="1">
      <TRANSACTIONID>708311</TRANSACTIONID>
      <ITEMLINE operation="Add">
        <KeyID>1</KeyID>
        <ITEMNO>J004-5</ITEMNO>
        <QUANTITY>900</QUANTITY>
        <ITEMUNIT>Crt</ITEMUNIT>
        <UNITRATIO>1</UNITRATIO>
        <ITEMOVDESC>Buna Shimeji Mushroom - 6kg (40pack*150gr)/STEROFOAM</ITEMOVDESC>
        <UNITPRICE/>
        <ITEMDISCPC/>
        <BRUTOUNITPRICE>16.53</BRUTOUNITPRICE>
        <WAREHOUSEID>CENTRE</WAREHOUSEID>
      </ITEMLINE>
      <INVOICENO>JKT1645</INVOICENO>
      <INVOICEDATE>2026-11-17</INVOICEDATE>
      <TAX1CODE/>
      <TAX2CODE/>
      <TAX1RATE>0</TAX1RATE>
      <TAX2RATE>0</TAX2RATE>
      <RATE>18158.75</RATE>
      <INCLUSIVETAX>0</INCLUSIVETAX>
      <INVOICEISTAXABLE>0</INVOICEISTAXABLE>
      <CASHDISCOUNT>0</CASHDISCOUNT>
      <CASHDISCPC/>
      <INVOICEAMOUNT>17113.36</INVOICEAMOUNT>
      <TERMSID>C.O.D</TERMSID>
      <FOB/>
      <PURCHASEORDERNO/>
      <WAREHOUSEID>CENTRE</WAREHOUSEID>
      <DESCRIPTION>SEGU 9858556 </DESCRIPTION>
      <SHIPDATE>2026-11-05</SHIPDATE>
      <TAXDATE>2026-11-17</TAXDATE>
      <VENDORID>V.IMPORT-001</VENDORID>
      <SEQUENCENO>JKT1645</SEQUENCENO>
      <APACCOUNT>210113</APACCOUNT>
    </RECIEVEITEM>
    <RECIEVEITEM operation="Add" REQUESTID="1">
      <TRANSACTIONID>708313</TRANSACTIONID>
      <ITEMLINE operation="Add">
        <KeyID>1</KeyID>
        <ITEMNO>W106</ITEMNO>
        <QUANTITY>1</QUANTITY>
        <ITEMUNIT>Pck</ITEMUNIT>
        <UNITRATIO>1</UNITRATIO>
        <ITEMOVDESC>Ikan Asin Udang Rebon</ITEMOVDESC>
        <UNITPRICE/>
        <ITEMDISCPC/>
        <BRUTOUNITPRICE>4</BRUTOUNITPRICE>
        <WAREHOUSEID>CENTRE</WAREHOUSEID>
      </ITEMLINE>
      <INVOICENO>JKT-NEW</INVOICENO>
      <INVOICEDATE>2026-12-15</INVOICEDATE>
      <TAX1CODE/>
      <TAX2CODE/>
      <RATE>1</RATE>
      <INCLUSIVETAX>0</INCLUSIVETAX>
      <INVOICEISTAXABLE>0</INVOICEISTAXABLE>
      <CASHDISCOUNT>0</CASHDISCOUNT>
      <INVOICEAMOUNT>4</INVOICEAMOUNT>
      <TERMSID>C.O.D</TERMSID>
      <WAREHOUSEID>CENTRE</WAREHOUSEID>
      <DESCRIPTION/>
      <SHIPDATE>2026-12-15</SHIPDATE>
      <TAXDATE>2026-12-15</TAXDATE>
      <VENDORID>V.IMPORT-001</VENDORID>
      <SEQUENCENO>JKT-NEW</SEQUENCENO>
      <APACCOUNT>210113</APACCOUNT>
    </RECIEVEITEM>
  </TRANSACTIONS>
</NMEXML>
XML;
    }
}
