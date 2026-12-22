<?php

namespace App\Services;

use App\Models\DbmReceipt;
use App\Models\DbmReceiptLine;
use App\Models\DbmUpload;
use App\Models\MappingCustomer;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pelunasan Finance AR (DBM):
 * upload XML Accurate Desktop (internal) -> konversi aturan v2 -> kirim
 * ke Accurate Online lewat /api/sales-receipt.
 */
class PelunasanDbmService
{
    public function __construct(
        private AccurateApiClient $client,
        private PelunasanRules $rules,
    ) {
    }

    /**
     * Parse XML lalu simpan sebagai satu upload + receipt + line.
     *
     * @return array{upload:DbmUpload,warnings:array<int,string>}
     */
    public function storeXml(UploadedFile $file, ?int $userId = null): array
    {
        $content = (string) file_get_contents($file->getRealPath());
        $parsed = (new PaymentXmlParser())->parse($content);

        $warnings = [];
        $total = 0;

        // Deteksi cabang dari SEQUENCENO: SBY-* → SBY, selainnya JKT.
        $branch = 'JKT';
        foreach ($parsed['receipts'] as $r) {
            $total += (float) ($r['cheque_amount'] ?? array_sum(array_column($r['lines'], 'payment_amount')));

            $seq = strtoupper(trim((string) ($r['sequence_no'] ?? '')));
            if (preg_match('/^SBY[^A-Z0-9]/', $seq)) {
                $branch = 'SBY';
            }
        }

        return DB::transaction(function () use ($file, $parsed, $userId, $total, &$warnings, $branch) {
            $upload = DbmUpload::create([
                'file_name' => $file->getClientOriginalName(),
                'exim_id' => $parsed['exim_id'],
                'branch' => $branch,
                'receipt_count' => $parsed['receipt_count'],
                'line_count' => $parsed['line_count'],
                'total_amount' => $total,
                'uploaded_by' => $userId,
            ]);

            foreach ($parsed['receipts'] as $r) {
                $seq = trim((string) ($r['sequence_no'] ?? ''));
                $internalCode = trim((string) ($r['bill_to_id'] ?? ''));
                $extCode = $internalCode !== '' ? $this->rules->externalCode($internalCode, $branch) : null;
                $isPpn = $extCode !== null && $this->rules->isKenaPpn($extCode);

                $status = DbmReceipt::STATUS_READY;
                $message = null;

                if (! $this->rules->isDbm($seq)) {
                    $status = DbmReceipt::STATUS_SKIPPED;
                    $message = 'Bukan DBM (uang masuk) — dilewati.';
                } elseif ($seq === '') {
                    $status = DbmReceipt::STATUS_SKIPPED;
                    $message = 'SEQUENCENO kosong di XML.';
                } elseif ($extCode === null) {
                    $status = DbmReceipt::STATUS_SKIPPED;
                    $message = 'Mapping customer "' . $internalCode . '" tidak ditemukan.';
                } elseif ($r['payment_date'] === null) {
                    $status = DbmReceipt::STATUS_SKIPPED;
                    $message = 'Tanggal pembayaran kosong.';
                } elseif ($dateProblem = $this->dateProblem($r['payment_date'])) {
                    $status = DbmReceipt::STATUS_SKIPPED;
                    $message = $dateProblem;
                }

                $bankAccount = $this->rules->bankAccount($r['bank_account'], $branch);

                $receipt = DbmReceipt::create([
                    'upload_id' => $upload->id,
                    'sequence_no' => $seq,
                    'transaction_id' => $r['transaction_id'] ?? null,
                    'branch' => $branch,
                    'payment_date' => $r['payment_date'],
                    'bank_account' => $bankAccount,
                    'cheque_no' => $r['cheque_no'] ?? null,
                    'cheque_date' => $r['cheque_date'] ?? $r['payment_date'],
                    'cheque_amount' => (float) ($r['cheque_amount'] ?? array_sum(array_column($r['lines'], 'payment_amount'))),
                    'bill_to_id' => $internalCode ?: null,
                    'bill_to_id_ext' => $extCode,
                    'is_ppn' => $isPpn,
                    'ar_overpay' => $r['ar_overpay'] ?? null,
                    'overpay_used' => $r['overpay_used'] ?? null,
                    'description' => $r['description'] ?? null,
                    'status' => $status,
                    'message' => $message,
                ]);

                foreach ($r['lines'] as $line) {
                    $amount = (float) $line['payment_amount'];
                    $discounts = $line['discount_lines'] ?? [];

                    $receipt->lines()->create([
                        'ar_invoice_id' => (string) $line['ar_invoice_id'],
                        'payment_amount' => $amount,
                        'disctaken_amount' => (float) ($line['disctaken_amount'] ?? 0),
                        'disc_account' => $discounts[0]['accountNo'] ?? null,
                        'xml_discount_lines' => $discounts !== [] ? $discounts : null,
                    ]);

                    // Retur / baris negatif tidak dikirim sebagai pembayaran.
                    if ($amount <= 0) {
                        $warnings[] = $seq . ': invoice ' . $line['ar_invoice_id'] . ' bernilai <= 0, periksa manual.';
                    }
                }

                // Upload ulang: versi lama yang belum terkirim ditandai diganti.
                if ($seq !== '' && $status === DbmReceipt::STATUS_READY) {
                    DbmReceipt::where('sequence_no', $seq)
                        ->where('id', '!=', $receipt->id)
                        ->whereIn('status', [DbmReceipt::STATUS_DRAFT, DbmReceipt::STATUS_READY, DbmReceipt::STATUS_FAILED])
                        ->update([
                            'status' => DbmReceipt::STATUS_SKIPPED,
                            'message' => 'Diganti data upload terbaru (' . $upload->file_name . ').',
                        ]);
                }
            }

            return ['upload' => $upload->fresh('receipts'), 'warnings' => $warnings];
        });
    }

    /**
     * Pastikan total/DPP/PPN invoice tersedia (dari Accurate Online), lalu
     * hitung diskon PPN dan biaya penutup untuk tiap baris.
     *
     * @return array{missing:array<int,string>,lunas:array<int,string>}
     */
    public function ensureInvoiceData(DbmReceipt $receipt): array
    {
        $receipt->loadMissing('lines');

        $missing = [];
        $lunas = [];
        $pending = $receipt->lines
            ->filter(fn (DbmReceiptLine $line) => $line->invoice_total === null)
            ->pluck('ar_invoice_id')
            ->map(fn ($no) => (string) $no)
            ->unique()
            ->values()
            ->all();

        if ($pending !== [] && $this->client->configured()) {
            $requests = array_map(fn ($no) => [
                'path' => '/accurate/api/sales-invoice/list.do',
                'query' => [
                    'filter.number.op' => 'EQUAL',
                    'filter.number.val' => $no,
                    'sp.pageSize' => 2,
                    'fields' => 'id,number,totalAmount,dppAmount,tax1Amount,statusName',
                ],
            ], $pending);

            $rows = [];
            $retry = [];

            foreach ($this->client->getMany($requests, 4) as $i => $res) {
                $no = (string) ($pending[$i] ?? '');
                $row = ($res['ok'] ?? false) ? ($res['body']['d'][0] ?? null) : null;
                if (is_array($row)) {
                    $rows[$no] = $row;
                } else {
                    $retry[] = $no;
                }
            }

            // Rate limit Accurate (8 request/detik): ulangi satu per satu.
            foreach ($retry as $no) {
                usleep(220000);
                $res = $this->client->get('/accurate/api/sales-invoice/list.do', [
                    'filter.number.op' => 'EQUAL',
                    'filter.number.val' => $no,
                    'sp.pageSize' => 2,
                    'fields' => 'id,number,totalAmount,dppAmount,tax1Amount,statusName',
                ]);
                $row = ($res['ok'] ?? false) ? ($res['body']['d'][0] ?? null) : null;
                if (is_array($row)) {
                    $rows[$no] = $row;
                } else {
                    $missing[] = $no;
                }
            }

            foreach ($rows as $no => $row) {
                if (strcasecmp((string) ($row['statusName'] ?? ''), 'Lunas') === 0) {
                    $lunas[] = $no;
                }
            }

            foreach ($receipt->lines as $line) {
                $row = $rows[(string) $line->ar_invoice_id] ?? null;
                if ($row === null) {
                    continue;
                }
                $line->forceFill([
                    'invoice_total' => (float) ($row['totalAmount'] ?? 0),
                    'invoice_dpp' => (float) ($row['dppAmount'] ?? 0),
                    'invoice_ppn' => (float) ($row['tax1Amount'] ?? 0),
                ])->save();
            }
        } elseif ($pending !== [] && ! $this->client->configured()) {
            $missing = $pending;
        }

        $this->applyDiscounts($receipt);

        return [
            'missing' => array_values(array_unique($missing)),
            'lunas' => array_values(array_unique($lunas)),
        ];
    }

    /**
     * Hitung diskon PPN per invoice + biaya penutup selisih kecil.
     * Diskon PPN dibagi proporsional ke baris-baris invoice yang sama.
     */
    public function applyDiscounts(DbmReceipt $receipt): void
    {
        $receipt->loadMissing('lines');

        foreach ($receipt->lines->groupBy('ar_invoice_id') as $lines) {
            /** @var DbmReceiptLine $first */
            $first = $lines->first();

            if ($first->invoice_total === null) {
                foreach ($lines as $line) {
                    $line->forceFill([
                        'ppn_discount' => 0,
                        'fee_amount' => 0,
                        'fee_account' => null,
                    ])->save();
                }
                continue;
            }

            $total = (float) $first->invoice_total;
            $dpp = (float) $first->invoice_dpp;
            $ppn = (float) $first->invoice_ppn;

            $settled = 0.0;
            foreach ($lines as $line) {
                $settled += (float) $line->payment_amount + $line->xmlDiscountTotal();
            }
            $settled = round($settled, 2);

            $ppnDiscount = $this->rules->ppnDiscount($settled, $total, $dpp, $ppn);
            $residual = round($total - $settled - $ppnDiscount, 2);
            $fee = $this->rules->residualFee($residual);

            $largestId = $lines
                ->sortByDesc(fn (DbmReceiptLine $line) => (float) $line->payment_amount + $line->xmlDiscountTotal())
                ->first()
                ?->id;

            $remaining = $ppnDiscount;
            $lastIndex = $lines->count() - 1;
            $index = 0;

            foreach ($lines as $line) {
                $base = (float) $line->payment_amount + $line->xmlDiscountTotal();

                if ($settled <= 0) {
                    $share = 0.0;
                } elseif ($index === $lastIndex) {
                    $share = $remaining;
                } else {
                    $share = min($remaining, round($ppnDiscount * $base / $settled, 2));
                }
                $remaining = round($remaining - $share, 2);

                $lineFee = ($fee['amount'] > 0 && $line->id === $largestId) ? $fee['amount'] : 0.0;

                $line->forceFill([
                    'ppn_discount' => $share,
                    'fee_amount' => $lineFee,
                    'fee_account' => $lineFee > 0 ? $fee['account'] : null,
                ])->save();

                $index++;
            }
        }
    }

    /**
     * Sinkronkan mapping customer untuk receipt yang belum terkirim.
     *
     * Mapping bisa berubah setelah XML diupload (mis. kode customer dikoreksi),
     * sedangkan bill_to_id_ext tersimpan saat upload. Method ini menghitung ulang
     * kode external dari mapping terbaru dan memperbarui receipt bila berbeda.
     * Receipt berstatus "sent" tidak pernah diubah agar tetap sama dengan Accurate.
     *
     * @param  array<int,int>  $ids
     * @return array<int,array<string,mixed>>
     */
    public function revalidateMapping(?int $uploadId = null, array $ids = []): array
    {
        $query = DbmReceipt::query();

        if ($uploadId !== null) {
            $query->where('upload_id', $uploadId);
        }
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $receipts = $query
            ->whereNotIn('status', [DbmReceipt::STATUS_SENT])
            ->orderBy('id')
            ->get();

        $results = [];

        foreach ($receipts as $receipt) {
            $oldExt = trim((string) $receipt->bill_to_id_ext);
            $base = [
                'id' => $receipt->id,
                'sequence_no' => $receipt->sequence_no,
                'old_ext' => $oldExt,
            ];

            if (! $this->rules->isDbm($receipt->sequence_no)) {
                $results[] = $base + [
                    'status' => 'skipped',
                    'message' => 'Bukan DBM (DKM) — tetap dilewati.',
                ];
                continue;
            }

            // Tanggal tidak wajar tidak boleh diaktifkan lagi hanya karena
            // mapping customer sudah tersedia; XML harus diunggah ulang.
            $dateProblem = $this->dateProblem($receipt->payment_date?->format('Y-m-d'));
            if ($dateProblem !== null) {
                if ($receipt->status !== DbmReceipt::STATUS_SKIPPED || $receipt->message !== $dateProblem) {
                    $receipt->update([
                        'status' => DbmReceipt::STATUS_SKIPPED,
                        'message' => $dateProblem,
                    ]);
                }

                $results[] = $base + [
                    'status' => 'skipped',
                    'message' => $dateProblem,
                ];
                continue;
            }

            $internal = trim((string) $receipt->bill_to_id);
            $branch = $receipt->branch ?? 'JKT';
            $ext = $internal !== '' ? $this->rules->externalCode($internal, $branch) : null;

            if ($ext === null) {
                $results[] = $base + [
                    'status' => 'skipped',
                    'message' => 'Mapping "' . $internal . '" masih belum ada.',
                ];
                continue;
            }

            if ($oldExt === $ext) {
                $results[] = $base + [
                    'status' => 'unchanged',
                    'message' => 'Mapping sudah sesuai: ' . $ext,
                ];
                continue;
            }

            $isPpn = $this->rules->isKenaPpn($ext);
            $updates = [
                'bill_to_id_ext' => $ext,
                'is_ppn' => $isPpn,
            ];

            // Receipt yang tertahan karena mapping lama (failed/skipped) diaktifkan
            // lagi. Status ready/draft/reverted hanya kode customernya yang diubah.
            $wasBlocked = in_array($receipt->status, [DbmReceipt::STATUS_SKIPPED, DbmReceipt::STATUS_FAILED], true);
            if ($wasBlocked) {
                $updates['status'] = DbmReceipt::STATUS_READY;
                $updates['message'] = null;
            }

            $receipt->update($updates);

            $results[] = $base + [
                'status' => $wasBlocked ? 'ready' : 'updated',
                'new_ext' => $ext,
                'message' => 'Mapping diperbarui: ' . ($oldExt !== '' ? $oldExt : '(kosong)') . ' → ' . $ext
                    . ($isPpn ? ' (PPN)' : ' (non-PPN)'),
            ];
        }

        return $results;
    }

