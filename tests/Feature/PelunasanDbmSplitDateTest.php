<?php

namespace Tests\Feature;

use App\Models\DbmReceipt;
use App\Models\DbmUpload;
use App\Models\MappingCustomer;
use App\Services\AccurateApiClient;
use App\Services\PelunasanDbmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class PelunasanDbmSplitDateTest extends TestCase
{
    use RefreshDatabase;

    private function makeReceipt(): DbmReceipt
    {
        $upload = DbmUpload::create([
            'file_name' => 'februari.xml',
            'receipt_count' => 1,
            'line_count' => 2,
            'total_amount' => 12550000,
        ]);

        $receipt = DbmReceipt::create([
            'upload_id' => $upload->id,
            'sequence_no' => 'DBM-2602-0909',
            'branch' => 'JKT',
            'payment_date' => '2026-02-14',
            'bank_account' => '110201',
            'cheque_date' => '2026-02-14',
            'cheque_amount' => 12550000,
            'bill_to_id' => 'CASH 002 - C',
            'bill_to_id_ext' => 'TNPWP-030',
            'is_ppn' => false,
            'status' => DbmReceipt::STATUS_FAILED,
            'message' => 'Tanggal Penerimaan Penjualan mendahului Tanggal Faktur Penjualan DMXB26020945',
        ]);

        $receipt->lines()->create([
            'ar_invoice_id' => 'DMXB26020846',
            'payment_amount' => 10800000,
            'disctaken_amount' => 0,
        ]);

        $receipt->lines()->create([
            'ar_invoice_id' => 'DMXB26020945',
            'payment_amount' => 1750000,
            'disctaken_amount' => 0,
        ]);

        return $receipt->fresh('lines');
    }

    public function test_push_memecah_invoice_yang_tanggalnya_setelah_tanggal_pembayaran(): void
    {
        MappingCustomer::create([
            'branch' => 'JKT',
            'kode_internal' => 'CASH 002 - C',
            'kode_external' => 'TNPWP-030',
            'nama_internal' => 'CASH 002 - C',
            'nama_external' => 'CASH 002 - C',
        ]);

        $receipt = $this->makeReceipt();

        $salesPayloads = [];
        $journalPayloads = [];

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('getMany')->once()
            ->andReturnUsing(function (array $requests) {
                $out = [];
                foreach ($requests as $req) {
                    $no = $req['query']['filter.number.val'] ?? '';
                    if ($no === 'DMXB26020846') {
                        $out[] = ['ok' => true, 'body' => ['d' => [[
                            'id' => 6758,
                            'number' => 'DMXB26020846',
                            'transDate' => '14/02/2026',
                            'totalAmount' => 10800000,
                            'dppAmount' => 0,
                            'tax1Amount' => 0,
                            'statusName' => 'Belum Lunas',
                        ]]], 'message' => null];
                    } elseif ($no === 'DMXB26020945') {
                        $out[] = ['ok' => true, 'body' => ['d' => [[
                            'id' => 6734,
                            'number' => 'DMXB26020945',
                            'transDate' => '15/02/2026',
                            'totalAmount' => 1960000,
                            'dppAmount' => 0,
                            'tax1Amount' => 0,
                            'statusName' => 'Belum Lunas',
                        ]]], 'message' => null];
                    } else {
                        $out[] = ['ok' => true, 'body' => ['d' => []], 'message' => null];
                    }
                }

                return $out;
            });

        $client->shouldReceive('get')->twice()
            ->with('/accurate/api/sales-receipt/list.do', Mockery::type('array'))
            ->andReturn(['ok' => true, 'body' => ['d' => []], 'message' => null]);

        $client->shouldReceive('post')->twice()
            ->with('/accurate/api/sales-receipt/save.do', Mockery::on(function ($payload) use (&$salesPayloads) {
                $salesPayloads[] = $payload;

                return true;
            }))
            ->andReturnUsing(function () {
                static $n = 100;
                $n++;

                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => ['d' => ['id' => $n, 'number' => 'SR-' . $n]],
                    'message' => null,
                ];
            });

        $client->shouldReceive('findByNumber')->once()
            ->with('journal-voucher', 'OVP-DBM-2602-0909')
            ->andReturn(null);

        $client->shouldReceive('post')->once()
            ->with('/accurate/api/journal-voucher/save.do', Mockery::on(function ($payload) use (&$journalPayloads) {
                $journalPayloads[] = $payload;

                return true;
            }))
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['d' => ['id' => 501, 'number' => 'OVP-DBM-2602-0909']],
                'message' => null,
            ]);

        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $results = app(PelunasanDbmService::class)->push([$receipt->id], false, null);

        $this->assertCount(2, $results);
        $this->assertSame('sent', $results[0]['status']);
        $this->assertSame('sent', $results[1]['status']);

        $receipt->refresh()->load('lines');
        $this->assertSame(DbmReceipt::STATUS_SENT, $receipt->status);
        $this->assertSame('2026-02-14', $receipt->payment_date->toDateString());
        $this->assertSame(12550000.0, (float) $receipt->cheque_amount);
        $this->assertSame(['DMXB26020846'], $receipt->lines->pluck('ar_invoice_id')->all());
        $this->assertSame('2026-02-14', $receipt->lines->first()->invoice_date->toDateString());

        $child = DbmReceipt::with('lines')
            ->where('parent_receipt_id', $receipt->id)
            ->first();

        $this->assertNotNull($child);
        $this->assertSame('DBM-2602-0909-A', $child->sequence_no);
        $this->assertSame(DbmReceipt::STATUS_SENT, $child->status);
        $this->assertSame('2026-02-15', $child->payment_date->toDateString());
        $this->assertSame('110294', $child->bank_account);
        $this->assertSame(1750000.0, (float) $child->cheque_amount);
        $this->assertSame(['DMXB26020945'], $child->lines->pluck('ar_invoice_id')->all());
        $this->assertSame('2026-02-15', $child->lines->first()->invoice_date->toDateString());
        $this->assertSame(1960000.0, (float) $child->lines->first()->invoice_total);

        $this->assertCount(2, $salesPayloads);

        $first = $salesPayloads[0];
        $this->assertSame('DBM-2602-0909', $first['number']);
        $this->assertSame('14/02/2026', $first['transDate']);
        $this->assertSame('110201', $first['bankNo']);
        $this->assertSame(12550000.0, (float) $first['chequeAmount']);
        $this->assertCount(1, $first['detailInvoice']);
        $this->assertSame('DMXB26020846', $first['detailInvoice'][0]['invoiceNo']);
        $this->assertSame(10800000.0, (float) $first['detailInvoice'][0]['paymentAmount']);

        $second = $salesPayloads[1];
        $this->assertSame('DBM-2602-0909-A', $second['number']);
        $this->assertSame('15/02/2026', $second['transDate']);
        $this->assertSame('110294', $second['bankNo']);
        $this->assertSame(1750000.0, (float) $second['chequeAmount']);
        $this->assertCount(1, $second['detailInvoice']);
        $this->assertSame('DMXB26020945', $second['detailInvoice'][0]['invoiceNo']);
        $this->assertSame(1750000.0, (float) $second['detailInvoice'][0]['paymentAmount']);

        $this->assertCount(1, $journalPayloads);
        $jd = $journalPayloads[0];
        $this->assertSame('OVP-DBM-2602-0909', $jd['number']);
        $this->assertSame('14/02/2026', $jd['transDate']);
        $this->assertCount(2, $jd['detailJournalVoucher']);
        $this->assertSame('110301', $jd['detailJournalVoucher'][0]['accountNo']);
        $this->assertSame('DEBIT', $jd['detailJournalVoucher'][0]['amountType']);
        $this->assertSame(1750000.0, (float) $jd['detailJournalVoucher'][0]['amount']);
        $this->assertSame('TNPWP-030', $jd['detailJournalVoucher'][0]['customerNo']);
        $this->assertSame('110294', $jd['detailJournalVoucher'][1]['accountNo']);
        $this->assertSame('CREDIT', $jd['detailJournalVoucher'][1]['amountType']);
        $this->assertSame(1750000.0, (float) $jd['detailJournalVoucher'][1]['amount']);
    }

    public function test_jika_turunan_gagal_maka_induk_dan_turunan_direvert(): void
    {
        $receipt = $this->makeReceipt();
        $salesCalls = 0;

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('getMany')->once()
            ->andReturnUsing(function (array $requests) {
                $out = [];
                foreach ($requests as $req) {
                    $no = $req['query']['filter.number.val'] ?? '';
                    if ($no === 'DMXB26020846') {
                        $out[] = ['ok' => true, 'body' => ['d' => [[
                            'id' => 6758, 'number' => 'DMXB26020846',
                            'transDate' => '14/02/2026', 'totalAmount' => 10800000,
                            'dppAmount' => 0, 'tax1Amount' => 0, 'statusName' => 'Belum Lunas',
                        ]]], 'message' => null];
                    } elseif ($no === 'DMXB26020945') {
                        $out[] = ['ok' => true, 'body' => ['d' => [[
                            'id' => 6734, 'number' => 'DMXB26020945',
                            'transDate' => '15/02/2026', 'totalAmount' => 1960000,
                            'dppAmount' => 0, 'tax1Amount' => 0, 'statusName' => 'Belum Lunas',
                        ]]], 'message' => null];
                    } else {
                        $out[] = ['ok' => true, 'body' => ['d' => []], 'message' => null];
                    }
                }

                return $out;
            });

        $client->shouldReceive('get')->twice()
            ->with('/accurate/api/sales-receipt/list.do', Mockery::type('array'))
            ->andReturn(['ok' => true, 'body' => ['d' => []], 'message' => null]);

        $client->shouldReceive('post')->twice()
            ->with('/accurate/api/sales-receipt/save.do', Mockery::type('array'))
            ->andReturnUsing(function () use (&$salesCalls) {
                $salesCalls++;
                if ($salesCalls === 1) {
                    return [
                        'ok' => true, 'status' => 200,
                        'body' => ['d' => ['id' => 101, 'number' => 'DBM-2602-0909']],
                        'message' => null,
                    ];
                }

                return [
                    'ok' => false, 'status' => 400,
                    'body' => ['d' => ['Bank hanya dapat diisi dengan tipe Kas & Bank']],
                    'message' => 'Bank hanya dapat diisi dengan tipe Kas & Bank',
                ];
            });

        $client->shouldReceive('findByNumber')->twice()
            ->with('journal-voucher', 'OVP-DBM-2602-0909')
            ->andReturn(null, ['id' => 501, 'number' => 'OVP-DBM-2602-0909']);

        $client->shouldReceive('post')->once()
            ->with('/accurate/api/journal-voucher/save.do', Mockery::type('array'))
            ->andReturn([
                'ok' => true, 'status' => 200,
                'body' => ['r' => ['id' => 501, 'number' => 'OVP-DBM-2602-0909']],
                'message' => null,
            ]);

        $client->shouldReceive('delete')->once()
            ->with('journal-voucher', 501)
            ->andReturn(['ok' => true, 'status' => 200, 'body' => [], 'message' => null]);

        $client->shouldReceive('delete')->once()
            ->with('sales-receipt', 101)
            ->andReturn(['ok' => true, 'status' => 200, 'body' => [], 'message' => null]);

        $this->app->instance(AccurateApiClient::class, $client);
        $this->app->forgetInstance(PelunasanDbmService::class);

        $results = app(PelunasanDbmService::class)->push([$receipt->id], false, null);

        $this->assertCount(1, $results);
        $this->assertSame('failed', $results[0]['status']);
        $this->assertStringContainsString('Semua transaksi terkait telah direvert', $results[0]['message']);

        $receipt->refresh()->load('lines');
        $this->assertSame(DbmReceipt::STATUS_FAILED, $receipt->status);
        $this->assertNull($receipt->accurate_id);
        $this->assertCount(2, $receipt->lines);
        $this->assertSame(
            ['DMXB26020846', 'DMXB26020945'],
            $receipt->lines->pluck('ar_invoice_id')->sort()->values()->all()
        );
        $this->assertDatabaseMissing('dbm_receipts', ['parent_receipt_id' => $receipt->id]);
    }
}
