<?php

namespace Tests\Feature;

use App\Models\DbmReceipt;
use App\Models\DbmUpload;
use App\Models\MappingCustomer;
use App\Services\PelunasanDbmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PelunasanDbmMappingSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_mapping_lama_diperbarui_dan_receipt_jadi_ready(): void
    {
        $this->mapping('KTP-287');
        $receipt = $this->receipt(['bill_to_id_ext' => 'KTP-211']);

        $results = app(PelunasanDbmService::class)->revalidateMapping(null, [$receipt->id]);

        $this->assertSame('ready', $results[0]['status']);
        $this->assertSame('KTP-211', $results[0]['old_ext']);
        $this->assertSame('KTP-287', $results[0]['new_ext']);

        $receipt->refresh();
        $this->assertSame('KTP-287', $receipt->bill_to_id_ext);
        $this->assertTrue((bool) $receipt->is_ppn);
        $this->assertSame(DbmReceipt::STATUS_READY, $receipt->status);
        $this->assertNull($receipt->message);
    }

    public function test_mapping_sama_tidak_mengubah_apa_pun(): void
    {
        $this->mapping('KTP-287');
        $receipt = $this->receipt([
            'bill_to_id_ext' => 'KTP-287',
            'is_ppn' => true,
            'status' => DbmReceipt::STATUS_READY,
        ]);

        $results = app(PelunasanDbmService::class)->revalidateMapping(null, [$receipt->id]);

        $this->assertSame('unchanged', $results[0]['status']);

        $receipt->refresh();
        $this->assertSame('KTP-287', $receipt->bill_to_id_ext);
        $this->assertSame(DbmReceipt::STATUS_READY, $receipt->status);
    }

    public function test_receipt_sent_tidak_disentuh(): void
    {
        $this->mapping('KTP-287');
        $receipt = $this->receipt([
            'bill_to_id_ext' => 'KTP-211',
            'status' => DbmReceipt::STATUS_SENT,
        ]);

        $results = app(PelunasanDbmService::class)->revalidateMapping(null, [$receipt->id]);

        $this->assertSame([], $results);

        $receipt->refresh();
        $this->assertSame('KTP-211', $receipt->bill_to_id_ext);
        $this->assertSame(DbmReceipt::STATUS_SENT, $receipt->status);
    }

    public function test_mapping_belum_ada_tidak_mengubah_receipt(): void
    {
        $receipt = $this->receipt([
            'bill_to_id_ext' => null,
            'status' => DbmReceipt::STATUS_SKIPPED,
        ]);

        $results = app(PelunasanDbmService::class)->revalidateMapping(null, [$receipt->id]);

        $this->assertSame('skipped', $results[0]['status']);

        $receipt->refresh();
        $this->assertSame(DbmReceipt::STATUS_SKIPPED, $receipt->status);
        $this->assertNull($receipt->bill_to_id_ext);
    }

    private function receipt(array $overrides = []): DbmReceipt
    {
        $upload = DbmUpload::create([
            'file_name' => 'sync-test.xml',
            'receipt_count' => 1,
            'line_count' => 1,
            'total_amount' => 1000000,
        ]);

        return DbmReceipt::create(array_merge([
            'upload_id' => $upload->id,
            'sequence_no' => 'DBM-2601-0001',
            'branch' => 'JKT',
            'payment_date' => '2026-01-15',
            'bank_account' => '110201',
            'cheque_amount' => 1000000,
            'bill_to_id' => 'YULI 005-T',
            'bill_to_id_ext' => null,
            'is_ppn' => false,
            'status' => DbmReceipt::STATUS_FAILED,
            'message' => 'Pelanggan di Faktur Penjualan tidak sama.',
        ], $overrides));
    }

    private function mapping(string $external): void
    {
        MappingCustomer::create([
            'branch' => 'JKT',
            'kode_internal' => 'YULI 005-T',
            'kode_external' => $external,
            'nama_internal' => 'YULI 005-T',
            'nama_external' => $external,
        ]);
    }
}
