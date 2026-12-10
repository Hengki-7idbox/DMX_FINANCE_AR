<?php

namespace Tests\Feature;

use App\Models\PaymentTerm;
use App\Models\Setting;
use App\Models\Supplier;
use App\Services\SupplierAccurateSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SupplierAccurateSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        PaymentTerm::create(['term_code' => 'COD', 'term_name' => 'COD', 'days' => 0, 'status' => 'ACTIVE']);
        PaymentTerm::create(['term_code' => 'NET15', 'term_name' => 'Net 15', 'days' => 15, 'status' => 'ACTIVE']);
        PaymentTerm::create(['term_code' => 'NET30', 'term_name' => 'Net 30', 'days' => 30, 'status' => 'ACTIVE']);
    }

    public function test_prepare_and_process_pull_vendor_details(): void
    {
        $this->configureAccurate();
        $this->fakeAccurate();

        $service = new SupplierAccurateSyncService();
        $prepared = $service->prepare();

        $this->assertSame(2, $prepared['total']);
        $this->assertSame(['[Semua Cabang]'], $prepared['branches']);

        $result = $service->processItems($prepared['items'], Supplier::SOURCE_EXTERNAL);

        $this->assertSame(2, $result['processed']);
        $this->assertSame(2, $result['created']);
        $this->assertSame(0, $result['failed']);

        $china = Supplier::where('supplier_code', 'V.CHINA-001')->firstOrFail();
        $this->assertSame(11, $china->accurate_id);
        $this->assertSame('external', $china->source_type);
        $this->assertSame('PT CHINA CONTOH', $china->supplier_name);
        $this->assertSame('CHINA', $china->category);
        $this->assertSame('Umum', $china->accurate_category);
        $this->assertSame('Importir', $china->supplier_type);
        $this->assertSame('[Semua Cabang]', $china->branch_name);
        $this->assertSame('210113', $china->payable_account);
        $this->assertSame('DIGUNGGUNG', $china->default_description);
        $this->assertSame('0123456789010000', $china->tax_number);
        $this->assertSame('3173012208770008', $china->id_card);
        $this->assertSame('PT CHINA', $china->tax_name);
        $this->assertSame('NPPKP-1', $china->nppkp);
        $this->assertSame('Jl. China No. 1', $china->address_line1);
        $this->assertSame('Jakarta', $china->city);
        $this->assertSame('DKI Jakarta', $china->state);
        $this->assertSame('12345', $china->zip_code);
        $this->assertSame('INDONESIA', $china->country);
        $this->assertSame('021-111', $china->phone);
        $this->assertSame('USD', $china->currency);
        $this->assertSame('NET14', $china->paymentTerm->term_code);
        $this->assertSame('1234.56', $china->balance);
        $this->assertTrue($china->use_bill_number);
        $this->assertFalse($china->default_inclusive_tax);
        $this->assertSame('ACTIVE', $china->status);

        $local = Supplier::where('supplier_code', 'V.LOKAL-002')->firstOrFail();
        $this->assertSame('CNY', $local->currency);
        $this->assertSame('COD', $local->paymentTerm->term_code);
        $this->assertSame('5000.00', $local->balance);
        $this->assertFalse($local->use_bill_number);
        $this->assertTrue($local->default_inclusive_tax);
        $this->assertSame('INACTIVE', $local->status);
    }

    public function test_sync_does_not_delete_vendors_missing_from_accurate(): void
    {
        $this->configureAccurate();
        $this->fakeAccurate();

        Supplier::create([
            'source_type' => Supplier::SOURCE_EXTERNAL,
            'supplier_code' => 'V.LAMA-999',
            'supplier_name' => 'VENDOR LAMA',
            'currency' => 'IDR',
            'payment_term_id' => PaymentTerm::first()->id,
            'status' => 'ACTIVE',
        ]);

        $service = new SupplierAccurateSyncService();
        $prepared = $service->prepare();
        $service->processItems($prepared['items'], Supplier::SOURCE_EXTERNAL);

        $this->assertDatabaseHas('suppliers', ['supplier_code' => 'V.LAMA-999']);
        $this->assertSame(3, Supplier::where('source_type', Supplier::SOURCE_EXTERNAL)->count());
    }

    public function test_prepare_requires_configured_token(): void
    {
        Setting::put('accurate_api_token', '');
        Setting::put('accurate_signature_secret', '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API Token');

        (new SupplierAccurateSyncService())->prepare();
    }

    private function configureAccurate(): void
    {
        Setting::put('accurate_api_token', 'test-token');
        Setting::put('accurate_signature_secret', 'test-secret');
        Setting::put('accurate_host', 'https://fake.accurate.test');
        Cache::put('accurate.host', 'https://fake.accurate.test', 3600);
    }

    private function fakeAccurate(): void
    {
        $details = [
            11 => [
                'id' => 11,
                'vendorNo' => 'V.CHINA-001',
                'name' => 'PT CHINA CONTOH',
                'vendorBranchName' => '[Semua Cabang]',
                'category' => ['name' => 'Umum'],
                'vendorTypeName' => 'Importir',
                'email' => 'china@example.com',
                'fax' => '021-222',
                'website' => 'https://china.example.com',
                'workPhone' => '021-111',
                'mobilePhone' => null,
                'contactInfoView' => 'PT CHINA CONTOH',
                'detailContact' => [],
                'npwpNo' => '01.234.567.8-901.000',
                'idCard' => '3173012208770008',
                'wpName' => 'PT CHINA',
                'pkpNo' => 'NPPKP-1',
                'wpNumber' => null,
                'billStreet' => 'Jl. China No. 1',
                'billCity' => 'Jakarta',
                'billProvince' => 'DKI Jakarta',
                'billZipCode' => '12345',
                'billCountry' => 'INDONESIA',
                'taxStreet' => 'Jl. Pajak China',
                'taxCity' => '',
                'taxProvince' => '',
                'taxZipCode' => '',
                'taxCountry' => '',
                'currency' => ['id' => 100, 'code' => 'USD'],
                'term' => ['name' => 'Net 14'],
                'balanceList' => [['currencyId' => 100, 'balance' => 1234.56]],
                'vendorPayableAccountList' => [['no' => '210113']],
                'defaultInvoiceDesc' => 'DIGUNGGUNG',
                'useBillNumber' => true,
                'defaultIncTax' => false,
                'suspended' => false,
                'notes' => null,
            ],
            12 => [
                'id' => 12,
                'vendorNo' => 'V.LOKAL-002',
                'name' => 'PT LOKAL CONTOH',
                'vendorBranchName' => '[Semua Cabang]',
                'category' => ['name' => 'Umum'],
                'vendorTypeName' => '',
                'email' => null,
                'fax' => null,
                'website' => null,
                'workPhone' => null,
                'mobilePhone' => '0812-000',
                'contactInfoView' => 'PT LOKAL CONTOH',
                'detailContact' => [],
                'npwpNo' => null,
                'idCard' => null,
                'wpName' => null,
                'pkpNo' => null,
                'wpNumber' => null,
                'billStreet' => 'Jl. Lokal No. 2',
                'billCity' => '',
                'billProvince' => '',
                'billZipCode' => '',
                'billCountry' => '',
                'taxStreet' => '',
                'taxCity' => '',
                'taxProvince' => '',
                'taxZipCode' => '',
                'taxCountry' => '',
                'currency' => ['id' => 101, 'code' => 'CNY'],
                'term' => ['name' => 'C.O.D'],
                'balanceList' => [['currencyId' => 101, 'balance' => 5000]],
                'vendorPayableAccountList' => [],
                'defaultInvoiceDesc' => null,
                'useBillNumber' => false,
                'defaultIncTax' => true,
                'suspended' => true,
                'notes' => 'Catatan lokal',
            ],
        ];

        Http::fake([
            'https://fake.accurate.test/accurate/api/vendor/list.do*' => Http::response([
                's' => true,
                'd' => [
                    ['id' => 11, 'name' => 'PT CHINA CONTOH', 'vendorBranchName' => '[Semua Cabang]'],
                    ['id' => 12, 'name' => 'PT LOKAL CONTOH', 'vendorBranchName' => '[Semua Cabang]'],
                ],
                'sp' => ['page' => 1, 'pageCount' => 1, 'rowCount' => 2],
            ], 200),
            'https://fake.accurate.test/accurate/api/vendor/detail.do*' => function ($request) use ($details) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $id = (int) ($query['id'] ?? 0);

                return Http::response([
                    's' => isset($details[$id]),
                    'd' => $details[$id] ?? [],
                ], 200);
            },
        ]);
    }
}
