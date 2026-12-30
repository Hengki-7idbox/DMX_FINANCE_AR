<?php

namespace Tests\Feature;

use App\Models\MappingProduct;
use App\Models\SpecialMorowaliInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SpecialMorowaliTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsSuperAdmin(): User
    {
        $role = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        $this->actingAs($user);

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'invoice_no' => 'DMXS26120001',
            'invoice_date' => '2026-12-26',
            'po_number' => 'SGM-M-26668-26001',
            'buyer_id_type' => 'TIN',
            'buyer_tin' => '0626213755833000',
            'buyer_name' => 'SINAR GUNUNG MOROWALI',
            'buyer_address' => 'DESA LABOTA, BAHODOPI, KAB. MOROWALI',
            'buyer_nitku' => '',
            'buyer_email' => '',
            'seller_name' => 'PT. DMX TRADING INDONESIA',
            'seller_address' => 'JL AGUNG BARAT I BLOK A/3 NO.19',
            'seller_tin' => '0029327129041000',
            'seller_nitku' => '0029327129041000000000',
            'trx_code' => '08',
            'tax_status_code' => '00',
            'vat_rate' => 12,
            'down_payment' => 0,
            'facility_note' => 'PPN Dibebaskan berdasarkan PP Nomor 49 Tahun 2022',
            'signer_name' => 'YANG XIAO QIANG',
            'signer_city' => 'KOTA ADM. JAKARTA UTARA',
            'bank_name' => 'BCA KCP PLUIT RAYA',
            'bank_account_name' => 'PT DMX TRADING INDONESIA',
            'bank_account_no' => '3863015738',
            'items' => [
                [
                    'mapping_product_id' => null,
                    'item_code' => '000000',
                    'item_name' => 'Mooncake Red Bean',
                    'unit_label' => 'Piece',
                    'unit_core_tax' => 'UM.0021',
                    'qty' => 10,
                    'unit_price' => 100000,
                    'discount' => 0,
                    'ppnbm_rate' => 0,
                ],
                [
                    'mapping_product_id' => null,
                    'item_code' => '080500',
                    'item_name' => 'Mooncake Mung Bean',
                    'unit_label' => 'Piece',
                    'unit_core_tax' => 'UM.0021',
                    'qty' => 2,
                    'unit_price' => 50000,
                    'discount' => 10000,
                    'ppnbm_rate' => 0,
                ],
            ],
        ], $overrides);
    }

    private function createApprovedInvoice(array $overrides = []): SpecialMorowaliInvoice
    {
        $this->post(route('tax.special-morowali.store'), $this->payload($overrides))
            ->assertRedirect();

        $invoice = SpecialMorowaliInvoice::query()->orderByDesc('id')->firstOrFail();
        $this->post(route('tax.special-morowali.approve', $invoice))->assertRedirect();

        return $invoice->fresh('items');
    }

    public function test_create_draft_with_custom_product_fields_and_totals(): void
    {
        $this->actingAsSuperAdmin();

        $product = MappingProduct::create([
            'kode_item_internal' => 'PRD-001',
            'kode_item_external' => 'EXT-001',
            'code_coretax' => '080500',
            'nama_item_internal' => 'Mooncake Mung Bean',
            'nama_item_external' => 'Mooncake Mung Bean External',
        ]);

        $payload = $this->payload();
        $payload['items'][0]['mapping_product_id'] = $product->id;
        $payload['items'][0]['item_code'] = '080500';
        $payload['items'][0]['item_name'] = 'Nama Custom Setelah Pilih Produk';
        $payload['items'][0]['unit_price'] = 123456;

        $this->post(route('tax.special-morowali.store'), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $invoice = SpecialMorowaliInvoice::query()->firstOrFail();
        $this->assertSame('draft', $invoice->status);
        $this->assertSame($product->id, $invoice->items->first()->mapping_product_id);
        $this->assertSame('Nama Custom Setelah Pilih Produk', $invoice->items->first()->item_name);

        // Item 1: 10 x 123.456 = 1.234.560; item 2: 2 x 50.000 - 10.000 = 90.000
        $selling = 1234560 + 100000;
        $discount = 10000;
        $net = $selling - $discount;
        $dpp = round($net * 11 / 12, 2);
        $vat = round($dpp * 12 / 100, 2);

        $this->assertEqualsWithDelta($selling, (float) $invoice->selling_total, 0.01);
        $this->assertEqualsWithDelta($discount, (float) $invoice->discount_total, 0.01);
        $this->assertEqualsWithDelta($dpp, (float) $invoice->dpp, 0.01);
        $this->assertEqualsWithDelta($vat, (float) $invoice->vat, 0.01);
        $this->assertEqualsWithDelta($selling - $discount + $vat, (float) $invoice->grand_total, 0.01);
    }

    public function test_approve_requires_complete_data_then_locks_invoice(): void
    {
        $this->actingAsSuperAdmin();

        $this->post(route('tax.special-morowali.store'), $this->payload([
            'buyer_tin' => '123',
            'buyer_name' => '',
            'items' => [[
                'item_code' => '12',
                'item_name' => 'Barang',
                'unit_core_tax' => '',
                'qty' => 1,
                'unit_price' => 1000,
                'discount' => 0,
                'ppnbm_rate' => 0,
            ]],
        ]))->assertRedirect();

        $invoice = SpecialMorowaliInvoice::query()->firstOrFail();
        $this->post(route('tax.special-morowali.approve', $invoice))
            ->assertRedirect()
            ->assertSessionHasErrors('approval');

        $this->assertSame('draft', $invoice->fresh()->status);

        $this->put(route('tax.special-morowali.update', $invoice), $this->payload([
            'invoice_no' => $invoice->invoice_no,
        ]))->assertRedirect();

        $this->post(route('tax.special-morowali.approve', $invoice))
            ->assertRedirect()
            ->assertSessionHas('success');

        $approved = $invoice->fresh();
        $this->assertSame('approved', $approved->status);
        $this->assertNotNull($approved->approved_at);
        $this->assertNotNull($approved->approved_by);

        // Update saat approved harus ditolak.
        $this->put(route('tax.special-morowali.update', $invoice), $this->payload([
            'invoice_no' => $invoice->invoice_no,
            'buyer_name' => 'DIUBAH',
        ]))->assertRedirect()->assertSessionHas('error');
        $this->assertSame('SINAR GUNUNG MOROWALI', $invoice->fresh()->buyer_name);

        // Buka kembali ke draft.
        $this->post(route('tax.special-morowali.reopen', $invoice))->assertRedirect();
        $this->assertSame('draft', $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->approved_at);
    }

    public function test_single_xml_available_for_draft_and_approved(): void
    {
        $this->actingAsSuperAdmin();

        $this->post(route('tax.special-morowali.store'), $this->payload())->assertRedirect();
        $invoice = SpecialMorowaliInvoice::query()->firstOrFail();

        $draftResponse = $this->get(route('tax.special-morowali.xml', $invoice));
        $draftResponse->assertOk();
        $draftResponse->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->assertStringContainsString('<TaxInvoiceBulk', $draftResponse->getContent());
        $this->assertStringContainsString('<RefDesc>DMXS26120001 (SGM-M-26668-26001)</RefDesc>', $draftResponse->getContent());

        $this->post(route('tax.special-morowali.approve', $invoice))->assertRedirect();

        $response = $this->get(route('tax.special-morowali.xml', $invoice));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = $response->getContent();
        $this->assertStringContainsString('<TaxInvoiceBulk', $xml);
        $this->assertStringContainsString('<TIN>0029327129041000</TIN>', $xml);
        $this->assertStringContainsString('<RefDesc>DMXS26120001 (SGM-M-26668-26001)</RefDesc>', $xml);
        $this->assertStringContainsString('<TrxCode>08</TrxCode>', $xml);
        $this->assertStringContainsString('<BuyerTin>0626213755833000</BuyerTin>', $xml);
        $this->assertStringContainsString('<BuyerName>SINAR GUNUNG MOROWALI</BuyerName>', $xml);
        $this->assertStringContainsString('<Code>080500</Code>', $xml);
        $this->assertStringContainsString('<Unit>UM.0021</Unit>', $xml);
        $this->assertStringContainsString('<TotalDiscount>10000</TotalDiscount>', $xml);
        $this->assertStringContainsString('<TaxBase>90000</TaxBase>', $xml);
        $this->assertStringContainsString('<OtherTaxBase>82500</OtherTaxBase>', $xml);
        $this->assertStringContainsString('<VAT>9900</VAT>', $xml);

        $simple = simplexml_load_string($xml);
        $this->assertNotFalse($simple);
        $this->assertCount(1, $simple->ListOfTaxInvoice->TaxInvoice);
        $this->assertCount(2, $simple->ListOfTaxInvoice->TaxInvoice[0]->ListOfGoodService->GoodService);
    }

    public function test_ref_desc_without_po_only_contains_invoice_no(): void
    {
        $this->actingAsSuperAdmin();

        $this->post(route('tax.special-morowali.store'), $this->payload([
            'invoice_no' => 'DMXS26120009',
            'po_number' => '',
        ]))->assertRedirect();

        $invoice = SpecialMorowaliInvoice::query()->where('invoice_no', 'DMXS26120009')->firstOrFail();
        $response = $this->get(route('tax.special-morowali.xml', $invoice));
        $response->assertOk();

        $xml = $response->getContent();
        $this->assertStringContainsString('<RefDesc>DMXS26120009</RefDesc>', $xml);
        $this->assertStringNotContainsString('<RefDesc>DMXS26120009 ()</RefDesc>', $xml);
    }

    public function test_bulk_xml_includes_draft_and_approved_invoices(): void
    {
        $this->actingAsSuperAdmin();

        $approvedA = $this->createApprovedInvoice(['invoice_no' => 'DMXS26120001']);
        $approvedB = $this->createApprovedInvoice(['invoice_no' => 'DMXS26120002']);

        $this->post(route('tax.special-morowali.store'), $this->payload(['invoice_no' => 'DMXS26120003']))->assertRedirect();
        $draft = SpecialMorowaliInvoice::query()->where('invoice_no', 'DMXS26120003')->firstOrFail();

        $response = $this->post(route('tax.special-morowali.bulk-xml'), [
            'ids' => [$approvedA->id, $approvedB->id, $draft->id],
        ]);
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = $response->getContent();
        $simple = simplexml_load_string($xml);
        $this->assertNotFalse($simple);
        $this->assertCount(3, $simple->ListOfTaxInvoice->TaxInvoice);
        $this->assertStringContainsString('<RefDesc>DMXS26120001 (SGM-M-26668-26001)</RefDesc>', $xml);
        $this->assertStringContainsString('<RefDesc>DMXS26120002 (SGM-M-26668-26001)</RefDesc>', $xml);
        $this->assertStringContainsString('<RefDesc>DMXS26120003 (SGM-M-26668-26001)</RefDesc>', $xml);
    }

    public function test_pdf_and_excel_download(): void
    {
        $this->actingAsSuperAdmin();

        $invoice = $this->createApprovedInvoice();

        $pdf = $this->get(route('tax.special-morowali.pdf', $invoice));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
        $this->assertStringContainsString('%PDF', $pdf->getContent());
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf->getContent()));

        $excel = $this->get(route('tax.special-morowali.excel', $invoice));
        $excel->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $excel->headers->get('Content-Type'));
    }

    public function test_xml_button_is_available_for_draft_and_approved(): void
    {
        $this->actingAsSuperAdmin();

        $this->post(route('tax.special-morowali.store'), $this->payload())->assertRedirect();
        $invoice = SpecialMorowaliInvoice::query()->firstOrFail();

        $editUrl = route('tax.special-morowali.edit', $invoice);
        $xmlUrl = route('tax.special-morowali.xml', $invoice);

        $draftHtml = $this->get($editUrl)->assertOk()->getContent();
        $this->assertStringContainsString('XML Coretax', $draftHtml);
        $this->assertStringContainsString('href="' . $xmlUrl . '"', $draftHtml);

        $draftXml = $this->get($xmlUrl);
        $draftXml->assertOk();
        $this->assertStringContainsString('TaxInvoiceBulk', (string) $draftXml->getContent());

        $this->post(route('tax.special-morowali.approve', $invoice))->assertRedirect();

        $approvedHtml = $this->get($editUrl)->assertOk()->getContent();
        $this->assertStringContainsString('href="' . $xmlUrl . '"', $approvedHtml);
    }

    public function test_tax_status_code_defaults_validation_and_masked_nsfp(): void
    {
        $this->actingAsSuperAdmin();

        $this->get(route('tax.special-morowali.create'))
            ->assertOk()
            ->assertSee('Kode Status Faktur Pajak')
            ->assertSee('name="tax_status_code"', false)
            ->assertSee('value="00"', false);

        // Status code harus tepat 2 digit angka.
        $this->post(route('tax.special-morowali.store'), $this->payload([
            'tax_status_code' => '1',
        ]))->assertSessionHasErrors('tax_status_code');

        $this->post(route('tax.special-morowali.store'), $this->payload([
            'tax_status_code' => 'AA',
        ]))->assertSessionHasErrors('tax_status_code');

        // Nilai string dengan nol depan tetap tersimpan.
        $cases = [
            ['08', '00', '0800XXXXXXXXXXXXX'],
            ['08', '01', '0801XXXXXXXXXXXXX'],
            ['01', '00', '0100XXXXXXXXXXXXX'],
            ['04', '00', '0400XXXXXXXXXXXXX'],
        ];

        foreach ($cases as $i => [$trx, $status, $expected]) {
            $this->post(route('tax.special-morowali.store'), $this->payload([
                'invoice_no' => 'DMXS-MASK-' . $i,
                'trx_code' => $trx,
                'tax_status_code' => $status,
            ]))->assertRedirect();

            $invoice = SpecialMorowaliInvoice::query()->where('invoice_no', 'DMXS-MASK-' . $i)->firstOrFail();
            $this->assertSame($status, $invoice->tax_status_code);
            $this->assertSame($expected, $invoice->maskedTaxInvoiceNumber());
            $this->assertSame(17, strlen($invoice->maskedTaxInvoiceNumber()));

            $this->get(route('tax.special-morowali.mockup', $invoice))
                ->assertOk()
                ->assertSee('Faktur Pajak')
                ->assertSee($expected)
                ->assertDontSee('08012600558508284');
        }
    }

    public function test_approved_invoice_serial_can_be_saved_and_mockup_remains_masked(): void
    {
        $this->actingAsSuperAdmin();

        $invoice = $this->createApprovedInvoice([
            'trx_code' => '08',
            'tax_status_code' => '01',
        ]);

        $originalSerial = '08012600558508284';

        // Draft tidak boleh memakai endpoint khusus pasca-approval.
        $draft = SpecialMorowaliInvoice::query()->create(array_merge(
            $invoice->only(['invoice_no', 'invoice_date', 'status']),
            ['invoice_no' => 'DMXS-DRAFT-NSFP', 'status' => 'draft']
        ));
        $this->post(route('tax.special-morowali.nsfp', $draft), [
            'tax_invoice_serial' => $originalSerial,
        ])->assertSessionHas('error');

        // Validasi 17 digit.
        $this->post(route('tax.special-morowali.nsfp', $invoice), [
            'tax_invoice_serial' => '12345',
        ])->assertSessionHasErrors('tax_invoice_serial');

        $this->post(route('tax.special-morowali.nsfp', $invoice), [
            'tax_invoice_serial' => $originalSerial,
        ])->assertRedirect(route('tax.special-morowali.edit', $invoice))
            ->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame($originalSerial, $invoice->tax_invoice_serial);
        $this->assertSame('0801XXXXXXXXXXXXX', $invoice->maskedTaxInvoiceNumber());

        // Mockup dan PDF menampilkan versi masking, bukan nomor seri asli.
        $this->get(route('tax.special-morowali.mockup', $invoice))
            ->assertOk()
            ->assertSee('0801XXXXXXXXXXXXX')
            ->assertDontSee($originalSerial);

        $pdfHtml = view('tax.special-morowali.pdf', ['invoice' => $invoice->fresh('items')])->render();
        $this->assertStringContainsString('0801XXXXXXXXXXXXX', $pdfHtml);
        $this->assertStringNotContainsString($originalSerial, $pdfHtml);

        // Nomor seri asli di database tetap utuh setelah generate mockup/PDF.
        $this->assertSame($originalSerial, $invoice->fresh()->tax_invoice_serial);

        // Halaman edit invoice approved menampilkan form simpan NSFP.
        $this->get(route('tax.special-morowali.edit', $invoice))
            ->assertOk()
            ->assertSee('Simpan Nomor Seri')
            ->assertSee('Nomor Seri Faktur Pajak (NSFP)');
    }

    public function test_index_page_loads(): void
    {
        $this->actingAsSuperAdmin();

        $invoice = $this->createApprovedInvoice();

        $this->get(route('tax.special-morowali.index'))
            ->assertOk()
            ->assertSee('Special Morowali')
            ->assertSee('DMXS26120001')
            ->assertSee('View Mockup');

        $this->get(route('tax.special-morowali.create'))
            ->assertOk()
            ->assertSee('JL. AGUNG BARAT 1 BLOK A3 NO.18 -19, SUNTER AGUNG, JAKARTA UTARA')
            ->assertSee('0029 3271 2904 1000')
            ->assertSee('name="invoice_no"', false)
            ->assertSee('name="invoice_date"', false)
            ->assertSee('name="po_number"', false)
            ->assertSee('id="invoice_form"', false)
            ->assertSee('3. Barang / Jasa');

        $this->get(route('tax.special-morowali.mockup', $invoice))
            ->assertOk()
            ->assertSee('Faktur Pajak')
            ->assertSee('DMXS26120001')
            ->assertSee('Mooncake Red Bean');

        $this->get(route('tax.special-morowali.edit', $invoice))
            ->assertOk()
            ->assertSee('Informasi Invoice')
            ->assertSee('Barang / Jasa')
            ->assertSee('name="invoice_no"', false)
            ->assertSee('XML Coretax');
    }
}
