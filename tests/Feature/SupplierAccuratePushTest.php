<?php

namespace Tests\Feature;

use App\Models\PaymentTerm;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierAccuratePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupplierAccuratePushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_kirim_vendor_baru_membuat_vendor_di_accurate_dan_menyimpan_id(): void
    {
        $this->configureAccurate();
        $term = PaymentTerm::create([
            'term_code' => 'NET14',
            'term_name' => 'Net 14 Days',
            'days' => 14,
            'status' => 'ACTIVE',
        ]);

        $supplier = Supplier::create([
            'source_type' => Supplier::SOURCE_EXTERNAL,
            'supplier_code' => 'V.NEW-001',
            'supplier_name' => 'PT BARU CONTOH',
            'accurate_category' => 'Umum',
            'address_line1' => 'Jl. Baru No. 1',
            'address_line2' => 'Blok B',
            'city' => 'Jakarta',
            'state' => 'DKI Jakarta',
            'zip_code' => '12345',
            'country' => 'INDONESIA',
            'tax_number' => '0123456789010000',
            'tax_name' => 'PT BARU',
            'nppkp' => 'NPPKP-2',
            'tax_address' => 'Jl. Pajak No. 2',
            'phone' => '021-555',
            'contact' => 'Andi',
            'fax' => '021-666',
            'email' => 'baru@example.com',
            'website' => 'https://baru.example.com',
            'currency' => 'IDR',
            'payment_term_id' => $term->id,
            'default_description' => 'DIGUNGGUNG',
            'notes' => 'Catatan vendor',
            'default_inclusive_tax' => true,
            'status' => 'ACTIVE',
        ]);

        Http::fake([
            'https://fake.accurate.test/accurate/api/vendor/list.do*' => Http::response([
                's' => true,
                'd' => [],
                'sp' => ['page' => 1, 'pageCount' => 1, 'rowCount' => 0],
            ], 200),
            'https://fake.accurate.test/accurate/api/vendor/save.do' => Http::response([
                's' => true,
                'd' => ['id' => 777, 'vendorNo' => 'V.NEW-001'],
            ], 200),
        ]);

        $result = (new SupplierAccuratePushService())->pushMany([$supplier->id]);

        $this->assertSame(1, $result['processed']);
        $this->assertSame(1, $result['pushed']);
        $this->assertSame(0, $result['failed']);

        $supplier->refresh();
        $this->assertSame(777, $supplier->accurate_id);
        $this->assertSame('sent', $supplier->accurate_sync_status);
        $this->assertNotNull($supplier->accurate_synced_at);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/vendor/save.do')) {
                return false;
            }

            $data = $request->data();

            return $request->method() === 'POST'
                && ($data['vendorNo'] ?? null) === 'V.NEW-001'
                && ($data['name'] ?? null) === 'PT BARU CONTOH'
                && ($data['termName'] ?? null) === 'net 14'
                && ($data['currencyCode'] ?? null) === 'IDR'
                && ($data['categoryName'] ?? null) === 'Umum'
                && ($data['wpNumber'] ?? null) === '0123456789010000'
                && ($data['wpName'] ?? null) === 'PT BARU'
                && ($data['pkpNo'] ?? null) === 'NPPKP-2'
                && ($data['billStreet'] ?? null) === 'Jl. Baru No. 1 Blok B'
                && ($data['billCity'] ?? null) === 'Jakarta'
                && ($data['taxStreet'] ?? null) === 'Jl. Pajak No. 2'
                && ($data['taxSameAsBill'] ?? true) === false
                && ($data['defaultIncTax'] ?? null) === true
                && ($data['description'] ?? null) === 'DIGUNGGUNG'
                && ($data['notes'] ?? null) === 'Catatan vendor'
                && ($data['email'] ?? null) === 'baru@example.com'
                && ($data['workPhone'] ?? null) === '021-555'
                && ($data['detailContact'][0]['name'] ?? null) === 'Andi'
                && preg_match('#^\d{2}/\d{2}/\d{4}$#', (string) ($data['transDate'] ?? '')) === 1;
        });
    }

    public function test_vendor_yang_sudah_ada_di_accurate_dilewati_dan_id_disimpan(): void
    {
        $this->configureAccurate();
        $supplier = $this->makeSupplier('V.LAMA-001', 'VENDOR LAMA');

        Http::fake([
            'https://fake.accurate.test/accurate/api/vendor/list.do*' => Http::response([
                's' => true,
                'd' => [['id' => 888, 'vendorNo' => 'V.LAMA-001', 'name' => 'VENDOR LAMA']],
                'sp' => ['page' => 1, 'pageCount' => 1, 'rowCount' => 1],
            ], 200),
        ]);

        $result = (new SupplierAccuratePushService())->pushMany([$supplier->id]);

        $this->assertSame(0, $result['pushed']);
        $this->assertSame(1, $result['exists']);
        $this->assertSame(0, $result['failed']);

        $supplier->refresh();
        $this->assertSame(888, $supplier->accurate_id);
        $this->assertSame('sent', $supplier->accurate_sync_status);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/vendor/save.do'));
    }

    public function test_vendor_dengan_accurate_id_tidak_dikirim_ulang(): void
    {
        $this->configureAccurate();
        $supplier = $this->makeSupplier('V.SUDAH-001', 'VENDOR SUDAH ADA', ['accurate_id' => 123]);

        $result = (new SupplierAccuratePushService())->pushMany([$supplier->id]);

        $this->assertSame(0, $result['pushed']);
        $this->assertSame(1, $result['exists']);
        Http::assertNothingSent();
    }

    public function test_kegagalan_accurate_menandai_failed_tanpa_accurate_id(): void
    {
        $this->configureAccurate();
        $supplier = $this->makeSupplier('V.GAGAL-001', 'VENDOR GAGAL');

        Http::fake([
            'https://fake.accurate.test/accurate/api/vendor/list.do*' => Http::response([
                's' => true,
                'd' => [],
                'sp' => ['page' => 1, 'pageCount' => 1, 'rowCount' => 0],
            ], 200),
            'https://fake.accurate.test/accurate/api/vendor/save.do' => Http::response([
                's' => false,
                'd' => ['Kode vendor sudah dipakai.'],
            ], 200),
        ]);

        $result = (new SupplierAccuratePushService())->pushMany([$supplier->id]);

        $this->assertSame(0, $result['pushed']);
        $this->assertSame(1, $result['failed']);

        $supplier->refresh();
        $this->assertNull($supplier->accurate_id);
        $this->assertSame('failed', $supplier->accurate_sync_status);
        $this->assertStringContainsString('Kode vendor sudah dipakai', (string) $supplier->accurate_sync_message);
    }

    public function test_supplier_internal_tidak_bisa_dikirim(): void
    {
        $this->configureAccurate();
        $supplier = $this->makeSupplier('V.INTERNAL-001', 'VENDOR INTERNAL', [
            'source_type' => Supplier::SOURCE_INTERNAL,
        ]);

        $result = (new SupplierAccuratePushService())->pushMany([$supplier->id]);

        $this->assertSame(0, $result['pushed']);
        $this->assertSame(1, $result['skipped']);
        Http::assertNothingSent();
    }

    public function test_endpoint_push_mengembalikan_hasil_ringkasan(): void
    {
        $this->configureAccurate();
        $supplier = $this->makeSupplier('V.ENDPOINT-001', 'VENDOR ENDPOINT');

        Http::fake([
            'https://fake.accurate.test/accurate/api/vendor/list.do*' => Http::response([
                's' => true,
                'd' => [],
                'sp' => ['page' => 1, 'pageCount' => 1, 'rowCount' => 0],
            ], 200),
            'https://fake.accurate.test/accurate/api/vendor/save.do' => Http::response([
                's' => true,
                'd' => ['id' => 999],
            ], 200),
        ]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($admin)
            ->postJson(route('suppliers.push-accurate'), ['ids' => [$supplier->id]])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('pushed', 1)
            ->assertJsonPath('failed', 0);

        $this->assertSame(999, $supplier->fresh()->accurate_id);
    }

    private function makeSupplier(string $code, string $name, array $overrides = []): Supplier
    {
        $term = PaymentTerm::firstOrCreate(
            ['term_code' => 'COD'],
            ['term_name' => 'Cash On Delivery', 'days' => 0, 'status' => 'ACTIVE']
        );

        return Supplier::create($overrides + [
            'source_type' => Supplier::SOURCE_EXTERNAL,
            'supplier_code' => $code,
            'supplier_name' => $name,
            'currency' => 'IDR',
            'payment_term_id' => $term->id,
            'status' => 'ACTIVE',
        ]);
    }

    private function configureAccurate(): void
    {
        Setting::put('accurate_api_token', 'test-token');
        Setting::put('accurate_signature_secret', 'test-secret');
        Setting::put('accurate_host', 'https://fake.accurate.test');
        Cache::put('accurate.host', 'https://fake.accurate.test', 3600);
    }
}
