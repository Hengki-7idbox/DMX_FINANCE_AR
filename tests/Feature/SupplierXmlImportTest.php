<?php

namespace Tests\Feature;

use App\Models\PaymentTerm;
use App\Models\Supplier;
use App\Services\SupplierXmlImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierXmlImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        PaymentTerm::create([
            'term_code' => 'COD',
            'term_name' => 'Cash On Delivery',
            'days' => 0,
            'status' => 'ACTIVE',
        ]);

        PaymentTerm::create([
            'term_code' => 'NET15',
            'term_name' => 'Net 15 Days',
            'days' => 15,
            'status' => 'ACTIVE',
        ]);

        PaymentTerm::create([
            'term_code' => 'NET30',
            'term_name' => 'Net 30 Days',
            'days' => 30,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_inspect_reports_total_branch_and_duplicates(): void
    {
        $path = $this->writeXml($this->xml(true));

        $meta = (new SupplierXmlImporter())->inspect($path);

        $this->assertSame(6, $meta['total']);
        $this->assertSame('538183507', $meta['branch_code']);
        $this->assertSame('1162', $meta['exim_id']);
        $this->assertContains('V.DOBEL-001', $meta['duplicate_codes']);

        unlink($path);
    }

    public function test_process_maps_vendor_fields_into_suppliers(): void
    {
        $path = $this->writeXml($this->xml());

        $result = (new SupplierXmlImporter())->process($path, Supplier::SOURCE_INTERNAL, 0, 50);

        $this->assertSame(4, $result['processed']);
        $this->assertSame(4, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(0, $result['unchanged']);
        $this->assertSame(0, $result['skipped']);

        $vendor = Supplier::where('supplier_code', 'V.LOKAL-001')->firstOrFail();

        $this->assertSame('internal', $vendor->source_type);
        $this->assertSame('PT. CONTOH LOKAL', $vendor->supplier_name);
        $this->assertSame('LOKAL', $vendor->category);
        $this->assertSame('4432606416290000', $vendor->tax_number);
        $this->assertSame('Jl. Contoh No. 1', $vendor->address_line1);
        $this->assertSame('Blok A', $vendor->address_line2);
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
        $this->assertTrue($vendor->default_inclusive_tax);
        $this->assertSame('ACTIVE', $vendor->status);
        $this->assertSame('Catatan vendor', $vendor->notes);

        $suspended = Supplier::where('supplier_code', 'V.KTP-001')->firstOrFail();
        $this->assertSame('INACTIVE', $suspended->status);
        $this->assertSame('3213224805840007', $suspended->tax_number);
        $this->assertSame('NEW ZEALAND', Supplier::where('supplier_code', 'V.NEW ZEALAND-001')->value('category'));

        unlink($path);
    }

    public function test_process_is_idempotent_and_updates_changed_rows(): void
    {
        $path = $this->writeXml($this->xml());
        $importer = new SupplierXmlImporter();

        $importer->process($path, Supplier::SOURCE_INTERNAL, 0, 50);

        $again = $importer->process($path, Supplier::SOURCE_INTERNAL, 0, 50);
        $this->assertSame(0, $again['created']);
        $this->assertSame(0, $again['updated']);
        $this->assertSame(4, $again['unchanged']);

        Supplier::where('supplier_code', 'V.LOKAL-001')->update(['supplier_name' => 'NAMA LAMA']);

        $changed = (new SupplierXmlImporter())->process($path, Supplier::SOURCE_INTERNAL, 0, 50);
        $this->assertSame(1, $changed['updated']);
        $this->assertSame(3, $changed['unchanged']);
        $this->assertSame(
            'PT. CONTOH LOKAL',
            Supplier::where('supplier_code', 'V.LOKAL-001')->value('supplier_name')
        );

        unlink($path);
    }

    public function test_same_code_can_exist_in_both_tabs(): void
    {
        $path = $this->writeXml($this->xml());
        $importer = new SupplierXmlImporter();

        $importer->process($path, Supplier::SOURCE_INTERNAL, 0, 50);
        $external = $importer->process($path, Supplier::SOURCE_EXTERNAL, 0, 50);

        $this->assertSame(4, $external['created']);
        $this->assertSame(2, Supplier::where('supplier_code', 'V.LOKAL-001')->count());

        unlink($path);
    }

    private function writeXml(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'vendorxml');
        file_put_contents($path, $contents);

        return $path;
    }

    private function xml(bool $withDuplicate = false): string
    {
        $base = <<<'XML'
<?xml version="1.0"?>
<NMEXML EximID="1162" BranchCode="538183507"><TRANSACTIONS>
<VENDOR operation="Add"><PERSONNO>V.LOKAL-001</PERSONNO><BALANCE>1250000.50</BALANCE><NAME>PT. CONTOH LOKAL</NAME><ADDRESSLINE1>Jl. Contoh No. 1</ADDRESSLINE1><ADDRESSLINE2>Blok A</ADDRESSLINE2><CITY>Jakarta</CITY><STATEPROV>DKI Jakarta</STATEPROV><ZIPCODE>12345</ZIPCODE><COUNTRY>INDONESIA</COUNTRY><PHONE>021-123456</PHONE><CONTACT>Budi</CONTACT><FAX>021-654321</FAX><EMAIL>budi@example.com</EMAIL><WEBPAGE>https://example.com</WEBPAGE><SUSPENDED>0</SUSPENDED><DEFAULTINCLUSIVETAX>1</DEFAULTINCLUSIVETAX><TAX1EXEMPTIONNO>44.326.064.1-629.000</TAX1EXEMPTIONNO><TAX2EXEMPTIONNO/><CURRENCYID>USD</CURRENCYID><TERMSID>Net 14</TERMSID><NOTES>Catatan vendor</NOTES></VENDOR>
<VENDOR operation="Add"><PERSONNO>V.KTP-001</PERSONNO><BALANCE>0</BALANCE><NAME>KTP FALLBACK</NAME><SUSPENDED>1</SUSPENDED><DEFAULTINCLUSIVETAX>0</DEFAULTINCLUSIVETAX><TAX1EXEMPTIONNO>0000000000000000</TAX1EXEMPTIONNO><TAX2EXEMPTIONNO>3213224805840007</TAX2EXEMPTIONNO><CURRENCYID>IDR</CURRENCYID><TERMSID>C.O.D</TERMSID></VENDOR>
<VENDOR operation="Add"><PERSONNO>V.NEW ZEALAND-001</PERSONNO><BALANCE>0</BALANCE><NAME>KIWI SUPPLIER</NAME><SUSPENDED>0</SUSPENDED><DEFAULTINCLUSIVETAX>0</DEFAULTINCLUSIVETAX><TAX1EXEMPTIONNO/><TAX2EXEMPTIONNO/><CURRENCYID>NZD</CURRENCYID><TERMSID>Net 30</TERMSID></VENDOR>
<VENDOR operation="Add"><PERSONNO>V.JASA-001</PERSONNO><BALANCE>0</BALANCE><NAME>PT. JASA CONTOH</NAME><SUSPENDED>0</SUSPENDED><DEFAULTINCLUSIVETAX>0</DEFAULTINCLUSIVETAX><TAX1EXEMPTIONNO/><TAX2EXEMPTIONNO/><CURRENCYID>IDR</CURRENCYID><TERMSID>Net 7</TERMSID></VENDOR>
</TRANSACTIONS></NMEXML>
XML;

        if (! $withDuplicate) {
            return $base;
        }

        $duplicate = '<VENDOR operation="Add"><PERSONNO>V.DOBEL-001</PERSONNO><BALANCE>0</BALANCE><NAME>DOBEL</NAME><SUSPENDED>0</SUSPENDED><DEFAULTINCLUSIVETAX>0</DEFAULTINCLUSIVETAX><TAX1EXEMPTIONNO/><TAX2EXEMPTIONNO/><CURRENCYID>IDR</CURRENCYID><TERMSID>C.O.D</TERMSID></VENDOR>';

        return str_replace('</TRANSACTIONS>', $duplicate . $duplicate . '</TRANSACTIONS>', $base);
    }
}
