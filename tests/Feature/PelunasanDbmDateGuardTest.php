<?php

namespace Tests\Feature;

use App\Models\DbmReceipt;
use App\Models\DbmUpload;
use App\Models\MappingCustomer;
use App\Services\PelunasanDbmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Tanggal dari XML apa adanya dikirim ke Accurate. Salah ketik tahun
 * (mis. 4026) harus ditahan di sisi aplikasi, bukan diteruskan.
 */
class PelunasanDbmDateGuardTest extends TestCase
{
    use RefreshDatabase;

    private function xml(string $paymentDate): string
    {
        return <<<XML
<?xml version="1.0"?>
<NMEXML EximID="EXIM-1">
  <TRANSACTIONS>
    <CUSTOMERRECEIPT>
      <TRANSACTIONID>1280148</TRANSACTIONID>
      <SEQUENCENO>DBM-2607-1793</SEQUENCENO>
      <PAYMENTDATE>{$paymentDate}</PAYMENTDATE>
      <CHEQUENO/>
      <BANKACCOUNT>110201</BANKACCOUNT>
      <CHEQUEDATE>2026-07-30</CHEQUEDATE>
      <CHEQUEAMOUNT>1990000</CHEQUEAMOUNT>
      <DESCRIPTION/>
      <VOID>0</VOID>
      <BILLTOID>FAUZIAH V-017-C</BILLTOID>
      <AROVERPAY>0</AROVERPAY>
      <OVERPAYUSED/>
      <APPLYFROMCREDIT>0</APPLYFROMCREDIT>
      <RETURNCREDIT>0</RETURNCREDIT>
      <RATE>1</RATE>
      <InvoiceLine>
        <PAYMENTAMOUNT>1942500</PAYMENTAMOUNT>
        <PPH23AMOUNT>0</PPH23AMOUNT>
        <PPH23RATE>0</PPH23RATE>
        <PPH23NUMBER/>
        <DISCTAKENAMOUNT>0</DISCTAKENAMOUNT>
        <ARINVOICEID>DMXB26070767</ARINVOICEID>
      </InvoiceLine>
    </CUSTOMERRECEIPT>
  </TRANSACTIONS>
</NMEXML>
XML;
    }

    private function upload(string $paymentDate): DbmReceipt
    {
        MappingCustomer::create([
            'kode_internal' => 'FAUZIAH V-017-C',
            'kode_external' => 'NPWP-182',
            'nama_internal' => 'FAUZIAH V-017-C',
            'nama_external' => 'NPWP-182',
        ]);

        $file = UploadedFile::fake()->createWithContent('test.xml', $this->xml($paymentDate));
        $result = app(PelunasanDbmService::class)->storeXml($file);

        return $result['upload']->receipts->firstOrFail();
    }

    public function test_upload_menahan_tanggal_tahun_tidak_wajar(): void
    {
        $receipt = $this->upload('4026-07-30');

        $this->assertSame(DbmReceipt::STATUS_SKIPPED, $receipt->status);
        $this->assertStringContainsString('tidak wajar', (string) $receipt->message);
        $this->assertStringContainsString('4026-07-30', (string) $receipt->message);
    }

    public function test_upload_tanggal_normal_tetap_ready(): void
    {
        $receipt = $this->upload('2026-07-30');

        $this->assertSame(DbmReceipt::STATUS_READY, $receipt->status);
        $this->assertNull($receipt->message);
    }

    public function test_validate_menolak_tanggal_tahun_tidak_wajar(): void
    {
        $receipt = $this->makeStoredReceipt('4026-07-30');

        $result = app(PelunasanDbmService::class)->validate($receipt);

        $this->assertFalse($result['ok']);
        $this->assertTrue(
            collect($result['issues'])->contains(fn ($issue) => str_contains($issue, 'tidak wajar')),
            'Issue tanggal tidak wajar tidak ditemukan: ' . json_encode($result['issues'])
        );
    }

    public function test_revalidate_mapping_tidak_mengaktifkan_tanggal_tidak_wajar(): void
    {
        MappingCustomer::create([
            'kode_internal' => 'FAUZIAH V-017-C',
            'kode_external' => 'NPWP-182',
            'nama_internal' => 'FAUZIAH V-017-C',
            'nama_external' => 'NPWP-182',
        ]);

        $receipt = $this->makeStoredReceipt('4026-07-30', [
            'status' => DbmReceipt::STATUS_SKIPPED,
            'message' => 'Tanggal pembayaran tidak wajar (4026-07-30). Periksa XML.',
        ]);

        $results = app(PelunasanDbmService::class)->revalidateMapping(null, [$receipt->id]);

        $receipt->refresh();
        $this->assertSame(DbmReceipt::STATUS_SKIPPED, $receipt->status);
        $this->assertStringContainsString('tidak wajar', (string) $receipt->message);
        $this->assertSame('skipped', $results[0]['status']);
    }

    private function makeStoredReceipt(string $paymentDate, array $overrides = []): DbmReceipt
    {
        $upload = DbmUpload::create([
            'file_name' => 'test.xml',
            'receipt_count' => 1,
            'line_count' => 1,
            'total_amount' => 1942500,
        ]);

        $receipt = DbmReceipt::create(array_merge([
            'upload_id' => $upload->id,
            'sequence_no' => 'DBM-2607-1793',
            'payment_date' => $paymentDate,
            'bank_account' => '110201',
            'cheque_date' => '2026-07-30',
            'cheque_amount' => 1990000,
            'bill_to_id' => 'FAUZIAH V-017-C',
            'bill_to_id_ext' => 'NPWP-182',
            'is_ppn' => true,
            'status' => DbmReceipt::STATUS_READY,
        ], $overrides));

        $receipt->lines()->create([
            'ar_invoice_id' => 'DMXB26070767',
            'payment_amount' => 1942500,
            'disctaken_amount' => 0,
        ]);

        return $receipt->fresh('lines');
    }
}
