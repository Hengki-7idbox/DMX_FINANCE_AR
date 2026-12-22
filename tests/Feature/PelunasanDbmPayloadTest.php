<?php

namespace Tests\Feature;

use App\Models\DbmReceipt;
use App\Models\DbmUpload;
use App\Models\MappingCustomer;
use App\Services\PelunasanDbmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PelunasanDbmPayloadTest extends TestCase
{
    use RefreshDatabase;

    private function makeReceipt(array $line): DbmReceipt
    {
        $upload = DbmUpload::create([
            'file_name' => 'test.xml',
            'receipt_count' => 1,
            'line_count' => 1,
            'total_amount' => $line['payment_amount'],
        ]);

        $receipt = DbmReceipt::create([
            'upload_id' => $upload->id,
            'sequence_no' => 'DBM-TEST-0001',
            'payment_date' => '2026-01-06',
            'bank_account' => '110201',
            'cheque_date' => '2026-01-06',
            'cheque_amount' => $line['payment_amount'],
            'bill_to_id' => 'FAUZIAH V-017-C',
            'bill_to_id_ext' => 'NPWP-182',
            'is_ppn' => true,
            'status' => DbmReceipt::STATUS_READY,
        ]);

        $receipt->lines()->create(array_merge([
            'ar_invoice_id' => 'DMXS26010369',
            'disctaken_amount' => 0,
        ], $line));

        return $receipt->fresh('lines');
    }

    private function discounts(array $payload): array
    {
        $out = [];
        foreach ($payload['detailInvoice'][0]['detailDiscount'] ?? [] as $discount) {
            $out[$discount['accountNo']] = (float) $discount['amount'];
        }

        return $out;
    }

    public function test_payload_0251_memakai_diskon_xml_stamp_dan_ppn_penuh(): void
    {
        $receipt = $this->makeReceipt([
            'payment_amount' => 2280000,
            'xml_discount_lines' => [['accountNo' => '602100', 'amount' => 10000]],
            'invoice_total' => 2541900,
            'invoice_dpp' => 2290000,
            'invoice_ppn' => 251900,
        ]);

        $payload = app(PelunasanDbmService::class)->payload($receipt);
        $item = $payload['detailInvoice'][0];

        $this->assertSame(2541900.0, (float) $item['paymentAmount']);
        $this->assertSame(2280000.0, (float) $payload['chequeAmount']);
        $this->assertSame([
            '210410' => 251900.0,
            '602200' => 10000.0,
        ], $this->discounts($payload));

        $line = $receipt->fresh('lines')->lines->first();
        $this->assertSame(251900.0, (float) $line->ppn_discount);
        $this->assertSame(0.0, (float) $line->fee_amount);
    }

    public function test_payload_0296_selisih_11100_masuk_biaya_bank(): void
    {
        $receipt = $this->makeReceipt([
            'ar_invoice_id' => 'DMXS26010445',
            'payment_amount' => 540000,
            'invoice_total' => 610500,
            'invoice_dpp' => 550000,
            'invoice_ppn' => 60500,
        ]);

        $payload = app(PelunasanDbmService::class)->payload($receipt);
        $item = $payload['detailInvoice'][0];

        $this->assertSame(610500.0, (float) $item['paymentAmount']);
        $this->assertSame([
            '210410' => 59400.0,
            '602100' => 11100.0,
        ], $this->discounts($payload));

        $line = $receipt->fresh('lines')->lines->first();
        $this->assertSame(11100.0, (float) $line->fee_amount);
        $this->assertSame('602100', $line->fee_account);
    }

    public function test_payload_pembulatan_tiga_rupiah_masuk_diskon_ppn(): void
    {
        $receipt = $this->makeReceipt([
            'ar_invoice_id' => 'DMXS26010359',
            'payment_amount' => 1400000,
            'invoice_total' => 1400003,
            'invoice_dpp' => 1261264,
            'invoice_ppn' => 138739,
        ]);

        $payload = app(PelunasanDbmService::class)->payload($receipt);
        $item = $payload['detailInvoice'][0];

        $this->assertSame(1400003.0, (float) $item['paymentAmount']);
        $this->assertSame(['210410' => 3.0], $this->discounts($payload));
    }

    public function test_invoice_non_ppn_tidak_diberi_diskon(): void
    {
        $receipt = $this->makeReceipt([
            'ar_invoice_id' => 'DMXS26010427',
            'payment_amount' => 2510000,
            'invoice_total' => 2510000,
            'invoice_dpp' => 0,
            'invoice_ppn' => 0,
        ]);

        $payload = app(PelunasanDbmService::class)->payload($receipt);
        $item = $payload['detailInvoice'][0];

        $this->assertSame(2510000.0, (float) $item['paymentAmount']);
        $this->assertArrayNotHasKey('detailDiscount', $item);
    }

    public function test_diskon_xml_602000_dipetakan_ke_602100(): void
    {
        $receipt = $this->makeReceipt([
            'ar_invoice_id' => 'DMXS25110110',
            'payment_amount' => 3116115,
            'xml_discount_lines' => [['accountNo' => '602000', 'amount' => 2435]],
            'invoice_total' => 3118550,
            'invoice_dpp' => 0,
            'invoice_ppn' => 0,
        ]);

        $payload = app(PelunasanDbmService::class)->payload($receipt);

        $this->assertSame(3118550.0, (float) $payload['detailInvoice'][0]['paymentAmount']);
        $this->assertSame(['602100' => 2435.0], $this->discounts($payload));
    }

    public function test_diskon_xml_stamp_dan_sales_diskon_dipetakan(): void
    {
        $receipt = $this->makeReceipt([
            'ar_invoice_id' => 'DMXS25110632',
            'payment_amount' => 1000000,
            'xml_discount_lines' => [
                ['accountNo' => '602100', 'amount' => 10000],
                ['accountNo' => '410300', 'amount' => 1],
            ],
            'invoice_total' => 1010001,
            'invoice_dpp' => 0,
            'invoice_ppn' => 0,
        ]);

        $payload = app(PelunasanDbmService::class)->payload($receipt);
        $discounts = $this->discounts($payload);

        $this->assertSame(1010001.0, (float) $payload['detailInvoice'][0]['paymentAmount']);
        $this->assertSame(10000.0, $discounts['602200']); // stamp
        $this->assertSame(1.0, $discounts['440101']);     // sales discount
        $this->assertArrayNotHasKey('602100', $discounts);
        $this->assertArrayNotHasKey('410300', $discounts);
    }

    public function test_payload_0262_kelebihan_1_rupiah_dipangkas_dari_diskon(): void
    {
        $receipt = $this->makeReceipt([
            'ar_invoice_id' => 'DMXS26010418',
            'payment_amount' => 409980,
            'xml_discount_lines' => [['accountNo' => '602100', 'amount' => 9999]],
            'invoice_total' => 419978,
            'invoice_dpp' => 378359,
            'invoice_ppn' => 41619,
        ]);

        $payload = app(PelunasanDbmService::class)->payload($receipt);
        $item = $payload['detailInvoice'][0];

        $this->assertSame(419978.0, (float) $item['paymentAmount']);
        $this->assertSame(409980.0, (float) $payload['chequeAmount']);
        $this->assertSame(['602200' => 9998.0], $this->discounts($payload));
    }

    public function test_selisih_lebih_bayar_kecil_masuk_pendapatan_lain_lain(): void
    {
        $receipt = $this->makeReceipt([
            'ar_invoice_id' => 'DMXB25120085',
            'payment_amount' => 11610000,
            'invoice_total' => 11610000,
            'invoice_dpp' => 0,
            'invoice_ppn' => 0,
        ]);

        $receipt->update(['cheque_amount' => 11610008]);
        $receipt = $receipt->fresh('lines');

        $service = app(PelunasanDbmService::class);

        $this->assertSame(8.0, $service->overpayExcess($receipt));

        $plan = $service->overpayPlan($receipt);
        $this->assertSame(8.0, $plan['amount']);
        $this->assertSame('710400', $plan['account']);
        $this->assertSame('Pendapatan Lain-lain', $plan['type']);
        $this->assertSame('OVP-DBM-TEST-0001', $plan['number']);
    }

    public function test_selisih_lebih_bayar_besar_masuk_uang_titipan_customer(): void
    {
        $receipt = $this->makeReceipt([
            'ar_invoice_id' => 'DMXB25120085',
            'payment_amount' => 11610000,
            'invoice_total' => 11610000,
            'invoice_dpp' => 0,
            'invoice_ppn' => 0,
        ]);

        $receipt->update(['cheque_amount' => 11635001]);
        $receipt = $receipt->fresh('lines');

        $plan = app(PelunasanDbmService::class)->overpayPlan($receipt);

        $this->assertSame(25001.0, $plan['amount']);
        $this->assertSame('210205', $plan['account']);
        $this->assertSame('Uang Titipan Customer', $plan['type']);
    }

    public function test_revalidate_mapping_mengaktifkan_receipt_skipped(): void
    {
        $receipt = $this->makeReceipt([
            'ar_invoice_id' => 'DMXB26010040',
            'payment_amount' => 13000000,
            'invoice_total' => 14430000,
            'invoice_dpp' => 13000000,
            'invoice_ppn' => 1430000,
        ]);

        $receipt->update([
            'bill_to_id' => 'SINTJOO T-024-T',
            'bill_to_id_ext' => null,
            'is_ppn' => false,
            'status' => DbmReceipt::STATUS_SKIPPED,
            'message' => 'Mapping customer "SINTJOO T-024-T" tidak ditemukan.',
        ]);

        MappingCustomer::create([
            'kode_internal' => 'SINTJOO T-024-T',
            'kode_external' => 'KTP-285',
            'nama_internal' => 'SINTJOO T-024-T',
            'nama_external' => 'KTP-285',
        ]);

        $results = app(PelunasanDbmService::class)
            ->revalidateMapping(null, [$receipt->id]);

        $this->assertSame('ready', $results[0]['status']);

        $receipt->refresh();
        $this->assertSame(DbmReceipt::STATUS_READY, $receipt->status);
        $this->assertSame('KTP-285', $receipt->bill_to_id_ext);
        $this->assertTrue((bool) $receipt->is_ppn);
        $this->assertNull($receipt->message);
    }

    public function test_delete_range_hanya_menghapus_upload_terpilih(): void
    {
        $receiptA = $this->makeReceipt([
            'ar_invoice_id' => 'DMXS26010001',
            'payment_amount' => 100000,
            'invoice_total' => 100000,
            'invoice_dpp' => 0,
            'invoice_ppn' => 0,
        ]);

        $receiptB = $this->makeReceipt([
            'ar_invoice_id' => 'DMXS26010002',
            'payment_amount' => 200000,
            'invoice_total' => 200000,
            'invoice_dpp' => 0,
            'invoice_ppn' => 0,
        ]);

        $result = app(PelunasanDbmService::class)->deleteRangeChunk(
            \Illuminate\Support\Carbon::parse('2026-01-05'),
            \Illuminate\Support\Carbon::parse('2026-01-07'),
            0,
            10,
            null,
            $receiptA->upload_id,
        );

        $this->assertTrue($result['done']);
        $this->assertDatabaseMissing('dbm_receipts', ['id' => $receiptA->id]);
        $this->assertDatabaseHas('dbm_receipts', ['id' => $receiptB->id]);
    }
}
