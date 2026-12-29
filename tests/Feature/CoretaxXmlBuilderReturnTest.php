<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DetailSale;
use App\Models\DetailSaleItem;
use App\Models\MappingProduct;
use App\Models\MappingUnit;
use App\Models\PaymentTerm;
use App\Models\SalesReturn;
use App\Services\CoretaxXmlBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoretaxXmlBuilderReturnTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $group = CustomerGroup::create([
            'group_code' => 'GRP-TEST',
            'group_name' => 'Test',
            'status' => 'ACTIVE',
        ]);

        $term = PaymentTerm::create([
            'term_code' => 'COD',
            'term_name' => 'Cash On Delivery',
            'days' => 0,
            'status' => 'ACTIVE',
        ]);

        Customer::create([
            'source_type' => Customer::SOURCE_INTERNAL,
            'customer_code' => 'PUR V-043-T',
            'customer_name' => 'PT. MITRA BELANJA ANDA/GREEN LAKE',
            'customer_group_id' => $group->id,
            'payment_term_id' => $term->id,
            'tax_number' => '0964195945033000',
            'address' => 'Jakarta',
        ]);

        MappingProduct::create([
            'kode_item_internal' => 'KR001.1',
            'kode_item_external' => 'BP018-3',
            'code_coretax' => '081000',
            'nama_item_internal' => 'Strawberry Korea',
            'nama_item_external' => 'Strawberry Korea Fresh 250GR*8PACK',
        ]);

        MappingUnit::create([
            'unit_internal' => 'Crt',
            'unit_coretax' => 'UM.0022',
        ]);
    }

    private function makeDoc(array $header = [], array $items = []): DetailSale
    {
        $doc = $header['doc_number'] ?? 'DMXB26120630';

        $detail = DetailSale::create(array_merge([
            'source_type' => DetailSale::SOURCE_INTERNAL,
            'doc_number' => $doc,
            'customer_code' => 'PUR V-043-T',
            'customer_name' => 'PT. MITRA BELANJA ANDA/GREEN LAKE',
            'transaction_date' => '2026-12-16',
            'description' => '',
            'invoice_amount' => 6750000,
            'amount' => 6750000,
            'tax_base' => 0,
            'discount' => 0,
            'return_amount' => 0,
            'owing' => 6750000,
            'payment_amount' => 0,
            'calculate_field' => 6750000,
        ], $header));

        foreach ($items as $item) {
            DetailSaleItem::create(array_merge([
                'source_type' => DetailSaleItem::SOURCE_INTERNAL,
                'doc_number' => $doc,
                'customer_code' => $detail->customer_code,
                'customer_name' => $detail->customer_name,
                'transaction_date' => $detail->transaction_date,
                'item_no' => 'KR001.1',
                'item_description' => 'Strawberry Korea',
                'unit_price' => 1350000,
                'qty' => 5,
                'unit' => 'Crt',
                'amount' => 6750000,
                'discount' => 0,
            ], $item));
        }

        return $detail;
    }

    public function test_retur_dua_baris_tidak_dihitung_ganda_ke_semua_baris_invoice(): void
    {
        $header = $this->makeDoc([
            'return_amount' => 1350000,
            'owing' => 5400000,
            'calculate_field' => 5400000,
        ], [
            ['unit_price' => 1350000, 'qty' => 5, 'amount' => 6750000],
            ['unit_price' => 0, 'qty' => 5, 'amount' => 0],
        ]);

        SalesReturn::create([
            'customer_code' => $header->customer_code,
            'customer_name' => $header->customer_name,
            'invoice_no' => $header->doc_number,
            'return_no' => 'SR/2612/0218',
            'return_date' => '2026-12-16',
            'item_no' => 'KR001.1',
            'item_description' => 'Strawberry Korea',
            'unit_price' => 0,
            'quantity' => -1,
            'unit' => 'Crt',
            'amount' => 0,
        ]);

        SalesReturn::create([
            'customer_code' => $header->customer_code,
            'customer_name' => $header->customer_name,
            'invoice_no' => $header->doc_number,
            'return_no' => 'SR/2612/0218',
            'return_date' => '2026-12-16',
            'item_no' => 'KR001.1',
            'item_description' => 'Strawberry Korea',
            'unit_price' => 1350000,
            'quantity' => -1,
            'unit' => 'Crt',
            'amount' => -1350000,
        ]);

        $result = (new CoretaxXmlBuilder())->build(['DMXB26120630'], DetailSale::SOURCE_INTERNAL);

        $this->assertSame(1, $result['count']);
        $this->assertSame([], $result['skipped']);

        $xml = simplexml_load_string($result['xml']);
        $items = $xml->ListOfTaxInvoice->TaxInvoice->ListOfGoodService->GoodService;

        $this->assertCount(2, $items);
        $this->assertSame('4', (string) $items[0]->Qty);
        $this->assertSame('5400000', (string) $items[0]->TaxBase);
        $this->assertSame('4950000', (string) $items[0]->OtherTaxBase);
        $this->assertSame('594000', (string) $items[0]->VAT);
        $this->assertSame('4', (string) $items[1]->Qty);
        $this->assertSame('0', (string) $items[1]->TaxBase);
    }

    public function test_beberapa_retur_untuk_satu_baris_invoice_tetap_dijumlahkan(): void
    {
        $header = $this->makeDoc([
            'return_amount' => 2700000,
            'owing' => 4050000,
            'calculate_field' => 4050000,
        ], [
            ['unit_price' => 1350000, 'qty' => 5, 'amount' => 6750000],
        ]);

        foreach ([1, 2] as $_) {
            SalesReturn::create([
                'customer_code' => $header->customer_code,
                'customer_name' => $header->customer_name,
                'invoice_no' => $header->doc_number,
                'return_no' => 'SR/2612/0999',
                'return_date' => '2026-12-16',
                'item_no' => 'KR001.1',
                'item_description' => 'Strawberry Korea',
                'unit_price' => 1350000,
                'quantity' => -1,
                'unit' => 'Crt',
                'amount' => -1350000,
            ]);
        }

        $result = (new CoretaxXmlBuilder())->build(['DMXB26120630'], DetailSale::SOURCE_INTERNAL);

        $this->assertSame(1, $result['count']);

        $xml = simplexml_load_string($result['xml']);
        $items = $xml->ListOfTaxInvoice->TaxInvoice->ListOfGoodService->GoodService;

        $this->assertCount(1, $items);
        $this->assertSame('3', (string) $items[0]->Qty);
        $this->assertSame('4050000', (string) $items[0]->TaxBase);
    }

    public function test_baris_yang_seluruh_qty_nya_diretur_tidak_diexport(): void
    {
        $header = $this->makeDoc([
            'invoice_amount' => 2700000,
            'amount' => 2700000,
            'return_amount' => 2700000,
            'owing' => 0,
            'calculate_field' => 0,
        ], [
            ['unit_price' => 1350000, 'qty' => 2, 'amount' => 2700000],
        ]);

        SalesReturn::create([
            'customer_code' => $header->customer_code,
            'customer_name' => $header->customer_name,
            'invoice_no' => $header->doc_number,
            'return_no' => 'SR/2612/0999',
            'return_date' => '2026-12-16',
            'item_no' => 'KR001.1',
            'item_description' => 'Strawberry Korea',
            'unit_price' => 1350000,
            'quantity' => -2,
            'unit' => 'Crt',
            'amount' => -2700000,
        ]);

        $result = (new CoretaxXmlBuilder())->build(['DMXB26120630'], DetailSale::SOURCE_INTERNAL);

        $this->assertSame(0, $result['count']);
        $this->assertStringContainsString('tidak punya sisa qty setelah retur', implode(' ', $result['skipped']));
    }
}