    /**
     * Payload API sales-receipt/save.do dari satu receipt.
     *
     * Accurate Online menganggap paymentAmount sebagai nilai BRUTO:
     * invoicePayment = paymentAmount - detailDiscount. Karena itu
     * paymentAmount = uang XML + diskon XML + diskon PPN + biaya,
     * supaya chequeAmount tetap sama dan tidak ada overpay.
     *
     * @return array<string,mixed>
     */
    public function payload(DbmReceipt $receipt, ?int $existingId = null): array
    {
        $receipt->loadMissing('lines');
        $this->ensureInvoiceData($receipt);

        $detail = [];
        $branch = $receipt->branch ?? 'JKT';
        $discAccount = $this->rules->mapDiscountAccount($this->rules->discAccount(), $branch);
        $bankNo = $receipt->parent_receipt_id !== null
            ? $this->rules->clearingAccount()
            : $this->rules->bankAccount($receipt->bank_account, $branch);

        foreach ($receipt->lines as $line) {
            $lineData = $this->linePayloadData($line, $discAccount, $branch);

            $item = [
                'invoiceNo' => (string) $line->ar_invoice_id,
                'paymentAmount' => $lineData['payment_amount'],
            ];

            if ($lineData['discounts'] !== []) {
                $item['detailDiscount'] = $lineData['discounts'];
            }

            $detail[] = $item;
        }

        $payload = [
            'number' => (string) $receipt->sequence_no,
            'customerNo' => (string) $receipt->bill_to_id_ext,
            'transDate' => $this->apiDate($receipt->payment_date),
            'chequeDate' => $this->apiDate($receipt->cheque_date ?? $receipt->payment_date),
            'bankNo' => (string) $bankNo,
            'chequeAmount' => (float) $receipt->cheque_amount,
            'currencyCode' => 'IDR',
            'paymentMethod' => $this->rules->paymentMethod(),
            'detailInvoice' => $detail,
        ];

        if (trim((string) $receipt->cheque_no) !== '') {
            $payload['chequeNo'] = (string) $receipt->cheque_no;
        }
        if (trim((string) $receipt->description) !== '') {
            $payload['description'] = (string) $receipt->description;
        }
        if ($existingId !== null) {
            $payload['id'] = $existingId;
        }

        return $payload;
    }

    /**
     * Susun diskon efektif + paymentAmount satu baris.
     *
     * Bila total (uang + diskon + biaya) melebihi total invoice di Accurate
     * karena pembulatan (<= Rp10.000), diskon dipangkas sebesar kelebihan agar
     * paymentAmount tidak melebihi piutang. Kelebihan dicatat sebagai
     * Pendapatan Lain-lain lewat jurnal penyesuaian.
     *
     * @return array{
     *   discounts:array<int,array{accountNo:string,amount:float}>,
     *   payment_amount:float,
     *   rounding_gain:float,
     *   rounding_account:?string
     * }
     */
    private function linePayloadData(DbmReceiptLine $line, string $discAccount, string $branch): array
    {
        $discounts = [];

        if ((float) $line->ppn_discount > 0) {
            $discounts[] = [
                'accountNo' => $discAccount,
                'amount' => (float) $line->ppn_discount,
            ];
        }

        foreach ((array) $line->xml_discount_lines as $discount) {
            $accountNo = $this->rules->mapDiscountAccount((string) ($discount['accountNo'] ?? ''), $branch);
            $amount = (float) ($discount['amount'] ?? 0);
            if ($accountNo !== '' && $amount != 0.0) {
                $discounts[] = ['accountNo' => $accountNo, 'amount' => $amount];
            }
        }

        if ((float) $line->fee_amount > 0) {
            $discounts[] = [
                'accountNo' => (string) ($line->fee_account ?: PelunasanRules::BANK_FEE_ACCOUNT),
                'amount' => (float) $line->fee_amount,
            ];
        }

        $paymentAmount = round(
            (float) $line->payment_amount + array_sum(array_column($discounts, 'amount')),
            2
        );

        $roundingGain = 0.0;
        $roundingAccount = null;
        $cashExcess = 0.0;
        $cap = $line->invoice_total !== null ? (float) $line->invoice_total : null;

        if ($cap !== null && $paymentAmount > $cap + 0.005) {
            $excess = round($paymentAmount - $cap, 2);
            $remaining = $excess;

            // Pangkas diskon dulu sampai paymentAmount <= total invoice.
            for ($i = count($discounts) - 1; $i >= 0 && $remaining > 0; $i--) {
                $amount = (float) $discounts[$i]['amount'];
                $take = min($amount, $remaining);
                if ($take <= 0) {
                    continue;
                }

                if ($roundingAccount === null) {
                    $roundingAccount = (string) $discounts[$i]['accountNo'];
                }

                $newAmount = round($amount - $take, 2);
                if ($newAmount <= 0.005) {
                    unset($discounts[$i]);
                } else {
                    $discounts[$i]['amount'] = $newAmount;
                }

                $remaining = round($remaining - $take, 2);
            }

            $discounts = array_values($discounts);
            $trimmed = round($excess - $remaining, 2);

            if ($remaining > 0) {
                // Uang masuk sendiri melebihi total invoice: batasi paymentAmount
                // ke total invoice; sisa uang menjadi overpay customer di Accurate.
                $cashExcess = round($remaining, 2);
                $paymentAmount = round($cap, 2);
            } else {
                $paymentAmount = round(
                    (float) $line->payment_amount + array_sum(array_column($discounts, 'amount')),
                    2
                );
            }

            if ($trimmed > 0 && $roundingAccount !== null) {
                $roundingGain = $trimmed;
            }
        }

        return [
            'discounts' => $discounts,
            'payment_amount' => $paymentAmount,
            'rounding_gain' => $roundingGain,
            'rounding_account' => $roundingAccount,
            'cash_excess' => $cashExcess,
        ];
    }

    /**
     * Rencana jurnal selisih lebih pembulatan (<= Rp10.000) -> Pendapatan Lain-lain.
     *
     * @return array{
     *   amount:float,
     *   debit_accounts:array<string,float>,
     *   credit_account:string,
     *   number:string
     * }|null
     */
    private function roundingGainPlan(DbmReceipt $receipt): ?array
    {
        $receipt->loadMissing('lines');
        if ($receipt->lines->isEmpty()) {
            return null;
        }

        $branch = $receipt->branch ?? 'JKT';
        $discAccount = $this->rules->mapDiscountAccount($this->rules->discAccount(), $branch);
        $total = 0.0;
        $debits = [];

        foreach ($receipt->lines as $line) {
            $data = $this->linePayloadData($line, $discAccount, $branch);
            if ($data['rounding_gain'] <= 0 || $data['rounding_account'] === null) {
                continue;
            }

            $acc = (string) $data['rounding_account'];
            $debits[$acc] = round(($debits[$acc] ?? 0) + $data['rounding_gain'], 2);
            $total = round($total + $data['rounding_gain'], 2);
        }

        if ($total <= 0) {
            return null;
        }

        return [
            'amount' => $total,
            'debit_accounts' => $debits,
            'credit_account' => $this->rules->otherIncomeAccount(),
            'number' => 'RND-' . $receipt->sequence_no,
        ];
    }

    /**
     * Buat jurnal Dr akun diskon terkait / Cr Pendapatan Lain-lain untuk
     * selisih lebih pembulatan yang tidak bisa dijadikan diskon.
     *
     * @return array<string,mixed>
     */
    private function createRoundingGainJournal(DbmReceipt $receipt): array
    {
        $plan = $this->roundingGainPlan($receipt);
        if ($plan === null) {
            return ['ok' => true, 'skipped' => true, 'message' => 'Tidak ada selisih lebih pembulatan.'];
        }

        if (! $this->client->configured()) {
            return ['ok' => false, 'number' => $plan['number'], 'message' => 'API Accurate belum dikonfigurasi.'];
        }

        $existing = $this->client->findByNumber('journal-voucher', $plan['number']);
        if ($existing !== null) {
            return [
                'ok' => true,
                'skipped' => true,
                'id' => $existing['id'] ?? null,
                'number' => $plan['number'],
                'message' => 'Jurnal pembulatan sudah ada.',
            ];
        }

        $detail = [];
        foreach ($plan['debit_accounts'] as $account => $amount) {
            $detail[] = [
                'accountNo' => (string) $account,
                'amount' => $amount,
                'amountType' => 'DEBIT',
                'memo' => 'Penyesuaian pembulatan diskon - ' . $receipt->sequence_no,
            ];
        }
        $detail[] = [
            'accountNo' => $plan['credit_account'],
            'amount' => $plan['amount'],
            'amountType' => 'CREDIT',
            'memo' => 'Pendapatan lain-lain pembulatan - ' . $receipt->sequence_no,
        ];

        $payload = [
            'number' => $plan['number'],
            'transDate' => $this->apiDate($receipt->payment_date),
            'description' => 'Pembulatan selisih lebih - ' . $receipt->sequence_no,
            'detailJournalVoucher' => $detail,
        ];

        $res = $this->client->post('/accurate/api/journal-voucher/save.do', $payload);
        usleep(130000);

        if (! ($res['ok'] ?? false)) {
            return [
                'ok' => false,
                'number' => $plan['number'],
                'message' => $res['message'] ?? 'Gagal membuat jurnal pembulatan.',
            ];
        }

        $saved = $res['body']['r'] ?? $res['body']['d'] ?? null;

        return [
            'ok' => true,
            'id' => is_array($saved) ? ($saved['id'] ?? null) : null,
            'number' => $plan['number'],
            'amount' => $plan['amount'],
            'account' => $plan['credit_account'],
            'type' => 'Pendapatan Lain-lain',
        ];
    }

    private function deleteRoundingGainJournal(DbmReceipt $receipt): void
    {
        if ($this->roundingGainPlan($receipt) === null) {
            return;
        }

        $existing = $this->client->findByNumber(
            'journal-voucher',
            'RND-' . $receipt->sequence_no
        );

        if ($existing === null) {
            return;
        }

        $this->client->delete('journal-voucher', (int) $existing['id']);
        usleep(130000);
    }

    /**
     * Selisih LEBIH bayar: chequeAmount - total uang masuk (PAYMENTAMOUNT XML).
     * Accurate Online otomatis mencatat selisih ini sebagai overpay customer.
     */
    public function overpayExcess(DbmReceipt $receipt): float
    {
        $receipt->loadMissing('lines');
        $branch = $receipt->branch ?? 'JKT';
        $discAccount = $this->rules->mapDiscountAccount($this->rules->discAccount(), $branch);

        $applied = 0.0;
        foreach ($receipt->lines as $line) {
            $data = $this->linePayloadData($line, $discAccount, $branch);
            $applied += max(0.0, (float) $line->payment_amount - (float) $data['cash_excess']);
        }

        return round((float) $receipt->cheque_amount - $applied, 2);
    }

    /**
     * Rencana perlakuan selisih lebih bayar (tanpa menulis apa pun).
     *
     * @return array{amount:float,account:string,type:string,number:string}|null
     */
    public function overpayPlan(DbmReceipt $receipt): ?array
    {
        $excess = $this->overpayExcess($receipt);
        if ($excess <= 0) {
            return null;
        }

        $account = $this->rules->overpayAccount($excess);
        if ($account === null) {
            return null;
        }

        return [
            'amount' => $excess,
            'account' => $account,
            'type' => $account === $this->rules->otherIncomeAccount()
                ? 'Pendapatan Lain-lain'
                : 'Uang Titipan Customer',
            'number' => $this->overpayJournalNumber($receipt),
        ];
    }

    public function overpayJournalNumber(DbmReceipt $receipt): string
    {
        return 'OVP-' . $receipt->sequence_no;
    }

