<?php

namespace App\Services;

use App\Models\InternalPayment;
use App\Models\InternalPaymentLine;
use App\Models\InternalPaymentUpload;
use Illuminate\Support\Facades\DB;

class InternalPaymentImporter
{
    /**
     * Simpan hasil parse ke database. Idempotent per transaction_id:
     * re-import file yang sama akan memperbarui, bukan menggandakan.
     *
     * @param  array{payments:array<int,array<string,mixed>>,payment_count:int,line_count:int,total_amount:float,exim_id:?string,branch_code:?string,warnings:array<int,string>}  $parsed
     * @return array{upload:InternalPaymentUpload,created:int,updated:int,payment_count:int,line_count:int,total_amount:float,warnings:array<int,string>}
     */
    public function import(array $parsed, string $fileName, ?int $userId = null): array
    {
        return DB::transaction(function () use ($parsed, $fileName, $userId) {
            $upload = InternalPaymentUpload::create([
                'file_name' => $fileName,
                'exim_id' => $parsed['exim_id'] ?? null,
                'branch_code' => $parsed['branch_code'] ?? null,
                'payment_count' => 0,
                'line_count' => 0,
                'total_amount' => 0,
                'user_id' => $userId,
            ]);

            $created = 0;
            $updated = 0;
            $lineCount = 0;
            $total = 0.0;
            $warnings = $parsed['warnings'] ?? [];

            foreach ($parsed['payments'] as $row) {
                $transactionId = trim((string) ($row['transaction_id'] ?? ''));
                if ($transactionId === '') {
                    $warnings[] = 'Transaksi tanpa transaction_id dilewati.';
                    continue;
                }

                $payment = InternalPayment::updateOrCreate(
                    ['transaction_id' => $transactionId],
                    [
                        'upload_id' => $upload->id,
                        'jv_number' => (string) ($row['jv_number'] ?? ''),
                        'trans_date' => $row['trans_date'] ?? null,
                        'branch' => (string) ($row['branch'] ?? 'JKT'),
                        'cash_bank_account' => $row['cash_bank_account'] ?? null,
                        'payee' => $row['payee'] ?? null,
                        'description' => $row['description'] ?? null,
                        'amount' => $row['amount'] ?? 0,
                        'cheque_no' => $row['cheque_no'] ?? null,
                        'void_cheque' => (bool) ($row['void_cheque'] ?? false),
                        'source' => $row['source'] ?? null,
                        'trans_type' => $row['trans_type'] ?? null,
                        'rate' => $row['rate'] ?? 1,
                    ]
                );

                $payment->wasRecentlyCreated ? $created++ : $updated++;

                // Ganti seluruh baris akun milik transaksi ini.
                $payment->lines()->delete();

                $now = now();
                $lines = [];
                foreach (($row['lines'] ?? []) as $line) {
                    $lines[] = [
                        'internal_payment_id' => $payment->id,
                        'key_id' => $line['key_id'] ?? null,
                        'gl_account' => (string) ($line['gl_account'] ?? ''),
                        'amount' => $line['amount'] ?? 0,
                        'prime_amount' => $line['prime_amount'] ?? 0,
                        'description' => $line['description'] ?? null,
                        'rate' => $line['rate'] ?? 1,
                        'currency' => $line['currency'] ?? null,
                        'tax_date' => $line['tax_date'] ?? null,
                        'posted' => (bool) ($line['posted'] ?? false),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($lines !== []) {
                    InternalPaymentLine::insert($lines);
                }

                $lineCount += count($lines);
                $total += (float) ($row['amount'] ?? 0);
            }

            $upload->update([
                'payment_count' => $created + $updated,
                'line_count' => $lineCount,
                'total_amount' => round($total, 2),
            ]);

            return [
                'upload' => $upload->fresh(),
                'created' => $created,
                'updated' => $updated,
                'payment_count' => $created + $updated,
                'line_count' => $lineCount,
                'total_amount' => round($total, 2),
                'warnings' => array_slice($warnings, 0, 50),
            ];
        });
    }
}
