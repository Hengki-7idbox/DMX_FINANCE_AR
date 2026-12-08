<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PaymentTerm;
use App\Services\CustomerXmlImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerXmlImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CustomerGroup::create([
            'group_code' => 'GRP-001',
            'group_name' => 'Distributor',
            'status' => 'ACTIVE',
        ]);

        PaymentTerm::create([
            'term_code' => 'COD',
            'term_name' => 'Cash On Delivery',
            'days' => 0,
            'status' => 'ACTIVE',
        ]);

        PaymentTerm::create([
            'term_code' => 'NET15',
            'term_name' => 'Net 15',
            'days' => 15,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_normalize_tin_handles_formats(): void
    {
        $this->assertNull(CustomerXmlImporter::normalizeTin('0000000000000000')['tax_number']);
        $this->assertNull(CustomerXmlImporter::normalizeTin('')['tax_number']);

        $this->assertSame(
            '4432606416290000',
            CustomerXmlImporter::normalizeTin('44.326.064.1-629.000', 'JOE-024-NPWP-T')['tax_number']
        );

        $this->assertSame(
            '0964195945033000',
            CustomerXmlImporter::normalizeTin('09641959450330000000', 'SBY-NPWP-065')['tax_number']
        );

        $this->assertSame(
            '0182142050540000',
            CustomerXmlImporter::normalizeTin('01.821.420.5-054.000', 'ADE V-022-T')['tax_number']
        );

        $result = CustomerXmlImporter::normalizeTin('952993111736000', 'SBY-KTP-319');
        $this->assertSame('invalid', $result['status']);
        $this->assertSame('952993111736000', $result['tax_number']);
    }

    public function test_process_counts_created_updated_and_unchanged(): void
    {
        Customer::create([
            'source_type' => Customer::SOURCE_INTERNAL,
            'customer_code' => 'TEST-SAMA',
            'customer_name' => 'SAMA',
            'customer_group_id' => CustomerGroup::first()->id,
            'customer_type' => 'DISTRIBUTOR',
            'tax_number' => null,
            'address' => 'Jl Lama',
            'city' => null,
            'phone' => null,
            'email' => null,
            'payment_term_id' => PaymentTerm::where('term_code', 'COD')->first()->id,
            'credit_limit' => 0,
            'status' => 'ACTIVE',
            'notes' => 'Catatan lama',
        ]);

        Customer::create([
            'source_type' => Customer::SOURCE_INTERNAL,
            'customer_code' => 'TEST-UBAH',
            'customer_name' => 'NAMA LAMA',
            'customer_group_id' => CustomerGroup::first()->id,
            'customer_type' => 'CORPORATE',
            'tax_number' => null,
            'address' => null,
            'city' => null,
            'phone' => null,
            'email' => null,
            'payment_term_id' => PaymentTerm::where('term_code', 'COD')->first()->id,
            'credit_limit' => 0,
            'status' => 'ACTIVE',
            'notes' => null,
        ]);

        $path = tempnam(sys_get_temp_dir(), 'custxml');
        file_put_contents($path, $this->xml());

        $result = (new CustomerXmlImporter())->process($path, Customer::SOURCE_INTERNAL, 0, 10);

        $this->assertSame(4, $result['processed']);
        $this->assertSame(2, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, $result['unchanged']);
        $this->assertSame(0, $result['skipped']);

        $this->assertDatabaseHas('customers', [
            'customer_code' => 'TEST-BARU',
            'source_type' => 'internal',
            'customer_name' => 'BARU',
            'customer_type' => 'DISTRIBUTOR',
            'tax_number' => '4432606416290000',
            'status' => 'ACTIVE',
        ]);

        $this->assertDatabaseHas('customers', [
            'customer_code' => 'TEST-KTP',
            'tax_number' => '3213224805840007',
            'customer_type' => 'RETAIL',
        ]);

        $this->assertSame('NAMA BARU', Customer::where('customer_code', 'TEST-UBAH')->value('customer_name'));
        $this->assertSame('SAMA', Customer::where('customer_code', 'TEST-SAMA')->value('customer_name'));

        // Import kedua tidak boleh mengubah apa pun.
        $again = (new CustomerXmlImporter())->process($path, Customer::SOURCE_INTERNAL, 0, 10);
        $this->assertSame(0, $again['created']);
        $this->assertSame(0, $again['updated']);
        $this->assertSame(4, $again['unchanged']);

        unlink($path);
    }

    private function xml(): string
    {
        return <<<'XML'
<?xml version="1.0"?>
<NMEXML EximID="1" BranchCode="538183507"><TRANSACTIONS>
<CUSTOMER operation="Add"><PERSONNO>TEST-BARU</PERSONNO><NAME>BARU</NAME><ADDRESSLINE1>Jl Baru</ADDRESSLINE1><ADDRESSLINE2>Blok A</ADDRESSLINE2><CITY>Jakarta</CITY><PHONE>0812</PHONE><EMAIL>baru@example.com</EMAIL><SUSPENDED>0</SUSPENDED><TAX1EXEMPTIONNO>44.326.064.1-629.000</TAX1EXEMPTIONNO><TERMSID>Net 14</TERMSID><CUSTOMERTYPEID>FRUIT</CUSTOMERTYPEID><CREDITLIMIT>1000000</CREDITLIMIT><CONTACT>Budi</CONTACT></CUSTOMER>
<CUSTOMER operation="Add"><PERSONNO>TEST-SAMA</PERSONNO><NAME>SAMA</NAME><ADDRESSLINE1>Jl Lama</ADDRESSLINE1><SUSPENDED>0</SUSPENDED><TAX1EXEMPTIONNO></TAX1EXEMPTIONNO><TERMSID>C.O.D</TERMSID><CUSTOMERTYPEID>FRUIT</CUSTOMERTYPEID><CREDITLIMIT>0</CREDITLIMIT><CONTACT>Catatan lama</CONTACT></CUSTOMER>
<CUSTOMER operation="Add"><PERSONNO>TEST-UBAH</PERSONNO><NAME>NAMA BARU</NAME><SUSPENDED>0</SUSPENDED><TAX1EXEMPTIONNO></TAX1EXEMPTIONNO><TERMSID>C.O.D</TERMSID><CUSTOMERTYPEID>FRUIT</CUSTOMERTYPEID><CREDITLIMIT>0</CREDITLIMIT></CUSTOMER>
<CUSTOMER operation="Add"><PERSONNO>TEST-KTP</PERSONNO><NAME>KTP FALLBACK</NAME><SUSPENDED>0</SUSPENDED><TAX1EXEMPTIONNO>0000000000000000</TAX1EXEMPTIONNO><TAX2EXEMPTIONNO>3213224805840007</TAX2EXEMPTIONNO><TERMSID>C.O.D</TERMSID><CUSTOMERTYPEID>TOKO - TOKO</CUSTOMERTYPEID><CREDITLIMIT>0</CREDITLIMIT></CUSTOMER>
</TRANSACTIONS></NMEXML>
XML;
    }
}
