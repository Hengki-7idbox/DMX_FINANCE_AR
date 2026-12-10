<?php

namespace Tests\Feature;

use App\Models\PaymentTerm;
use App\Models\Supplier;
use App\Services\SupplierExcelImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Tests\TestCase;

class SupplierExcelImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        PaymentTerm::create(['term_code' => 'COD', 'term_name' => 'COD', 'days' => 0, 'status' => 'ACTIVE']);
        PaymentTerm::create(['term_code' => 'NET15', 'term_name' => 'Net 15', 'days' => 15, 'status' => 'ACTIVE']);
        PaymentTerm::create(['term_code' => 'NET30', 'term_name' => 'Net 30', 'days' => 30, 'status' => 'ACTIVE']);
    }

    public function test_prepare_reads_daftar_pemasok_by_header_name(): void
    {
        $path = $this->writeWorkbook($this->headers(), $this->rows());

        $prepared = (new SupplierExcelImporter())->prepare($path);

        $this->assertSame('Daftar Pemasok', $prepared['sheet']);
        $this->assertSame(2, $prepared['total']);
        $this->assertContains('Saldo awal', $prepared['headers']);

        @unlink($path);
    }

    public function test_process_maps_excel_columns_to_suppliers(): void
    {
        $path = $this->writeWorkbook($this->headers(), $this->rows());

        $result = (new SupplierExcelImporter())->processRows(
            (new SupplierExcelImporter())->prepare($path)['rows'],
            Supplier::SOURCE_INTERNAL
        );

        $this->assertSame(2, $result['created']);
        $this->assertSame(0, $result['skipped']);

        $vendor = Supplier::where('supplier_code', 'V.LOKAL-001')->firstOrFail();

        $this->assertSame('PT. CONTOH LOKAL', $vendor->supplier_name);
        $this->assertSame('LOKAL', $vendor->category);
        $this->assertSame('Umum', $vendor->accurate_category);
        $this->assertSame('Importir', $vendor->supplier_type);
        $this->assertSame('[Semua Cabang]', $vendor->branch_name);
        $this->assertSame('210113', $vendor->payable_account);
        $this->assertSame('DIGUNGGUNG', $vendor->default_description);
        $this->assertSame('0123456789010000', $vendor->tax_number);
        $this->assertSame('3173012208770008', $vendor->id_card);
        $this->assertSame('PT CONTOH', $vendor->tax_name);
        $this->assertSame('01.234.567.8-901.000', $vendor->nppkp);
        $this->assertSame('Jl. Contoh No. 1', $vendor->address_line1);
        $this->assertSame('Jakarta', $vendor->city);
        $this->assertSame('DKI Jakarta', $vendor->state);
        $this->assertSame('12345', $vendor->zip_code);
        $this->assertSame('INDONESIA', $vendor->country);
        $this->assertSame('021-123456', $vendor->phone);
        $this->assertSame('Budi', $vendor->contact);
        $this->assertSame('021-654321', $vendor->fax);
        $this->assertSame('budi@example.com', $vendor->email);
        $this->assertSame('https://example.com', $vendor->website);
        $this->assertSame('USD', $vendor->currency);
        $this->assertSame('NET14', $vendor->paymentTerm->term_code);
        $this->assertSame('1250000.50', $vendor->balance);
        $this->assertSame('2025-12-31', $vendor->balance_date->format('Y-m-d'));
        $this->assertFalse($vendor->use_bill_number);
        $this->assertTrue($vendor->default_inclusive_tax);
        $this->assertSame('Catatan vendor', $vendor->notes);
        $this->assertSame('ACTIVE', $vendor->status);

        $second = Supplier::where('supplier_code', 'V.UJI-002')->firstOrFail();
        $this->assertSame('VENDOR & UJI DUA', $second->supplier_name);
        $this->assertSame('CNY', $second->currency);
        $this->assertSame('NET7', $second->paymentTerm->term_code);
    }

    public function test_process_is_idempotent_and_separates_tabs(): void
    {
        $path = $this->writeWorkbook($this->headers(), $this->rows());
        $importer = new SupplierExcelImporter();
        $rows = $importer->prepare($path)['rows'];

        $importer->processRows($rows, Supplier::SOURCE_INTERNAL);
        $again = $importer->processRows($rows, Supplier::SOURCE_INTERNAL);

        $this->assertSame(0, $again['created']);
        $this->assertSame(0, $again['updated']);
        $this->assertSame(2, $again['unchanged']);

        $external = $importer->processRows($rows, Supplier::SOURCE_EXTERNAL);
        $this->assertSame(2, $external['created']);
        $this->assertSame(2, Supplier::where('supplier_code', 'V.LOKAL-001')->count());

        @unlink($path);
    }

    public function test_currency_legacy_values_are_normalized(): void
    {
        $path = $this->writeWorkbook($this->headers(), $this->rows());

        (new SupplierExcelImporter())->processRows(
            (new SupplierExcelImporter())->prepare($path)['rows'],
            Supplier::SOURCE_INTERNAL
        );

        $this->assertSame('CNY', Supplier::where('supplier_code', 'V.UJI-002')->value('currency'));

        @unlink($path);
    }

    public function test_missing_required_header_throws(): void
    {
        $path = $this->writeWorkbook(['Nama', 'Kategori'], [['TANPA KODE', 'Umum']]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ID Pemasok');

        try {
            (new SupplierExcelImporter())->prepare($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return array<int,string>
     */
    private function headers(): array
    {
        return [
            'No.', 'Kategori', 'ID Pemasok', 'Nama', 'Kontak', 'No. Telp. Bisnis', 'Handphone',
            'Email', 'Faximili', 'Website', 'Mata Uang Utama', 'Syarat Pembayaran', 'Alamat Pembayaran',
            'Kota', 'Provinsi', 'Negara', 'Kode Pos', 'Dipakai di Cabang', 'Catatan', 'Default Deskripsi',
            'Akun Utang', 'Default Faktur sudah termasuk Pajak', 'NPWP', 'NIK', 'Nama Wajib Pajak',
            'NPPKP', 'Alamat Pajak', 'Saldo awal', 'Saldo awal per tanggal', 'Tipe Pemasok',
            'vendor_import.vendor.use_bill_number',
        ];
    }

    /**
     * @return array<int,array<int,string>>
     */
    private function rows(): array
    {
        return [
            [
                '1', 'Umum', 'V.LOKAL-001', 'PT. CONTOH LOKAL', 'Budi', '021-123456', '',
                'budi@example.com', '021-654321', 'https://example.com', 'USD', 'net 14',
                'Jl. Contoh No. 1', 'Jakarta', 'DKI Jakarta', 'INDONESIA', '12345', '[Semua Cabang]',
                'Catatan vendor', 'DIGUNGGUNG', '210113', 'Ya', '01.234.567.8-901.000',
                '3173012208770008', 'PT CONTOH', '01.234.567.8-901.000', 'Jl. Pajak No. 2',
                '1.250.000,50', '31/12/2025', 'Importir', 'Tidak',
            ],
            [
                '2', 'Umum', 'V.UJI-002', 'VENDOR &amp; UJI DUA', '', '021-999', '',
                '', '', '', 'CNY', 'net 7', 'Jl. Kedua', '', '', '', '', '[Semua Cabang]',
                '', '', '', '', '', '', '', '', '', '', '', '', '',
            ],
        ];
    }

    /**
     * @param  array<int,string>  $headers
     * @param  array<int,array<int,string>>  $rows
     */
    private function writeWorkbook(array $headers, array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Daftar Pemasok');
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray($rows, null, 'A2');

        $path = tempnam(sys_get_temp_dir(), 'vendorxlsx') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }
}