    /**
     * Buat jurnal reklasifikasi overpay:
     *   Dr Piutang Dagang (customer) / Cr Pendapatan Lain-lain atau Uang Titipan Customer.
     *
     * @return array<string,mixed>
     */
    public function createOverpayJournal(DbmReceipt $receipt): array
    {
        $plan = $this->overpayPlan($receipt);
        if ($plan === null) {
            return ['ok' => true, 'skipped' => true, 'message' => 'Tidak ada selisih lebih bayar.'];
        }

        if (! $this->client->configured()) {
            return ['ok' => false, 'message' => 'API Accurate belum dikonfigurasi.'];
        }

        $existing = $this->client->findByNumber('journal-voucher', $plan['number']);
        if ($existing !== null) {
            return [
                'ok' => true,
                'skipped' => true,
                'id' => $existing['id'] ?? null,
                'number' => $plan['number'],
                'message' => 'Jurnal selisih sudah ada.',
            ];
        }

        $payload = [
            'transDate' => $this->apiDate($receipt->payment_date),
            'number' => $plan['number'],
            'description' => 'Selisih lebih bayar ' . $receipt->sequence_no,
            'detailJournalVoucher' => [
                [
                    'accountNo' => $this->rules->arAccount(),
                    'amount' => $plan['amount'],
                    'amountType' => 'DEBIT',
                    'memo' => 'Kelebihan bayar ' . $receipt->sequence_no,
                    'customerNo' => (string) $receipt->bill_to_id_ext,
                    'subsidiaryType' => 'CUSTOMER',
                ],
                [
                    'accountNo' => $plan['account'],
                    'amount' => $plan['amount'],
                    'amountType' => 'CREDIT',
                    'memo' => $plan['type'] . ' ' . $receipt->sequence_no,
                ],
            ],
        ];

        $res = $this->client->post('/accurate/api/journal-voucher/save.do', $payload);
        usleep(130000);

        if (! ($res['ok'] ?? false)) {
            return [
                'ok' => false,
                'number' => $plan['number'],
                'message' => $res['message'] ?? 'Gagal membuat jurnal selisih.',
            ];
        }

        $saved = $res['body']['r'] ?? $res['body']['d'] ?? null;

        return [
            'ok' => true,
            'id' => is_array($saved) ? ($saved['id'] ?? null) : null,
            'number' => $plan['number'],
            'account' => $plan['account'],
            'amount' => $plan['amount'],
            'type' => $plan['type'],
        ];
    }

    /** Hapus jurnal selisih lebih bayar milik satu receipt (bila ada). */
    private function deleteOverpayJournal(DbmReceipt $receipt): void
    {
        if ($this->overpayExcess($receipt) <= 0) {
            return;
        }

        $existing = $this->client->findByNumber(
            'journal-voucher',
            $this->overpayJournalNumber($receipt)
        );

        if ($existing === null) {
            return;
        }

        $this->client->delete('journal-voucher', (int) $existing['id']);
        usleep(130000);
    }

    /**
     * Baca tahun-bulan dari nomor invoice (prefix DMXB/DMXS/SDMXS/SDMXB + YYMM).
     *
     * @return array{year:int,month:int,kind:string}|null
     */
    private function parseInvoiceNumber(?string $invoiceNo): ?array
    {
        $no = strtoupper(trim((string) $invoiceNo));
        if (! preg_match('/^(SDMXS|SDMXB|SDMX|DMXS|DMXB)(\d{2})(\d{2})/', $no, $matches)) {
            return null;
        }

        $year = 2000 + (int) $matches[2];
        $month = (int) $matches[3];
        if ($month < 1 || $month > 12) {
            return null;
        }

        return [
            'year' => $year,
            'month' => $month,
            'kind' => $year <= 2025 ? 'journal' : 'receipt',
        ];
    }

    /** 'journal' untuk tahun <= 2025, 'receipt' untuk 2026+. */
    private function invoiceKind(?string $invoiceNo): string
    {
        // Nomor di luar pola yang dikenal dianggap invoice lama -> jurnal.
        return $this->parseInvoiceNumber($invoiceNo)['kind'] ?? 'journal';
    }

    /**
     * Pisahkan baris receipt menjadi kelompok jurnal (<=2025) dan sales receipt (2026+).
     *
     * @return array{
     *   journal:\Illuminate\Support\Collection<int,DbmReceiptLine>,
     *   receipt:\Illuminate\Support\Collection<int,DbmReceiptLine>,
     *   mixed:bool
     * }
     */
    private function partitionInvoiceLines(DbmReceipt $receipt): array
    {
        $receipt->loadMissing('lines');

        $journal = $receipt->lines
            ->filter(fn (DbmReceiptLine $line) => $this->invoiceKind($line->ar_invoice_id) === 'journal')
            ->values();
        $receiptLines = $receipt->lines
            ->filter(fn (DbmReceiptLine $line) => $this->invoiceKind($line->ar_invoice_id) === 'receipt')
            ->values();

        return [
            'journal' => $journal,
            'receipt' => $receiptLines,
            'mixed' => $journal->isNotEmpty() && $receiptLines->isNotEmpty(),
        ];
    }

    /**
     * Rencana jurnal umum pelunasan untuk DBM yang invoice-nya tidak ada di
     * Accurate Online (tanpa menulis apa pun ke Accurate/DB).
     *
     * Debit  : bank (cheque) + diskon PPN + biaya + diskon XML
     * Kredit : piutang (110301) per invoice + selisih lebih bayar
     *
     * @return array<string,mixed>
     */
    public function journalPlan(DbmReceipt $receipt, bool $checkAccurate = true): array
    {
        $receipt->load('lines');

        $issues = [];
        $warnings = [];

        $partition = $this->partitionInvoiceLines($receipt);
        $isMixed = $partition['mixed'];
        $planLines = $isMixed ? $partition['journal']->values() : $receipt->lines;
        $receiptKindLines = $partition['receipt']->values();
        $receiptKindInvoices = $receiptKindLines
            ->pluck('ar_invoice_id')
            ->map(fn ($no) => (string) $no)
            ->filter(fn ($no) => $no !== '')
            ->unique()
            ->values()
            ->all();

        if (! $this->rules->isDbm($receipt->sequence_no)) {
            $issues[] = 'Nomor bukan DBM (uang masuk) — tidak bisa dibuat jurnal pelunasan.';
        }
        if ($receipt->status === DbmReceipt::STATUS_SENT) {
            $issues[] = 'Baris sudah berstatus Terkirim.';
        }
        if (trim((string) $receipt->bill_to_id_ext) === '') {
            $issues[] = 'Mapping customer "' . $receipt->bill_to_id . '" tidak ditemukan.';
        }
        if ($receipt->payment_date === null) {
            $issues[] = 'Tanggal pembayaran kosong.';
        } elseif ($dateProblem = $this->dateProblem($receipt->payment_date->format('Y-m-d'))) {
            $issues[] = $dateProblem;
        }
        if ((float) $receipt->cheque_amount <= 0) {
            $issues[] = 'Nilai chequeAmount <= 0.';
        }
        if ($receipt->lines->isEmpty()) {
            $issues[] = 'Tidak ada baris invoice.';
        }
        foreach ($receipt->lines as $line) {
            if ((float) $line->payment_amount <= 0) {
                $issues[] = 'Invoice ' . $line->ar_invoice_id . ' bernilai <= 0.';
            }
        }

        $invoices = $planLines
            ->groupBy(fn (DbmReceiptLine $line) => (string) $line->ar_invoice_id)
            ->map(fn ($lines) => [
                'invoice' => (string) $lines->first()->ar_invoice_id,
                'cash' => round((float) $lines->sum(fn (DbmReceiptLine $l) => (float) $l->payment_amount), 2),
                'xml_discount' => round((float) $lines->sum(fn (DbmReceiptLine $l) => $l->xmlDiscountTotal()), 2),
            ])
            ->values()
            ->all();

        $cashTotal = round((float) array_sum(array_column($invoices, 'cash')), 2);
        $cheque = $isMixed
            ? round((float) $planLines->sum(fn (DbmReceiptLine $line) => (float) $line->payment_amount), 2)
            : round((float) $receipt->cheque_amount, 2);

        if ($cheque + 0.005 < $cashTotal) {
            $issues[] = 'Nilai cheque lebih kecil dari total uang masuk invoice.';
        }

        // Semua invoice 2026 wajib lewat sales-receipt (Kirim ke Accurate).
        if (! $isMixed && $receiptKindLines->isNotEmpty()) {
            foreach ($receiptKindInvoices as $no) {
                $issues[] = 'Invoice ' . $no . ' (tahun 2026) wajib ada di Accurate — gunakan Kirim ke Accurate biasa.';
            }
        }

        if ($checkAccurate && $issues === []) {
            if (! $this->client->configured()) {
                $issues[] = 'API Accurate belum dikonfigurasi.';
            } elseif ($isMixed && $receiptKindInvoices !== []) {
                $requests = array_map(fn ($no) => [
                    'path' => '/accurate/api/sales-invoice/list.do',
                    'query' => [
                        'filter.number.op' => 'EQUAL',
                        'filter.number.val' => $no,
                        'sp.pageSize' => 2,
                        'fields' => 'id,number,statusName',
                    ],
                ], $receiptKindInvoices);

                $missing = [];
                $apiError = false;

                foreach ($this->client->getMany($requests, 4) as $i => $res) {
                    $no = (string) ($receiptKindInvoices[$i] ?? '');
                    if (! ($res['ok'] ?? false)) {
                        $apiError = true;
                        continue;
                    }
                    if (! is_array($res['body']['d'][0] ?? null)) {
                        $missing[] = $no;
                    }
                }

                foreach ($missing as $no) {
                    $issues[] = 'Invoice ' . $no . ' (tahun 2026) belum ada di Accurate.';
                }
                if ($apiError) {
                    $issues[] = 'Gagal memeriksa invoice ke Accurate. Coba lagi.';
                }
            }
        }

        $number = (string) $receipt->sequence_no;
        $dateLabel = $receipt->payment_date?->format('d/m/Y') ?? '';
        $branch = $receipt->branch ?? 'JKT';
        $customerNo = trim((string) $receipt->bill_to_id_ext);
        $customerName = $this->customerDisplayName($customerNo, $receipt->bill_to_id);
        $count = count($invoices);
        $bankNo = $this->rules->bankAccount($receipt->bank_account, $branch);
        $arNo = $this->rules->arAccount();
        $discAccount = $this->rules->discAccount();

        $debitLines = [];
        $creditLines = [];
        $debitTotal = 0.0;
        $creditTotal = 0.0;

        $bankMemo = 'Pelunasan Customer - ' . trim($customerNo . ' ' . $customerName)
            . ' - Tanggal ' . $dateLabel . ' - (' . $count . ' invoice)';
        $debitLines[] = [
            'account_no' => (string) $bankNo,
            'amount_type' => 'DEBIT',
            'amount' => $cheque,
            'memo' => $bankMemo,
        ];
        $debitTotal += $cheque;

        $details = DB::table('detail_sales')
            ->where('source_type', 'external')
            ->whereIn('doc_number', array_column($invoices, 'invoice'))
            ->get();

        $detailMap = [];
        foreach ($details as $detail) {
            $key = (string) $detail->doc_number;
            if (! isset($detailMap[$key]) || (string) $detail->customer_code === $customerNo) {
                $detailMap[$key] = $detail;
            }
        }

        $ppnTotal = 0.0;
        $feeByAccount = [];
        $xmlDiscountByAccount = [];
        $summary = [
            'cash' => 0.0,
            'xml_discount' => 0.0,
            'ppn_discount' => 0.0,
            'fee' => 0.0,
            'overpay' => 0.0,
            'invoices' => $count,
            'without_detail' => 0,
            'partial' => 0,
        ];

        foreach ($invoices as $index => $invoice) {
            $settled = round($invoice['cash'] + $invoice['xml_discount'], 2);
            $detail = $detailMap[$invoice['invoice']] ?? null;
            $ppnDiscount = 0.0;
            $fee = 0.0;
            $feeAccount = null;

            if ($detail !== null) {
                $total = (float) $detail->invoice_amount;
                $dpp = (float) $detail->amount;
                $ppn = (float) $detail->tax_base;

                $ppnDiscount = $this->rules->ppnDiscount($settled, $total, $dpp, $ppn);
                $residual = round($total - $settled - $ppnDiscount, 2);
                $feeInfo = $this->rules->residualFee($residual);
                $fee = (float) $feeInfo['amount'];
                $feeAccount = $feeInfo['account'];

                if ($residual > PelunasanRules::RESIDUAL_TOLERANCE) {
                    $summary['partial']++;
                    $warnings[] = 'Invoice ' . $invoice['invoice'] . ' dibayar sebagian; sisa '
                        . number_format($residual, 0, ',', '.') . ' tetap di piutang.';
                }
            } else {
                $summary['without_detail']++;
                $warnings[] = 'Data invoice ' . $invoice['invoice']
                    . ' tidak ada di data lokal; diskon PPN tidak dihitung.';
            }

            foreach ($planLines as $line) {
                if ((string) $line->ar_invoice_id !== $invoice['invoice']) {
                    continue;
                }
                foreach ((array) $line->xml_discount_lines as $discount) {
                    $acc = $this->rules->mapDiscountAccount((string) ($discount['accountNo'] ?? ''), $branch);
                    $amount = (float) ($discount['amount'] ?? 0);
                    if ($acc !== '' && $amount != 0.0) {
                        $xmlDiscountByAccount[$acc] = round(($xmlDiscountByAccount[$acc] ?? 0) + $amount, 2);
                    }
                }
            }

            $credit = round($settled + $ppnDiscount + $fee, 2);
            $ppnTotal += $ppnDiscount;
            if ($fee > 0 && $feeAccount !== null) {
                $feeByAccount[$feeAccount] = round(($feeByAccount[$feeAccount] ?? 0) + $fee, 2);
            }

            $creditLines[] = [
                'account_no' => (string) $arNo,
                'amount_type' => 'CREDIT',
                'amount' => $credit,
                'memo' => 'Pelunasan invoice - ' . $invoice['invoice'] . ' - '
                    . trim($customerNo . ' ' . $customerName) . ' - ' . $dateLabel
                    . ' - ' . ($index + 1) . '/' . $count,
                'customer_no' => $customerNo,
                'subsidiary_type' => 'CUSTOMER',
                'invoice' => $invoice['invoice'],
            ];
            $creditTotal += $credit;

            $summary['cash'] += $invoice['cash'];
            $summary['xml_discount'] += $invoice['xml_discount'];
        }

        if ($ppnTotal > 0) {
            $ppnTotal = round($ppnTotal, 2);
            $debitLines[] = [
                'account_no' => (string) $discAccount,
                'amount_type' => 'DEBIT',
                'amount' => $ppnTotal,
                'memo' => 'Diskon PPN - Pelunasan ' . $number,
            ];
            $debitTotal += $ppnTotal;
            $summary['ppn_discount'] = $ppnTotal;
        }

        foreach ($feeByAccount as $acc => $amount) {
            $debitLines[] = [
                'account_no' => (string) $acc,
                'amount_type' => 'DEBIT',
                'amount' => $amount,
                'memo' => 'Biaya penutup selisih - Pelunasan ' . $number,
            ];
            $debitTotal += $amount;
            $summary['fee'] += $amount;
        }

        foreach ($xmlDiscountByAccount as $acc => $amount) {
            $debitLines[] = [
                'account_no' => (string) $acc,
                'amount_type' => 'DEBIT',
                'amount' => $amount,
                'memo' => 'Diskon pelunasan - ' . $number,
            ];
            $debitTotal += $amount;
        }

        $overpay = round($cheque - $cashTotal, 2);
        if ($overpay > 0.005) {
            $overpayAccount = $this->rules->overpayAccount($overpay);
            if ($overpayAccount === null) {
                $issues[] = 'Akun selisih lebih bayar belum diatur.';
            } else {
                $creditLines[] = [
                    'account_no' => (string) $overpayAccount,
                    'amount_type' => 'CREDIT',
                    'amount' => $overpay,
                    'memo' => 'Selisih lebih bayar - ' . $number,
                ];
                $creditTotal += $overpay;
                $summary['overpay'] = $overpay;
            }
        }

        $lines = array_merge($debitLines, $creditLines);
        $debitTotal = round($debitTotal, 2);
        $creditTotal = round($creditTotal, 2);

        if ($issues === [] && abs($debitTotal - $creditTotal) > 0.01) {
            $issues[] = 'Jurnal tidak seimbang (debit ' . number_format($debitTotal, 2, ',', '.')
                . ' vs kredit ' . number_format($creditTotal, 2, ',', '.'). ').';
        }

        $splitInfo = null;
        if ($isMixed) {
            $splitInfo = [
                'sequence_no' => $this->nextSplitSequence((string) $receipt->sequence_no),
                'invoices' => $receiptKindInvoices,
                'cash' => round((float) $receiptKindLines->sum(
                    fn (DbmReceiptLine $line) => (float) $line->payment_amount
                ), 2),
                'lines' => $receiptKindLines->count(),
            ];
            $warnings[] = 'Invoice tahun 2026 (' . implode(', ', $receiptKindInvoices)
                . ') akan dipisah ke receipt ' . $splitInfo['sequence_no']
                . ' dan dikirim via Accurate.';
        }

        return [
            'ok' => $issues === [],
            'issues' => array_values(array_unique($issues)),
            'warnings' => array_values(array_unique($warnings)),
            'number' => $number,
            'trans_date' => $dateLabel,
            'trans_date_iso' => $receipt->payment_date?->format('Y-m-d'),
            'description' => $bankMemo,
            'customer_no' => $customerNo,
            'customer_name' => $customerName,
            'invoices' => $count,
            'lines' => $lines,
            'totals' => ['debit' => $debitTotal, 'credit' => $creditTotal],
            'summary' => $summary,
            'split' => $splitInfo,
        ];
    }

    /**
     * Receipt campuran (invoice 2025 + 2026): pecah baris 2026 ke receipt
     * turunan, buat jurnal untuk baris 2025, lalu kirim receipt 2026 via
     * Accurate. Jika salah satu gagal, keduanya direvert.
     *
     * @return array<string,mixed>
     */
    private function createMixedJournalAndReceipt(DbmReceipt $receipt, ?int $userId = null, ?array $previewPlan = null): array
    {
        $receipt->load('lines');
        $originalCheque = round((float) $receipt->cheque_amount, 2);
        $partition = $this->partitionInvoiceLines($receipt);
        $childSeq = $this->nextSplitSequence((string) $receipt->sequence_no);

        $salesLines = $partition['receipt'];
        $salesCheque = round((float) $salesLines->sum(
            fn (DbmReceiptLine $line) => (float) $line->payment_amount
        ), 2);
        $journalCheque = round((float) $partition['journal']->sum(
            fn (DbmReceiptLine $line) => (float) $line->payment_amount
        ), 2);

        $child = DbmReceipt::create([
            'upload_id' => $receipt->upload_id,
            'parent_receipt_id' => $receipt->id,
            'sequence_no' => $childSeq,
            'transaction_id' => $receipt->transaction_id,
            'branch' => $receipt->branch,
            'payment_date' => $receipt->payment_date,
            'bank_account' => $receipt->bank_account,
            'cheque_no' => $receipt->cheque_no,
            'cheque_date' => $receipt->cheque_date,
            'cheque_amount' => $salesCheque,
            'bill_to_id' => $receipt->bill_to_id,
            'bill_to_id_ext' => $receipt->bill_to_id_ext,
            'is_ppn' => $receipt->is_ppn,
            'description' => $receipt->description,
            'status' => DbmReceipt::STATUS_READY,
        ]);

        foreach ($salesLines as $line) {
            $line->forceFill([
                'receipt_id' => $child->id,
                'ppn_discount' => 0,
                'fee_amount' => 0,
                'fee_account' => null,
            ])->save();
        }

        $receipt->update(['cheque_amount' => $journalCheque]);
        $receipt->load('lines');

        $plan = $this->journalPlan($receipt, true);
        if (! $plan['ok']) {
            $message = implode(' ', $plan['issues']);
            $this->rollbackSplitLocal($receipt, $message);
            $receipt->update(['cheque_amount' => $originalCheque]);

            return [
                'ok' => false,
                'id' => $receipt->id,
                'sequence_no' => $receipt->sequence_no,
                'message' => $message,
                'plan' => $plan,
            ];
        }

        $journalResult = $this->createReceiptJournal($receipt, $userId, $plan);
        if (! ($journalResult['ok'] ?? false)) {
            $failure = (string) ($journalResult['message'] ?? 'Gagal membuat jurnal.');
            $this->rollbackSplitLocal($receipt, $failure);
            $receipt->update(['cheque_amount' => $originalCheque]);

            return [
                'ok' => false,
                'id' => $receipt->id,
                'sequence_no' => $receipt->sequence_no,
                'message' => $failure,
                'plan' => $plan,
            ];
        }

        $pushResults = $this->push([$child->id], false, $userId);
        $childFailed = null;

        foreach ($pushResults as $pushResult) {
            $status = $pushResult['status'] ?? null;
            if (! in_array($status, ['sent', 'skipped'], true)) {
                $childFailed = (string) ($pushResult['message'] ?? ('status ' . $status));
                break;
            }
        }

        $childFresh = DbmReceipt::find($child->id);
        if ($childFailed === null && $childFresh?->status !== DbmReceipt::STATUS_SENT) {
            $childFailed = 'Receipt turunan ' . $childSeq . ' belum terkirim.';
        }

        if ($childFailed !== null) {
            $failure = 'Receipt ' . $childSeq . ' gagal: ' . $childFailed;
            $rollbackErrors = $this->rollbackSplitPair($receipt, $failure);
            $receipt->update(['cheque_amount' => $originalCheque]);
            $message = $rollbackErrors === []
                ? $failure . ' Semua transaksi terkait telah direvert.'
                : $failure . ' Rollback gagal: ' . implode('; ', $rollbackErrors);

            return [
                'ok' => false,
                'id' => $receipt->id,
                'sequence_no' => $receipt->sequence_no,
                'message' => $message,
                'plan' => $plan,
            ];
        }

        $fresh = $receipt->fresh();

        return [
            'ok' => true,
            'status' => 'sent',
            'id' => $receipt->id,
            'sequence_no' => $receipt->sequence_no,
            'accurate_id' => $fresh?->accurate_id,
            'accurate_number' => $fresh?->accurate_number ?: $receipt->sequence_no,
            'message' => 'Jurnal ' . $receipt->sequence_no . ' dibuat dan invoice 2026 dikirim via ' . $childSeq . '.',
            'lines' => $plan['lines'],
            'totals' => $plan['totals'],
            'split' => [
                'sequence_no' => $childSeq,
                'results' => $pushResults,
            ],
        ];
    }

    /**
     * Buat jurnal umum pelunasan di Accurate Online lalu tandai baris Terkirim.
     *
     * @return array<string,mixed>
     */
    public function createReceiptJournal(DbmReceipt $receipt, ?int $userId = null, ?array $plan = null): array
    {
        $plan = $plan ?? $this->journalPlan($receipt, true);

        if (! $plan['ok']) {
            return [
                'ok' => false,
                'id' => $receipt->id,
                'sequence_no' => $receipt->sequence_no,
                'message' => implode(' ', $plan['issues']),
                'plan' => $plan,
            ];
        }

        $receipt->load('lines');
        if ($this->partitionInvoiceLines($receipt)['mixed']) {
            return $this->createMixedJournalAndReceipt($receipt, $userId, $plan);
        }

        $number = (string) $receipt->sequence_no;

        $existing = $this->client->findByNumber('journal-voucher', $number);
        if ($existing !== null && isset($existing['id'])) {
            $receipt->update([
                'status' => DbmReceipt::STATUS_SENT,
                'created_via' => DbmReceipt::CREATED_VIA_JOURNAL,
                'accurate_id' => (int) $existing['id'],
                'accurate_number' => (string) ($existing['number'] ?? $number),
                'sent_at' => now(),
                'message' => 'Jurnal umum sudah ada di Accurate.',
            ]);

            return [
                'ok' => true,
                'skipped' => true,
                'status' => 'exists',
                'id' => $receipt->id,
                'sequence_no' => $number,
                'accurate_id' => $existing['id'],
                'accurate_number' => (string) ($existing['number'] ?? $number),
                'message' => 'Jurnal umum sudah ada di Accurate — baris ditandai Terkirim.',
                'lines' => $plan['lines'],
                'totals' => $plan['totals'],
            ];
        }

        $payload = [
            'number' => $plan['number'],
            'transDate' => $plan['trans_date'],
            'description' => $plan['description'],
            'detailJournalVoucher' => array_map(function ($line) {
                $item = [
                    'accountNo' => $line['account_no'],
                    'amount' => $line['amount'],
                    'amountType' => $line['amount_type'],
                    'memo' => $line['memo'],
                ];
                if (trim((string) ($line['customer_no'] ?? '')) !== '') {
                    $item['customerNo'] = $line['customer_no'];
                    $item['subsidiaryType'] = $line['subsidiary_type'] ?? 'CUSTOMER';
                }

                return $item;
            }, $plan['lines']),
        ];

        $response = $this->client->post('/accurate/api/journal-voucher/save.do', $payload);
        usleep(130000);

        if (! ($response['ok'] ?? false)) {
            $message = $response['message'] ?? 'Gagal membuat jurnal umum di Accurate.';
            $receipt->update([
                'message' => 'Jurnal umum gagal dibuat: ' . $message,
                'request_json' => json_encode($payload),
                'response_json' => $this->responseLog($response['body'] ?? [], true),
            ]);

            return [
                'ok' => false,
                'id' => $receipt->id,
                'sequence_no' => $number,
                'message' => $message,
                'lines' => $plan['lines'],
                'totals' => $plan['totals'],
            ];
        }

        $saved = is_array($response['body']['d'] ?? null) ? $response['body']['d'] : [];
        $accurateId = $saved['id'] ?? null;
        $accurateNumber = $saved['number'] ?? null;

        if ($accurateId === null) {
            $found = $this->client->findByNumber('journal-voucher', $number);
            $accurateId = $found['id'] ?? null;
            $accurateNumber = $found['number'] ?? null;
        }

        $receipt->update([
            'status' => DbmReceipt::STATUS_SENT,
            'created_via' => DbmReceipt::CREATED_VIA_JOURNAL,
            'accurate_id' => $accurateId !== null ? (int) $accurateId : null,
            'accurate_number' => (string) ($accurateNumber ?: $number),
            'sent_at' => now(),
            'message' => 'Jurnal umum ' . $number . ' dibuat di Accurate.',
            'request_json' => json_encode($payload),
            'response_json' => $this->responseLog($response['body'] ?? []),
        ]);

        return [
            'ok' => true,
            'status' => 'sent',
            'id' => $receipt->id,
            'sequence_no' => $number,
            'accurate_id' => $accurateId,
            'accurate_number' => (string) ($accurateNumber ?: $number),
            'message' => 'Jurnal umum ' . $number . ' berhasil dibuat.',
            'lines' => $plan['lines'],
            'totals' => $plan['totals'],
        ];
    }

    /**
     * Nama customer untuk deskripsi jurnal (mapping eksternal, fallback kode internal).
     */
    private function customerDisplayName(string $customerNo, ?string $fallback = null): string
    {
        try {
            $name = MappingCustomer::query()
                ->where('kode_external', $customerNo)
                ->orderByRaw("CASE WHEN nama_external IS NULL OR nama_external = '' THEN 1 ELSE 0 END")
                ->value('nama_external');
        } catch (\Throwable) {
            $name = null;
        }

        $name = trim((string) $name);
        if ($name !== '') {
            return $name;
        }

        return trim((string) $fallback) ?: $customerNo;
    }

    /**
     * Validasi lokal + ambil data invoice (total/DPP/PPN) dari Accurate.
     *
     * @return array{ok:bool,issues:array<int,string>,warnings:array<int,string>}
     */
    public function validate(DbmReceipt $receipt): array
    {
        $issues = [];
        $warnings = [];
        $receipt->loadMissing('lines');

        if (! $this->rules->isDbm($receipt->sequence_no)) {
            $issues[] = 'Nomor bukan DBM (uang masuk).';
        }
        if ($receipt->bill_to_id_ext === null || $receipt->bill_to_id_ext === '') {
            $issues[] = 'Mapping customer "' . $receipt->bill_to_id . '" tidak ditemukan.';
        }
        if ($receipt->payment_date === null) {
            $issues[] = 'Tanggal pembayaran kosong.';
        } elseif ($dateProblem = $this->dateProblem($receipt->payment_date->format('Y-m-d'))) {
            $issues[] = $dateProblem;
        }
        if ((float) $receipt->cheque_amount <= 0) {
            $issues[] = 'Nilai chequeAmount <= 0.';
        }
        if ($receipt->lines->isEmpty()) {
            $issues[] = 'Tidak ada baris invoice.';
        }

        foreach ($receipt->lines as $line) {
            if ((float) $line->payment_amount <= 0) {
                $issues[] = 'Invoice ' . $line->ar_invoice_id . ' bernilai <= 0.';
            }
        }

        if ($this->client->configured() && $issues === []) {
            $sync = $this->ensureInvoiceData($receipt);

            foreach ($sync['missing'] as $no) {
                $issues[] = 'Invoice ' . $no . ' belum ada / gagal dibaca di Accurate.';
            }
            foreach ($sync['lunas'] as $no) {
                $warnings[] = 'Invoice ' . $no . ' sudah Lunas di Accurate.';
            }
        }

        return ['ok' => $issues === [], 'issues' => $issues, 'warnings' => $warnings];
    }

    /**
     * Kirim / dry-run sekumpulan receipt.
     *
     * @param  array<int,int>  $ids
     * @return array<int,array<string,mixed>>
     */
    public function push(array $ids, bool $dryRun, ?int $userId = null): array
    {
        $receipts = DbmReceipt::with('lines')->whereIn('id', $ids)->orderBy('id')->get();
        $results = [];

        foreach ($receipts as $receipt) {
            // Receipt asli yang sudah terkirim tapi masih punya turunan belum
            // terkirim adalah kondisi setengah jalan (mis. percobaan lama gagal).
            // Revert dulu seluruh pasangan agar saldo clearing/titipan bersih,
            // lalu proses ulang dari awal dengan aturan terbaru.
            if ($receipt->status === DbmReceipt::STATUS_SENT) {
                $children = $this->allChildren($receipt);
                $pendingChildren = $children->filter(fn (DbmReceipt $child) => in_array($child->status, [
                    DbmReceipt::STATUS_DRAFT,
                    DbmReceipt::STATUS_READY,
                    DbmReceipt::STATUS_FAILED,
                ], true));

                if ($pendingChildren->isEmpty()) {
                    $results[] = $this->pushResultBase($receipt) + [
                        'status' => 'skipped',
                        'message' => 'Sudah terkirim (' . ($receipt->accurate_number ?: $receipt->sequence_no) . ').',
                    ];
                    continue;
                }

                if ($dryRun) {
                    foreach ($pendingChildren as $child) {
                        $results[] = $this->pushSingle($child, $dryRun, $userId);
                    }
                    continue;
                }

                $rollbackErrors = $this->rollbackSplitPair(
                    $receipt,
                    'Reset otomatis: receipt turunan belum terkirim.'
                );

                if ($rollbackErrors !== []) {
                    $message = 'Gagal reset transaksi turunan: ' . implode('; ', $rollbackErrors);
                    $receipt->update(['status' => DbmReceipt::STATUS_FAILED, 'message' => $message]);
                    $results[] = $this->pushResultBase($receipt) + [
                        'status' => 'failed',
                        'message' => $message,
                    ];
                    continue;
                }

                $receipt = $receipt->fresh('lines');
            }

            // Tanggal invoice diambil dari Accurate Online; bila gagal, fallback
            // ke data lokal detail_sales. Invoice yang tanggalnya setelah tanggal
            // pembayaran dipisah ke receipt turunan yang dibayar lewat akun
            // clearing titipan (Kas & Bank).
            $this->syncInvoiceMeta($receipt);
            $this->fillInvoiceDatesFromLocal($receipt);
            $this->splitDeferredInvoices($receipt);
            $hasChildren = $this->hasAnyChildren($receipt);
            $isDepositParent = $hasChildren && $receipt->lines->isEmpty();

            $originalIndex = count($results);
            $result = $isDepositParent
                ? $this->pushDepositParent($receipt, $dryRun, $userId)
                : $this->pushSingle($receipt, $dryRun, $userId);
            $results[] = $result;

            $originalSent = $result['status'] === 'sent'
                || (! $dryRun && DbmReceipt::whereKey($receipt->id)->value('status') === DbmReceipt::STATUS_SENT);

            if ($dryRun) {
                if ($result['status'] === 'ready' && $hasChildren) {
                    foreach ($this->pendingChildren($receipt) as $child) {
                        $results[] = $this->pushSingle($child, $dryRun, $userId);
                    }
                }
                continue;
            }

            if (! $originalSent) {
                // Induk gagal/dilewati sebelum terkirim: kembalikan struktur lokal
                // (baris turunan kembali ke induk) supaya percobaan ulang bersih.
                if ($hasChildren) {
                    $message = (string) ($result['message'] ?? 'Gagal mengirim receipt.');
                    $this->rollbackSplitLocal($receipt, $message);
                    $results[$originalIndex] = $result;
                }
                continue;
            }

            // Jurnal titipan/clearing wajib berhasil. Jika gagal, batalkan juga
            // receipt induk yang sudah terlanjur dibuat di Accurate.
            if (($result['overpay'] ?? null) !== null && ! ($result['journal']['ok'] ?? false)) {
                $failure = 'Jurnal titipan gagal: ' . ($result['journal']['message'] ?? 'unknown');
                $rollbackErrors = $this->rollbackSplitPair($receipt, $failure);
                $message = $rollbackErrors === []
                    ? $failure . ' Semua transaksi terkait telah direvert.'
                    : $failure . ' Rollback gagal: ' . implode('; ', $rollbackErrors);

                array_splice($results, $originalIndex, 1);
                $results[] = $this->pushResultBase($receipt) + [
                    'status' => 'failed',
                    'message' => $message,
                ];
                continue;
            }

            $children = $hasChildren ? $this->allChildren($receipt) : collect();
            $childResults = [];
            $childSeqs = [];
            $failure = null;

            foreach ($children as $child) {
                if ($child->status === DbmReceipt::STATUS_SENT) {
                    $childSeqs[] = $child->sequence_no;
                    continue;
                }

                $childResult = $this->pushSingle($child, false, $userId);
                $childFresh = $child->fresh();
                $childOk = ($childResult['status'] ?? null) === 'sent'
                    || $childFresh?->status === DbmReceipt::STATUS_SENT;

                if (! $childOk) {
                    $failure = 'Transaksi turunan ' . $child->sequence_no . ' gagal: '
                        . ($childResult['message'] ?? 'unknown');
                    break;
                }

                $childResults[] = $childResult;
                $childSeqs[] = $child->sequence_no;
            }

            if ($failure !== null) {
                // Rule atomik: salah satu gagal -> revert induk + semua turunan
                // di Accurate lalu kembalikan baris ke receipt induk lokal.
                $rollbackErrors = $this->rollbackSplitPair($receipt, $failure);
                $message = $rollbackErrors === []
                    ? $failure . ' Semua transaksi terkait telah direvert.'
                    : $failure . ' Rollback gagal: ' . implode('; ', $rollbackErrors);

                array_splice($results, $originalIndex);
                $results[] = $this->pushResultBase($receipt) + [
                    'status' => 'failed',
                    'message' => $message,
                ];
                continue;
            }

            foreach ($childResults as $childResult) {
                $results[] = $childResult;
            }

            if ($childSeqs !== []) {
                $results[$originalIndex]['message'] = trim(
                    (string) ($results[$originalIndex]['message'] ?? '')
                    . ' Dipecah ke titipan customer: ' . implode(', ', $childSeqs) . '.'
                );
            }
        }

        return $results;
    }

    /** @return array<string,mixed> */
    private function pushResultBase(DbmReceipt $receipt): array
    {
        return [
            'id' => $receipt->id,
            'sequence_no' => $receipt->sequence_no,
            'customer_no' => $receipt->bill_to_id_ext,
            'amount' => (float) $receipt->cheque_amount,
            'payment_date' => $this->apiDate($receipt->payment_date),
        ];
    }

    /**
     * Receipt turunan (hasil pemecahan) yang belum terkirim.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int,DbmReceipt>
     */
    private function pendingChildren(DbmReceipt $receipt)
    {
        return DbmReceipt::with('lines')
            ->where('parent_receipt_id', $receipt->id)
            ->whereIn('status', [
                DbmReceipt::STATUS_DRAFT,
                DbmReceipt::STATUS_READY,
                DbmReceipt::STATUS_FAILED,
            ])
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int,DbmReceipt> */
    private function allChildren(DbmReceipt $receipt)
    {
        return DbmReceipt::with('lines')
            ->where('parent_receipt_id', $receipt->id)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();
    }

    private function hasAnyChildren(DbmReceipt $receipt): bool
    {
        return DbmReceipt::where('parent_receipt_id', $receipt->id)->exists();
    }

    /**
     * Rencana overpay efektif: receipt yang dipecah memakai akun clearing
     * titipan (Kas & Bank), bukan akun liabilitas 210205.
     *
     * @return array{amount:float,account:string,type:string,number:string}|null
     */
    private function effectiveOverpayPlan(DbmReceipt $receipt): ?array
    {
        $plan = $this->overpayPlan($receipt);
        if ($plan === null) {
            return null;
        }

        if ($this->hasAnyChildren($receipt)) {
            $plan['account'] = $this->rules->clearingAccount();
            $plan['type'] = 'Titipan Customer - Clearing';

            return $plan;
        }

        // Kelebihan uang masuk > Rp10.000 dibiarkan menggantung sebagai overpay
        // customer di Accurate (tanpa jurnal reklasifikasi).
        if ((float) $plan['amount'] > PelunasanRules::SMALL_DIFF_LIMIT) {
            return null;
        }

        return $plan;
    }

    /**
     * Jurnal overpay untuk receipt yang dipecah: Dr AR / Cr akun clearing.
     *
     * @param  array{amount:float,account:string,type:string,number:string}  $plan
     * @return array<string,mixed>
     */
    private function createSplitOverpayJournal(DbmReceipt $receipt, array $plan): array
    {
        if (! $this->client->configured()) {
            return ['ok' => false, 'message' => 'API Accurate belum dikonfigurasi.'];
        }

        $existing = $this->client->findByNumber('journal-voucher', $plan['number']);
        if ($existing !== null) {
            return [
                'ok' => true,
                'skipped' => true,
                'id' => $existing['id'] ?? null,
                'number' => $plan['number'],
                'message' => 'Jurnal selisih sudah ada.',
            ];
        }

        $payload = [
            'transDate' => $this->apiDate($receipt->payment_date),
            'number' => $plan['number'],
            'description' => 'Selisih lebih bayar ' . $receipt->sequence_no,
            'detailJournalVoucher' => [
                [
                    'accountNo' => $this->rules->arAccount(),
                    'amount' => $plan['amount'],
                    'amountType' => 'DEBIT',
                    'memo' => 'Kelebihan bayar ' . $receipt->sequence_no,
                    'customerNo' => (string) $receipt->bill_to_id_ext,
                    'subsidiaryType' => 'CUSTOMER',
                ],
                [
                    'accountNo' => $plan['account'],
                    'amount' => $plan['amount'],
                    'amountType' => 'CREDIT',
                    'memo' => $plan['type'] . ' ' . $receipt->sequence_no,
                ],
            ],
        ];

        $res = $this->client->post('/accurate/api/journal-voucher/save.do', $payload);
        usleep(130000);

        if (! ($res['ok'] ?? false)) {
            return [
                'ok' => false,
                'number' => $plan['number'],
                'message' => $res['message'] ?? 'Gagal membuat jurnal selisih.',
            ];
        }

        $saved = $res['body']['r'] ?? $res['body']['d'] ?? null;

        return [
            'ok' => true,
            'id' => is_array($saved) ? ($saved['id'] ?? null) : null,
            'number' => $plan['number'],
            'account' => $plan['account'],
            'amount' => $plan['amount'],
            'type' => $plan['type'],
        ];
    }

    /**
     * Kembalikan struktur lokal: semua baris turunan pindah ke induk, receipt
     * turunan dihapus, receipt induk ditandai gagal siap dicoba ulang.
     */
    private function rollbackSplitLocal(DbmReceipt $parent, string $message): void
    {
        $children = $this->allChildren($parent);

        foreach ($children as $child) {
            foreach ($child->lines as $line) {
                $line->forceFill([
                    'receipt_id' => $parent->id,
                    'ppn_discount' => 0,
                    'fee_amount' => 0,
                    'fee_account' => null,
                ])->save();
            }
            $child->delete();
        }

        $parent->update([
            'status' => DbmReceipt::STATUS_FAILED,
            'created_via' => DbmReceipt::CREATED_VIA_RECEIPT,
            'accurate_id' => null,
            'accurate_number' => null,
            'sent_at' => null,
            'request_json' => null,
            'response_json' => null,
            'message' => $message,
        ]);
        $parent->load('lines');
    }

    /**
     * Revert pasangan receipt induk + turunan di Accurate dan lokal.
     * Urutan hapus: receipt turunan -> jurnal OVP -> receipt induk.
     *
     * @return array<int,string> daftar error rollback (kosong = berhasil)
     */
    private function rollbackSplitPair(DbmReceipt $parent, string $message): array
    {
        $errors = [];
        $children = $this->allChildren($parent);

        foreach ($children as $child) {
            if ($child->status === DbmReceipt::STATUS_SENT || $child->accurate_id !== null) {
                $childId = $child->accurate_id;
                if ($childId === null) {
                    $found = $this->findReceipt((string) $child->sequence_no);
                    $childId = $found['id'] ?? null;
                }

                if ($childId !== null) {
                    $res = $this->client->delete('sales-receipt', (int) $childId);
                    usleep(130000);
                    if (! ($res['ok'] ?? false)) {
                        $errors[] = 'Hapus receipt ' . $child->sequence_no . ': '
                            . ($res['message'] ?? 'gagal');
                    }
                }
            }
        }

        if ($parent->created_via === DbmReceipt::CREATED_VIA_JOURNAL) {
            // Induk kasus semua invoice deferred dibuat sebagai jurnal titipan.
            try {
                $journalNumber = (string) $parent->sequence_no;
                $existing = $this->client->findByNumber('journal-voucher', $journalNumber);
                $journalId = $existing['id'] ?? $parent->accurate_id;
                if ($journalId !== null) {
                    $res = $this->client->delete('journal-voucher', (int) $journalId);
                    usleep(130000);
                    if (! ($res['ok'] ?? false)) {
                        $errors[] = 'Hapus jurnal titipan ' . $journalNumber . ': '
                            . ($res['message'] ?? 'gagal');
                    }
                }
            } catch (\Throwable $e) {
                $errors[] = 'Cek jurnal titipan: ' . $e->getMessage();
            }
        } else {
            $this->deleteRoundingGainJournal($parent);
            try {
                $journalNumber = $this->overpayJournalNumber($parent);
                $existing = $this->client->findByNumber('journal-voucher', $journalNumber);
                if ($existing !== null && isset($existing['id'])) {
                    $res = $this->client->delete('journal-voucher', (int) $existing['id']);
                    usleep(130000);
                    if (! ($res['ok'] ?? false)) {
                        $errors[] = 'Hapus jurnal ' . $journalNumber . ': ' . ($res['message'] ?? 'gagal');
                    }
                }
            } catch (\Throwable $e) {
                $errors[] = 'Cek jurnal OVP: ' . $e->getMessage();
            }

            if ($parent->status === DbmReceipt::STATUS_SENT || $parent->accurate_id !== null) {
                $parentId = $parent->accurate_id;
                if ($parentId === null) {
                    $found = $this->findReceipt((string) $parent->sequence_no);
                    $parentId = $found['id'] ?? null;
                }

                if ($parentId !== null) {
                    $res = $this->client->delete('sales-receipt', (int) $parentId);
                    usleep(130000);
                    if (! ($res['ok'] ?? false)) {
                        $errors[] = 'Hapus receipt induk ' . $parent->sequence_no . ': '
                            . ($res['message'] ?? 'gagal');
                    }
                }
            }
        }

        if ($errors !== []) {
            return $errors;
        }

        $this->rollbackSplitLocal($parent, $message . ' Semua transaksi terkait telah direvert.');

        return [];
    }

    /**
     * Receipt induk yang SEMUA baris invoicenya bertanggal setelah tanggal
     * pembayaran: tidak ada invoice yang bisa diterapkan di tanggal pembayaran,
     * jadi uang masuk dicatat sebagai titipan/clearing lewat jurnal:
     *   Dr Bank (cheque) / Cr Clearing Titipan.
     *
     * @return array<string,mixed>
     */
    private function pushDepositParent(DbmReceipt $receipt, bool $dryRun, ?int $userId = null): array
    {
        $base = $this->pushResultBase($receipt);

        if ($receipt->status === DbmReceipt::STATUS_SENT) {
            return $base + [
                'status' => 'skipped',
                'message' => 'Sudah terkirim (' . ($receipt->accurate_number ?: $receipt->sequence_no) . ').',
            ];
        }

        $branch = $receipt->branch ?? 'JKT';
        $bankNo = $this->rules->bankAccount($receipt->bank_account, $branch);
        $clearingNo = $this->rules->clearingAccount();
        $amount = round((float) $receipt->cheque_amount, 2);

        $payload = [
            'number' => (string) $receipt->sequence_no,
            'transDate' => $this->apiDate($receipt->payment_date),
            'description' => 'Titipan customer - ' . $receipt->sequence_no,
            'detailJournalVoucher' => [
                [
                    'accountNo' => $bankNo,
                    'amount' => $amount,
                    'amountType' => 'DEBIT',
                    'memo' => 'Uang masuk untuk titipan customer - ' . $receipt->sequence_no,
                ],
                [
                    'accountNo' => $clearingNo,
                    'amount' => $amount,
                    'amountType' => 'CREDIT',
                    'memo' => 'Titipan customer - ' . $receipt->sequence_no,
                ],
            ],
        ];

        if ($dryRun) {
            return $base + [
                'status' => 'ready',
                'message' => 'Jurnal titipan (dry-run).',
                'payload' => $payload,
                'lines' => [],
                'overpay' => null,
                'warnings' => [],
            ];
        }

        if (! $this->client->configured()) {
            $message = 'API Accurate belum dikonfigurasi.';
            $receipt->update(['status' => DbmReceipt::STATUS_FAILED, 'message' => $message]);

            return $base + ['status' => 'failed', 'message' => $message];
        }

        $existing = $this->client->findByNumber('journal-voucher', (string) $receipt->sequence_no);
        if ($existing !== null && isset($existing['id'])) {
            $receipt->update([
                'status' => DbmReceipt::STATUS_SENT,
                'created_via' => DbmReceipt::CREATED_VIA_JOURNAL,
                'accurate_id' => (int) $existing['id'],
                'accurate_number' => (string) ($existing['number'] ?? $receipt->sequence_no),
                'sent_at' => now(),
                'message' => 'Jurnal titipan sudah ada di Accurate.',
            ]);

            return $base + [
                'status' => 'sent',
                'message' => 'Jurnal titipan sudah ada di Accurate.',
                'accurate_id' => $existing['id'],
                'accurate_number' => (string) ($existing['number'] ?? $receipt->sequence_no),
                'lines' => [],
                'overpay' => null,
                'journal' => ['ok' => true, 'skipped' => true, 'id' => $existing['id'], 'number' => $receipt->sequence_no],
                'warnings' => [],
            ];
        }

        $res = $this->client->post('/accurate/api/journal-voucher/save.do', $payload);
        usleep(130000);

        if (! ($res['ok'] ?? false)) {
            $message = $res['message'] ?? 'Gagal membuat jurnal titipan di Accurate.';
            $receipt->update([
                'status' => DbmReceipt::STATUS_FAILED,
                'message' => $message,
                'request_json' => json_encode($payload),
                'response_json' => $this->responseLog($res['body'] ?? [], true),
            ]);

            return $base + ['status' => 'failed', 'message' => $message];
        }

        $saved = $res['body']['r'] ?? $res['body']['d'] ?? null;
        $journalId = is_array($saved) ? ($saved['id'] ?? null) : null;
        $journalNumber = is_array($saved) ? ($saved['number'] ?? null) : null;

        if ($journalId === null) {
            $found = $this->client->findByNumber('journal-voucher', (string) $receipt->sequence_no);
            $journalId = $found['id'] ?? null;
            $journalNumber = $found['number'] ?? null;
        }

        $receipt->update([
            'status' => DbmReceipt::STATUS_SENT,
            'created_via' => DbmReceipt::CREATED_VIA_JOURNAL,
            'accurate_id' => $journalId,
            'accurate_number' => (string) ($journalNumber ?: $receipt->sequence_no),
            'sent_at' => now(),
            'request_json' => json_encode($payload),
            'response_json' => $this->responseLog($res['body'] ?? []),
            'message' => 'Jurnal titipan ' . $receipt->sequence_no . ' dibuat di Accurate.',
        ]);

        return $base + [
            'status' => 'sent',
            'message' => 'Jurnal titipan ' . $receipt->sequence_no . ' dibuat di Accurate.',
            'accurate_id' => $journalId,
            'accurate_number' => (string) ($journalNumber ?: $receipt->sequence_no),
            'lines' => [],
            'overpay' => null,
            'journal' => [
                'ok' => true,
                'id' => $journalId,
                'number' => (string) ($journalNumber ?: $receipt->sequence_no),
                'account' => $clearingNo,
                'amount' => $amount,
                'type' => 'Titipan Customer - Clearing',
            ],
            'warnings' => [],
        ];
    }

    /**
     * Kirim satu receipt tanpa memecah barisnya.
     *
     * @return array<string,mixed>
     */
    private function pushSingle(DbmReceipt $receipt, bool $dryRun, ?int $userId = null): array
    {
        $base = $this->pushResultBase($receipt);

        if ($receipt->status === DbmReceipt::STATUS_SENT) {
            return $base + [
                'status' => 'skipped',
                'message' => 'Sudah terkirim (' . ($receipt->accurate_number ?: $receipt->sequence_no) . ').',
            ];
        }

        // Receipt turunan (titipan customer) baru boleh dikirim setelah
        // receipt induknya terkirim, supaya saldo titipan sudah terbentuk.
        if (! $dryRun && $receipt->parent_receipt_id !== null) {
            $parentStatus = DbmReceipt::whereKey($receipt->parent_receipt_id)->value('status');
            if ($parentStatus !== DbmReceipt::STATUS_SENT) {
                $message = 'Receipt induk belum terkirim — receipt titipan menunggu.';
                $receipt->update(['status' => DbmReceipt::STATUS_READY, 'message' => $message]);

                return $base + ['status' => 'skipped', 'message' => $message];
            }
        }

        // Status reverted tetap boleh dikirim ulang: receipt-nya sudah
        // dihapus dari Accurate, jadi nomor tersebut bebas dipakai lagi.

        $validation = $this->validate($receipt);
        if ($validation['issues'] !== []) {
            $message = implode(' ', $validation['issues']);
            if (! $dryRun) {
                $receipt->update(['status' => DbmReceipt::STATUS_FAILED, 'message' => $message]);
            }

            return $base + ['status' => 'failed', 'message' => $message];
        }

        $existing = $this->findReceipt((string) $receipt->sequence_no);
        $updateId = null;
        $note = null;

        if ($existing !== null) {
            $sameAmount = abs((float) ($existing['chequeAmount'] ?? 0) - (float) $receipt->cheque_amount) < 0.01;
            if ($sameAmount) {
                if (! $dryRun) {
                    $receipt->update([
                        'status' => DbmReceipt::STATUS_SENT,
                        'accurate_id' => $existing['id'] ?? null,
                        'accurate_number' => $existing['number'] ?? $receipt->sequence_no,
                        'sent_at' => now(),
                        'message' => 'Ditemukan sudah ada di Accurate.',
                    ]);
                }

                return $base + [
                    'status' => 'skipped',
                    'message' => 'Nomor sudah ada di Accurate dengan nilai sama.',
                ];
            }

            $existingDate = $this->parseApiDate($existing['transDate'] ?? null);
            $incomingDate = $receipt->payment_date;
            $incomingNewer = $incomingDate !== null
                && ($existingDate === null || $incomingDate->greaterThanOrEqualTo($existingDate));

            if (! $incomingNewer) {
                if (! $dryRun) {
                    $receipt->update([
                        'status' => DbmReceipt::STATUS_SKIPPED,
                        'message' => 'Accurate lebih baru: ' . ($existing['transDate'] ?? '-'),
                    ]);
                }

                return $base + [
                    'status' => 'skipped',
                    'message' => 'Data di Accurate lebih baru (' . ($existing['transDate'] ?? '-') . ') — kiriman dilewati.',
                ];
            }

            if (! $dryRun) {
                // Data terbaru menang: hapus receipt lama lalu buat ulang.
                $deleted = $this->client->delete('sales-receipt', (int) $existing['id']);
                if (! ($deleted['ok'] ?? false)) {
                    $message = 'Gagal menghapus receipt lama: ' . ($deleted['message'] ?? 'unknown');
                    $receipt->update(['status' => DbmReceipt::STATUS_FAILED, 'message' => $message]);

                    return $base + ['status' => 'failed', 'message' => $message];
                }
            }
            $note = 'Data lama di Accurate diganti data terbaru.';
        }

        $payload = $this->payload($receipt, $updateId);

        $lineBranch = $receipt->branch ?? 'JKT';
        $lineDiscAccount = $this->rules->mapDiscountAccount($this->rules->discAccount(), $lineBranch);
        $lineInfo = $receipt->lines->map(function (DbmReceiptLine $line) use ($lineBranch, $lineDiscAccount) {
            $data = $this->linePayloadData($line, $lineDiscAccount, $lineBranch);

            return [
                'invoice' => (string) $line->ar_invoice_id,
                'cash' => (float) $line->payment_amount,
                'xml_discount' => $line->xmlDiscountTotal(),
                'ppn_discount' => (float) $line->ppn_discount,
                'fee' => (float) $line->fee_amount,
                'fee_account' => $line->fee_account,
                'payment_amount' => $data['payment_amount'],
                'rounding_gain' => $data['rounding_gain'],
                'invoice_total' => $line->invoice_total !== null ? (float) $line->invoice_total : null,
            ];
        })->values()->all();

        if ($dryRun) {
            return $base + [
                'status' => 'ready',
                'message' => $note,
                'payload' => $payload,
                'lines' => $lineInfo,
                'overpay' => $this->effectiveOverpayPlan($receipt),
                'warnings' => $validation['warnings'],
            ];
        }

        $response = $this->client->post('/accurate/api/sales-receipt/save.do', $payload);
        usleep(130000); // <= 8 request/detik

        if (! ($response['ok'] ?? false)) {
            $message = $response['message'] ?? 'Gagal menyimpan ke Accurate.';
            $receipt->update([
                'status' => DbmReceipt::STATUS_FAILED,
                'message' => $message,
                'request_json' => json_encode($payload),
                'response_json' => $this->responseLog($response['body'] ?? [], true),
            ]);

            return $base + ['status' => 'failed', 'message' => $message, 'lines' => $lineInfo];
        }

        // save.do hanya mengembalikan pesan, bukan objek ber-ID.
        $saved = is_array($response['body']['d'] ?? null) ? $response['body']['d'] : [];
        $accurateId = $saved['id'] ?? null;
        $accurateNumber = $saved['number'] ?? null;

        if ($accurateId === null) {
            $found = $this->findReceipt((string) $receipt->sequence_no);
            $accurateId = $found['id'] ?? null;
            $accurateNumber = $found['number'] ?? null;
        }

        // Selisih lebih bayar (cheque > uang masuk) direklasifikasi lewat jurnal.
        // Untuk receipt yang dipecah, tujuan kreditnya akun clearing (Kas & Bank)
        // supaya sales-receipt turunan bisa memakai akun yang sama.
        $overpay = $this->effectiveOverpayPlan($receipt);
        $journal = null;
        if ($overpay !== null) {
            $journal = $this->hasAnyChildren($receipt)
                ? $this->createSplitOverpayJournal($receipt, $overpay)
                : $this->createOverpayJournal($receipt);
            if (! ($journal['ok'] ?? false)) {
                $note = trim((string) $note . ' Jurnal selisih gagal: ' . ($journal['message'] ?? 'unknown'));
            }
        }

        $roundingJournal = $this->createRoundingGainJournal($receipt);
        if (! ($roundingJournal['ok'] ?? false)) {
            $note = trim((string) $note . ' Jurnal pembulatan gagal: ' . ($roundingJournal['message'] ?? 'unknown'));
        }

        $receipt->update([
            'status' => DbmReceipt::STATUS_SENT,
            'accurate_id' => $accurateId,
            'accurate_number' => $accurateNumber ?: $receipt->sequence_no,
            'sent_at' => now(),
            'request_json' => json_encode($payload),
            'response_json' => $this->responseLog($response['body'] ?? []),
            'message' => $note,
        ]);

        return $base + [
            'status' => 'sent',
            'message' => $note,
            'accurate_id' => $accurateId,
            'accurate_number' => $accurateNumber ?: $receipt->sequence_no,
            'lines' => $lineInfo,
            'overpay' => $overpay,
            'journal' => $journal,
            'rounding_journal' => $roundingJournal,
            'warnings' => $validation['warnings'],
        ];
    }

    /**
     * Ambil tanggal transaksi + total/DPP/PPN invoice dari Accurate Online
     * untuk baris yang belum lengkap. Tidak mengubah ensureInvoiceData() agar
     * alur lama tetap stabil.
     */
    private function syncInvoiceMeta(DbmReceipt $receipt): void
    {
        $receipt->loadMissing('lines');

        $lines = $receipt->lines
            ->filter(fn (DbmReceiptLine $line) => $line->invoice_date === null || $line->invoice_total === null)
            ->values();

        if ($lines->isEmpty()) {
            return;
        }

        $numbers = $lines
            ->pluck('ar_invoice_id')
            ->map(fn ($no) => (string) $no)
            ->filter(fn ($no) => $no !== '')
            ->unique()
            ->values()
            ->all();

        $rows = [];

        if ($numbers !== [] && $this->client->configured()) {
            $requests = array_map(fn ($no) => [
                'path' => '/accurate/api/sales-invoice/list.do',
                'query' => [
                    'filter.number.op' => 'EQUAL',
                    'filter.number.val' => $no,
                    'sp.pageSize' => 2,
                    'fields' => 'id,number,transDate,totalAmount,dppAmount,tax1Amount,statusName',
                ],
            ], $numbers);

            $retry = [];
            foreach ($this->client->getMany($requests, 4) as $i => $res) {
                $no = (string) ($numbers[$i] ?? '');
                $row = ($res['ok'] ?? false) ? ($res['body']['d'][0] ?? null) : null;
                if (is_array($row)) {
                    $rows[$no] = $row;
                } else {
                    $retry[] = $no;
                }
            }

            foreach ($retry as $no) {
                usleep(220000);
                $res = $this->client->get('/accurate/api/sales-invoice/list.do', [
                    'filter.number.op' => 'EQUAL',
                    'filter.number.val' => $no,
                    'sp.pageSize' => 2,
                    'fields' => 'id,number,transDate,totalAmount,dppAmount,tax1Amount,statusName',
                ]);
                $row = ($res['ok'] ?? false) ? ($res['body']['d'][0] ?? null) : null;
                if (is_array($row)) {
                    $rows[$no] = $row;
                }
            }
        }

        foreach ($lines as $line) {
            $no = (string) $line->ar_invoice_id;
            $row = $rows[$no] ?? null;

            if (! is_array($row)) {
                continue;
            }

            $updates = [];

            if (array_key_exists('totalAmount', $row)) {
                $updates['invoice_total'] = (float) $row['totalAmount'];
            }
            if (array_key_exists('dppAmount', $row)) {
                $updates['invoice_dpp'] = (float) $row['dppAmount'];
            }
            if (array_key_exists('tax1Amount', $row)) {
                $updates['invoice_ppn'] = (float) $row['tax1Amount'];
            }

            $invoiceDate = $this->parseApiDate($row['transDate'] ?? null);
            if ($invoiceDate !== null) {
                $updates['invoice_date'] = $invoiceDate->toDateString();
            }

            if ($updates !== []) {
                $line->forceFill($updates)->save();
            }
        }
    }

    /**
     * Fallback tanggal invoice dari data lokal bila Accurate tidak memberi tanggal.
     */
    private function fillInvoiceDatesFromLocal(DbmReceipt $receipt): void
    {
        $receipt->loadMissing('lines');

        $missing = $receipt->lines
            ->filter(fn (DbmReceiptLine $line) => $line->invoice_date === null)
            ->pluck('ar_invoice_id')
            ->map(fn ($no) => (string) $no)
            ->filter(fn ($no) => $no !== '')
            ->unique()
            ->values()
            ->all();

        if ($missing === []) {
            return;
        }

        $localDates = [];
        $details = DB::table('detail_sales')
            ->whereIn('doc_number', $missing)
            ->whereNotNull('transaction_date')
            ->orderByRaw("CASE WHEN source_type = 'external' THEN 0 ELSE 1 END")
            ->get(['doc_number', 'transaction_date']);

        foreach ($details as $detail) {
            $no = (string) $detail->doc_number;
            if (! isset($localDates[$no])) {
                try {
                    $localDates[$no] = Carbon::parse((string) $detail->transaction_date)->toDateString();
                } catch (\Throwable) {
                    // abaikan baris dengan tanggal lokal yang tidak valid
                }
            }
        }

        foreach ($receipt->lines as $line) {
            $no = (string) $line->ar_invoice_id;
            if ($line->invoice_date === null && isset($localDates[$no])) {
                $line->forceFill(['invoice_date' => $localDates[$no]])->save();
            }
        }
    }

    /**
     * Pisahkan baris invoice yang tanggalnya setelah tanggal pembayaran ke
     * receipt turunan bertanggal invoice, dibayar lewat akun titipan customer.
     *
     * @return array<int,DbmReceipt>
     */
    private function splitDeferredInvoices(DbmReceipt $receipt): array
    {
        $receipt->loadMissing('lines');
        $paymentDate = $receipt->payment_date !== null
            ? Carbon::parse($receipt->payment_date)->startOfDay()
            : null;

        if ($paymentDate === null) {
            return [];
        }

        $deferred = $receipt->lines->filter(function (DbmReceiptLine $line) use ($paymentDate) {
            if ($line->invoice_date === null) {
                return false;
            }

            return Carbon::parse($line->invoice_date)->startOfDay()->greaterThan($paymentDate);
        });

        if ($deferred->isEmpty()) {
            return [];
        }

        $children = [];
        $groups = $deferred->groupBy(
            fn (DbmReceiptLine $line) => Carbon::parse($line->invoice_date)->toDateString()
        );

        foreach ($groups as $dateStr => $groupLines) {
            $sequence = $this->nextSplitSequence((string) $receipt->sequence_no);
            $cheque = round((float) $groupLines->sum(fn (DbmReceiptLine $line) => (float) $line->payment_amount), 2);

            $child = DbmReceipt::create([
                'upload_id' => $receipt->upload_id,
                'parent_receipt_id' => $receipt->id,
                'sequence_no' => $sequence,
                'transaction_id' => $receipt->transaction_id,
                'branch' => $receipt->branch,
                'payment_date' => $dateStr,
                'bank_account' => $this->rules->clearingAccount(),
                'cheque_no' => null,
                'cheque_date' => $dateStr,
                'cheque_amount' => $cheque,
                'bill_to_id' => $receipt->bill_to_id,
                'bill_to_id_ext' => $receipt->bill_to_id_ext,
                'is_ppn' => $receipt->is_ppn,
                'description' => 'Pelunasan dari titipan customer (clearing) - ' . $receipt->sequence_no,
                'status' => DbmReceipt::STATUS_READY,
            ]);

            foreach ($groupLines as $line) {
                $line->forceFill([
                    'receipt_id' => $child->id,
                    'ppn_discount' => 0,
                    'fee_amount' => 0,
                    'fee_account' => null,
                ])->save();
            }

            $children[] = $child->fresh('lines');
        }

        $receipt->load('lines');

        return $children;
    }

    /**
     * Nomor receipt turunan unik: BASE-A, BASE-B, ...
     */
    private function nextSplitSequence(string $base): string
    {
        for ($i = 0; $i < 26; $i++) {
            $candidate = $base . '-' . chr(65 + $i);
            if (! DbmReceipt::where('sequence_no', $candidate)->exists()) {
                return $candidate;
            }
        }

        for ($i = 1; $i <= 99; $i++) {
            $candidate = $base . '-A' . $i;
            if (! DbmReceipt::where('sequence_no', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $base . '-' . uniqid();
    }

    /**
     * Respons mentah Accurate hanya disimpan bila ACCURATE_STORE_RAW_RESPONSE
     * aktif. Default null: kolom accurate_id/number/status sudah cukup, dan
     * respons utuh (objek dokumen + seluruh invoice) bisa puluhan KB per
     * receipt sehingga tabel cepat membengkak.
     */
    private function responseLog(mixed $body, bool $force = false): ?string
    {
        if (! is_array($body) || $body === []) {
            return null;
        }

        if (! $force && ! config('services.accurate.store_raw_response', false)) {
            return null;
        }

        $json = json_encode($body);
        if ($json === false) {
            return null;
        }

        $max = (int) config('services.accurate.max_raw_bytes', 16384);

        return $max > 0 && strlen($json) > $max ? substr($json, 0, $max) : $json;
    }

    /**
     * Simulasi (tanpa mengirim) untuk receipt apa pun, termasuk yang sudah
     * terkirim. Dipakai untuk membandingkan algoritma lama vs baru sebelum
     * receipt lama dihapus.
     *
     * @param  array<int,int>  $ids
     * @return array<int,array<string,mixed>>
     */
    public function simulate(array $ids): array
    {
        $receipts = DbmReceipt::with('lines')->whereIn('id', $ids)->orderBy('id')->get();
        $results = [];

        foreach ($receipts as $receipt) {
            $base = [
                'id' => $receipt->id,
                'sequence_no' => $receipt->sequence_no,
                'customer_no' => $receipt->bill_to_id_ext,
                'amount' => (float) $receipt->cheque_amount,
                'payment_date' => $this->apiDate($receipt->payment_date),
            ];

            $sync = ['missing' => [], 'lunas' => []];
            if ($this->client->configured()) {
                $sync = $this->ensureInvoiceData($receipt);
            }

            if ($sync['missing'] !== []) {
                $results[] = $base + [
                    'status' => 'failed',
                    'message' => 'Invoice belum ada / gagal dibaca: ' . implode(', ', $sync['missing']),
                    'overpay' => $this->effectiveOverpayPlan($receipt),
                ];
                continue;
            }

            $payload = $this->payload($receipt);

            $lineBranch = $receipt->branch ?? 'JKT';
            $lineDiscAccount = $this->rules->mapDiscountAccount($this->rules->discAccount(), $lineBranch);
            $lines = $receipt->lines->map(function (DbmReceiptLine $line) use ($lineBranch, $lineDiscAccount) {
                $data = $this->linePayloadData($line, $lineDiscAccount, $lineBranch);

                return [
                    'invoice' => (string) $line->ar_invoice_id,
                    'cash' => (float) $line->payment_amount,
                    'xml_discount' => $line->xmlDiscountTotal(),
                    'ppn_discount' => (float) $line->ppn_discount,
                    'fee' => (float) $line->fee_amount,
                    'fee_account' => $line->fee_account,
                    'payment_amount' => $data['payment_amount'],
                    'rounding_gain' => $data['rounding_gain'],
                    'invoice_total' => $line->invoice_total !== null ? (float) $line->invoice_total : null,
                ];
            })->values()->all();

            $newDiscount = 0.0;
            foreach ($lines as $line) {
                $newDiscount += $line['xml_discount'] + $line['ppn_discount'] + $line['fee'];
            }

            $results[] = $base + [
                'status' => 'ready',
                'message' => 'Simulasi — tidak ada data dikirim.',
                'payload' => $payload,
                'lines' => $lines,
                'new_discount' => round($newDiscount, 2),
                'overpay' => $this->effectiveOverpayPlan($receipt),
                'warnings' => $sync['lunas'] !== []
                    ? ['Invoice sudah Lunas: ' . implode(', ', $sync['lunas'])]
                    : [],
            ];
        }

        return $results;
    }

    /**
     * Hapus receipt di Accurate lalu tandai reverted (data lokal dipertahankan).
     *
     * @param  array<int,int>  $ids
     * @return array<int,array<string,mixed>>
     */
    public function revert(array $ids, ?int $userId = null): array
    {
        $receipts = DbmReceipt::whereIn('id', $ids)->orderBy('id')->get();
        $results = [];

        foreach ($receipts as $receipt) {
            $base = ['id' => $receipt->id, 'sequence_no' => $receipt->sequence_no];

            if ($receipt->status !== DbmReceipt::STATUS_SENT) {
                $results[] = $base + ['status' => 'skipped', 'message' => 'Bukan receipt yang terkirim.'];
                continue;
            }

            // Baris yang dikirim sebagai jurnal umum dihapus dari journal-voucher,
            // bukan dari sales-receipt.
            if ($receipt->created_via === DbmReceipt::CREATED_VIA_JOURNAL) {
                $lookup = $this->client->lookupByNumber('journal-voucher', (string) $receipt->sequence_no);
                if (! $lookup['ok']) {
                    $results[] = $base + [
                        'status' => 'failed',
                        'message' => $lookup['message'] ?: 'Gagal memeriksa jurnal di Accurate.',
                    ];
                    continue;
                }

                $journalId = $lookup['row']['id'] ?? $receipt->accurate_id;
                if ($journalId === null) {
                    $results[] = $base + ['status' => 'skipped', 'message' => 'Jurnal umum tidak ditemukan di Accurate.'];
                    continue;
                }

                $res = $this->client->delete('journal-voucher', (int) $journalId);
                usleep(130000);
                if (! ($res['ok'] ?? false)) {
                    $results[] = $base + ['status' => 'failed', 'message' => $res['message'] ?? 'Gagal menghapus jurnal di Accurate.'];
                    continue;
                }

                $receipt->update([
                    'status' => DbmReceipt::STATUS_REVERTED,
                    'accurate_id' => (int) $journalId,
                    'reverted_at' => now(),
                    'reverted_by' => $userId,
                    'message' => 'Direvert: jurnal umum dihapus dari Accurate.',
                ]);
                $results[] = $base + ['status' => 'reverted', 'message' => 'Berhasil direvert (jurnal umum).'];
                continue;
            }

            // accurate_id lama bisa kosong (save.do hanya mengembalikan pesan),
            // jadi cari ulang lewat nomor receipt.
            $accurateId = $receipt->accurate_id;
            if ($accurateId === null) {
                $found = $this->findReceipt((string) $receipt->sequence_no);
                $accurateId = $found['id'] ?? null;
            }

            if ($accurateId === null) {
                $results[] = $base + ['status' => 'skipped', 'message' => 'Receipt tidak ditemukan di Accurate.'];
                continue;
            }

            $this->deleteOverpayJournal($receipt);
            $this->deleteRoundingGainJournal($receipt);

            $res = $this->client->delete('sales-receipt', (int) $accurateId);
            usleep(130000);

            if (! ($res['ok'] ?? false)) {
                $results[] = $base + ['status' => 'failed', 'message' => $res['message'] ?? 'Gagal menghapus di Accurate.'];
                continue;
            }

            $receipt->update([
                'status' => DbmReceipt::STATUS_REVERTED,
                'accurate_id' => (int) $accurateId,
                'reverted_at' => now(),
                'reverted_by' => $userId,
                'message' => 'Direvert: receipt dihapus dari Accurate.',
            ]);
            $results[] = $base + ['status' => 'reverted', 'message' => 'Berhasil direvert.'];
        }

        return $results;
    }

    /**
     * Hapus receipt dalam rentang tanggal: hapus di Accurate (hanya yang
     * berstatus sent) lalu hapus data lokalnya, supaya XML bisa diimpor ulang.
     *
     * Diproses per chunk agar UI bisa menampilkan progress.
     *
     * @return array{results:array<int,array<string,mixed>>, next_after:int, done:bool, deleted:int, failed:int}
     */
    public function deleteRangeChunk(Carbon $from, Carbon $to, int $afterId = 0, int $limit = 5, ?int $userId = null, ?int $uploadId = null, ?string $branch = null): array
    {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $baseQuery = fn () => DbmReceipt::query()
            ->whereBetween('payment_date', [$fromDate, $toDate])
            ->when($uploadId !== null, fn ($q) => $q->where('upload_id', $uploadId))
            ->when($uploadId === null && $branch !== null, fn ($q) => $q->where('branch', $branch));

        $receipts = $baseQuery()
            ->with('lines')
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(max(1, min(10, $limit)))
            ->get();

        $results = [];
        $deleted = 0;
        $failed = 0;

        foreach ($receipts as $receipt) {
            $base = ['id' => $receipt->id, 'sequence_no' => $receipt->sequence_no];

            if ($receipt->status === DbmReceipt::STATUS_SENT) {
                if ($receipt->created_via === DbmReceipt::CREATED_VIA_JOURNAL) {
                    $lookup = $this->client->lookupByNumber('journal-voucher', (string) $receipt->sequence_no);
                    if (! $lookup['ok']) {
                        $failed++;
                        $results[] = $base + [
                            'status' => 'failed',
                            'message' => $lookup['message'] ?: 'Gagal memeriksa jurnal di Accurate.',
                        ];
                        continue;
                    }

                    $journalId = $lookup['row']['id'] ?? $receipt->accurate_id;
                    if ($journalId !== null) {
                        $res = $this->client->delete('journal-voucher', (int) $journalId);
                        usleep(130000);
                        if (! ($res['ok'] ?? false)) {
                            $failed++;
                            $results[] = $base + [
                                'status' => 'failed',
                                'message' => $res['message'] ?? 'Gagal menghapus jurnal di Accurate.',
                            ];
                            continue;
                        }
                        $results[] = $base + ['status' => 'deleted', 'message' => 'Jurnal umum dihapus dari Accurate.'];
                    } else {
                        $results[] = $base + ['status' => 'deleted', 'message' => 'Tidak ada di Accurate — data lokal dihapus.'];
                    }
                } else {
                    // Jurnal selisih harus dihapus lebih dulu supaya saldo overpay kembali.
                    $this->deleteOverpayJournal($receipt);
            $this->deleteRoundingGainJournal($receipt);

                    $accurateId = $receipt->accurate_id;
                    if ($accurateId === null) {
                        $found = $this->findReceipt((string) $receipt->sequence_no);
                        $accurateId = $found['id'] ?? null;
                    }

                    if ($accurateId !== null) {
                        $res = $this->client->delete('sales-receipt', (int) $accurateId);
                        usleep(130000);
                        if (! ($res['ok'] ?? false)) {
                            $failed++;
                            $results[] = $base + [
                                'status' => 'failed',
                                'message' => $res['message'] ?? 'Gagal menghapus di Accurate.',
                            ];

                            // Jangan hapus data lokal kalau receipt masih ada di Accurate.
                            continue;
                        }
                        $results[] = $base + ['status' => 'deleted', 'message' => 'Receipt dihapus dari Accurate.'];
                    } else {
                        $results[] = $base + ['status' => 'deleted', 'message' => 'Tidak ada di Accurate — data lokal dihapus.'];
                    }
                }
            } else {
                $results[] = $base + ['status' => 'deleted', 'message' => 'Belum terkirim — data lokal dihapus.'];
            }

            $receipt->lines()->delete();
            $receipt->delete();
            $deleted++;
        }

        $last = $receipts->last();
        $nextAfter = $last !== null ? (int) $last->id : $afterId;
        $done = ! $baseQuery()
            ->where('id', '>', $nextAfter)
            ->exists();

        if ($done) {
            DbmUpload::whereDoesntHave('receipts')->delete();

            // Status invoice di halaman Detail Sales ikut berubah setelah receipt dihapus.
            $cursor = $from->copy()->startOfMonth();
            while ($cursor->lessThanOrEqualTo($to)) {
                $this->forgetExternalStatuses((int) $cursor->month, (int) $cursor->year);
                $cursor->addMonthNoOverflow();
            }
        }

        return [
            'results' => $results,
            'next_after' => $nextAfter,
            'done' => $done,
            'deleted' => $deleted,
            'failed' => $failed,
        ];
    }

    /**
     * Status pelunasan invoice di Accurate Online (untuk mark tab external).
     *
     * @return array<string,string> nomor invoice => statusName
     */
    public function externalStatuses(int $bulan, int $tahun): array
    {
        $key = 'pelunasan_ext_status_' . $tahun . '_' . $bulan;

        return Cache::remember($key, now()->addMinutes(30), function () use ($bulan, $tahun) {
            $from = Carbon::create($tahun, $bulan, 1)->startOfMonth();
            $to = $from->copy()->endOfMonth();
            $baseQuery = [
                'filter.transDate.op' => 'BETWEEN',
                'filter.transDate.val[0]' => $from->format('d/m/Y'),
                'filter.transDate.val[1]' => $to->format('d/m/Y'),
                'sp.pageSize' => 100,
                'fields' => 'id,number,statusName',
            ];

            $first = $this->client->get('/accurate/api/sales-invoice/list.do', $baseQuery + ['sp.page' => 1]);
            if (! ($first['ok'] ?? false)) {
                Log::warning('Pelunasan: gagal ambil status invoice Accurate — ' . ($first['message'] ?? 'unknown'));

                return [];
            }

            $out = [];
            $collect = function (array $rows) use (&$out) {
                foreach ($rows as $row) {
                    $no = (string) ($row['number'] ?? '');
                    if ($no !== '') {
                        $out[$no] = (string) ($row['statusName'] ?? '');
                    }
                }
            };

            $firstRows = $first['body']['d'] ?? [];
            $pageCount = (int) ($first['body']['sp']['pageCount'] ?? 1);
            $collect(is_array($firstRows) ? $firstRows : []);

            // Sisa halaman diambil paralel (maks 8 request sekaligus, sesuai batas API).
            $pages = range(2, max(2, min($pageCount, 60)));
            foreach (array_chunk($pages, 6) as $chunk) {
                $requests = array_map(fn ($page) => [
                    'path' => '/accurate/api/sales-invoice/list.do',
                    'query' => $baseQuery + ['sp.page' => $page],
                ], $chunk);

                foreach ($this->client->getMany($requests, 6) as $res) {
                    if (! ($res['ok'] ?? false)) {
                        continue;
                    }
                    $rows = $res['body']['d'] ?? [];
                    $collect(is_array($rows) ? $rows : []);
                }
            }

            return $out;
        });
    }

    public function forgetExternalStatuses(int $bulan, int $tahun): void
    {
        Cache::forget('pelunasan_ext_status_' . $tahun . '_' . $bulan);
    }

    /** @return array<string,mixed>|null baris receipt Accurate (dengan field pembanding) */
    private function findReceipt(string $number): ?array
    {
        $res = $this->client->get('/accurate/api/sales-receipt/list.do', [
            'filter.number.op' => 'EQUAL',
            'filter.number.val' => $number,
            'sp.pageSize' => 5,
            'fields' => 'id,number,chequeAmount,transDate,customerNo,createDate',
        ]);

        if (! ($res['ok'] ?? false)) {
            return null;
        }

        $row = $res['body']['d'][0] ?? null;

        return is_array($row) ? $row : null;
    }

    private function apiDate(?Carbon $date): ?string
    {
        return $date?->format('d/m/Y');
    }

    /**
     * Tanggal yang jelas salah ketik (mis. tahun 4026) harus ditahan sebelum
     * dikirim ke Accurate, karena Accurate menerima tahun tersebut apa adanya.
     */
    private function dateProblem(?string $date): ?string
    {
        $date = trim((string) $date);
        if ($date === '') {
            return null; // ditangani terpisah sebagai "tanggal kosong"
        }

        $year = (int) substr($date, 0, 4);
        $maxYear = (int) now()->format('Y') + 1;

        if ($year < 2000 || $year > $maxYear) {
            return 'Tanggal pembayaran tidak wajar (' . $date . '). Periksa XML.';
        }

        return null;
    }

    private function parseApiDate(?string $value): ?Carbon
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $format) {
            $d = \DateTime::createFromFormat($format, $value);
            if ($d !== false) {
                return Carbon::instance($d);
            }
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
