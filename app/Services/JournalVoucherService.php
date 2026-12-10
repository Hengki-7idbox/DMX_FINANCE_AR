<?php

namespace App\Services;

use App\Models\InternalPayment;
use App\Models\InternalPaymentExternal;
use App\Models\InternalPaymentExternalLog;
use App\Models\MappingJournalAccount;
use Illuminate\Support\Collection;
use RuntimeException;
use Throwable;

/**
 * Membuat, memeriksa, membandingkan, dan me-revert Jurnal Voucher
 * Accurate Online dari data Payment Internal.
 *
 * Aturan debit/credit mengikuti Accurate Desktop:
 *   - baris positif  -> DEBIT
 *   - baris negatif  -> CREDIT (nilai absolut)
 *   - kas/bank       -> kebalikan total (positif = CREDIT, negatif = DEBIT)
 * sehingga total debit = total credit.
 */
class JournalVoucherService
{
    public function __construct(private AccurateApiClient $client)
    {
    }

    public function ensureRecord(InternalPayment $payment): InternalPaymentExternal
    {
        $record = InternalPaymentExternal::firstOrNew([
            'internal_payment_id' => $payment->id,
        ]);

        if ($record->exists && $record->jv_number !== $payment->jv_number) {
            // Nomor JV berubah setelah re-import: status lama tidak berlaku.
            $record->jv_number = $payment->jv_number;
            $record->accurate_id = null;
            $record->status = InternalPaymentExternal::STATUS_NOT_CREATED;
            $record->source = InternalPaymentExternal::SOURCE_NONE;
            $record->match_status = InternalPaymentExternal::MATCH_UNKNOWN;
            $record->compare_note = 'Nomor JV berubah setelah re-import.';
            $record->last_error = null;
            $record->save();

            return $record;
        }

        if (! $record->exists) {
            $record->jv_number = $payment->jv_number;
            $record->status = InternalPaymentExternal::STATUS_NOT_CREATED;
            $record->source = InternalPaymentExternal::SOURCE_NONE;
            $record->match_status = InternalPaymentExternal::MATCH_UNKNOWN;
            $record->save();
        } elseif ($record->jv_number !== $payment->jv_number) {
            $record->jv_number = $payment->jv_number;
            $record->save();
        }

        return $record;
    }

    /**
     * @return array{0:array<string,MappingJournalAccount>,1:array<int,string>}
     */
    private function mappedAccounts(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            fn ($code) => trim((string) $code),
            $codes
        ))));

        $rows = MappingJournalAccount::query()
            ->active()
            ->whereIn('kode_internal', $codes)
            ->get()
            ->keyBy('kode_internal');

        $missing = [];
        foreach ($codes as $code) {
            $row = $rows->get($code);
            if (! $row || ! $row->kode_external) {
                $missing[] = $code;
            }
        }

        return [$rows, $missing];
    }

    /**
     * Susun payload journal-voucher/save.do dari satu payment.
     *
     * @return array{transDate:string,number:string,description:string,detailJournalVoucher:array<int,array<string,mixed>>}
     */
    public function buildPayload(InternalPayment $payment): array
    {
        $payment->loadMissing('lines');

        $codes = $payment->lines
            ->pluck('gl_account')
            ->push($payment->cash_bank_account)
            ->all();

        [$mapping, $missing] = $this->mappedAccounts($codes);

        if ($missing !== []) {
            throw new RuntimeException(
                'Akun internal belum dimapping ke Accurate Online: ' . implode(', ', $missing)
                . '. Lengkapi di menu Mapping Jurnal Voucher.'
            );
        }

        $entries = [];
        $debit = 0.0;
        $credit = 0.0;

        foreach ($payment->lines as $line) {
            $amount = round((float) $line->amount, 2);
            if (abs($amount) < 0.005) {
                continue;
            }

            $account = $mapping->get((string) $line->gl_account)?->kode_external;
            if (! $account) {
                throw new RuntimeException('Akun internal ' . $line->gl_account . ' belum dimapping.');
            }

            $type = $amount > 0 ? 'DEBIT' : 'CREDIT';
            $value = abs($amount);

            $entries[] = [
                'accountNo' => (string) $account,
                'amount' => $value,
                'amountType' => $type,
                'memo' => $this->memo($line->description, $payment->description),
            ];

            if ($type === 'DEBIT') {
                $debit += $value;
            } else {
                $credit += $value;
            }
        }

        $bankAmount = round((float) $payment->amount, 2);
        if (abs($bankAmount) >= 0.005) {
            $bankAccount = $payment->cash_bank_account
                ? $mapping->get((string) $payment->cash_bank_account)?->kode_external
                : null;

            if (! $bankAccount) {
                throw new RuntimeException(
                    'Akun kas/bank ' . ($payment->cash_bank_account ?: '-') . ' belum dimapping.'
                );
            }

            $type = $bankAmount > 0 ? 'CREDIT' : 'DEBIT';
            $value = abs($bankAmount);

            $entries[] = [
                'accountNo' => (string) $bankAccount,
                'amount' => $value,
                'amountType' => $type,
                'memo' => $this->memo(null, $payment->description),
            ];

            if ($type === 'DEBIT') {
                $debit += $value;
            } else {
                $credit += $value;
            }
        }

        if ($entries === []) {
            throw new RuntimeException('Tidak ada baris jurnal yang bisa dibuat.');
        }

        if (abs($debit - $credit) > 0.01) {
            throw new RuntimeException(
                'Jurnal tidak balance: debit ' . number_format($debit, 2, ',', '.')
                . ' vs credit ' . number_format($credit, 2, ',', '.') . '.'
            );
        }

        return [
            'transDate' => $payment->trans_date?->format('d/m/Y'),
            'number' => (string) $payment->jv_number,
            'description' => (string) ($payment->description ?: ('Payment ' . $payment->jv_number)),
            'detailJournalVoucher' => $entries,
        ];
    }

    private function memo(?string $lineDescription, ?string $paymentDescription): string
    {
        $memo = trim((string) ($lineDescription ?: $paymentDescription));

        return mb_substr($memo, 0, 500);
    }

    /**
     * Buat JV untuk satu payment. Idempotent: nomor yang sudah ada akan dilewati.
     *
     * @return array{ok:bool,skipped?:bool,status?:string,message:string,payment_id:int,jv_number:string}
     */
    public function create(InternalPayment $payment, ?int $userId = null): array
    {
        $record = $this->ensureRecord($payment);

        try {
            $payload = $this->buildPayload($payment);
        } catch (Throwable $e) {
            $record->update([
                'status' => InternalPaymentExternal::STATUS_FAILED,
                'last_error' => $e->getMessage(),
                'synced_at' => now(),
            ]);
            $this->log($payment, 'create', false, $e->getMessage(), $userId);

            return $this->result(false, $payment, $e->getMessage());
        }

        // Jaga laju request: lookup + save berdekatan, batas Accurate 8/detik.
        usleep(150000);

        // Selalu cek nomor ke Accurate. Status lokal bisa basi bila JV
        // dihapus manual di Accurate Online.
        $lookup = $this->client->lookupByNumber('journal-voucher', (string) $payment->jv_number);
        if (! ($lookup['ok'] ?? false)) {
            $message = $lookup['message'] ?? 'Gagal memeriksa nomor JV ke Accurate.';
            $record->update([
                'status' => InternalPaymentExternal::STATUS_FAILED,
                'last_error' => $message,
                'synced_at' => now(),
            ]);
            $this->log($payment, 'create', false, $message, $userId);

            return $this->result(false, $payment, $message);
        }

        if (is_array($lookup['row'] ?? null)) {
            $row = $lookup['row'];
            $isApp = $record->source === InternalPaymentExternal::SOURCE_APP && $record->pushed_at !== null;
            $keepMismatch = $record->status === InternalPaymentExternal::STATUS_MISMATCH;

            $record->update([
                'accurate_id' => $row['id'] ?? $record->accurate_id,
                'status' => $keepMismatch
                    ? InternalPaymentExternal::STATUS_MISMATCH
                    : ($isApp
                        ? InternalPaymentExternal::STATUS_CREATED
                        : InternalPaymentExternal::STATUS_EXISTS),
                'source' => $isApp
                    ? InternalPaymentExternal::SOURCE_APP
                    : InternalPaymentExternal::SOURCE_EXISTING,
                'synced_at' => now(),
                'last_error' => null,
            ]);

            $message = 'JV ' . $payment->jv_number . ' sudah ada di Accurate Online; tidak dibuat ulang.';
            $this->log($payment, 'create', true, $message, $userId);

            return $this->result(true, $payment, $message, [
                'skipped' => true,
                'status' => $record->status,
            ]);
        }

        $lineCount = count($payload['detailJournalVoucher']);
        $total = round(array_sum(array_map(
            fn ($entry) => $entry['amountType'] === 'DEBIT' ? $entry['amount'] : 0,
            $payload['detailJournalVoucher']
        )), 2);

        // Tandai sebagai milik aplikasi SEBELUM request, supaya bila request
        // timeout tetapi JV sudah tercipta, retry/refresh tetap mengenali sebagai milik aplikasi.
        $record->update([
            'status' => InternalPaymentExternal::STATUS_CREATED,
            'source' => InternalPaymentExternal::SOURCE_APP,
            'match_status' => InternalPaymentExternal::MATCH_SAME,
            'accurate_id' => null,
            'accurate_line_count' => $lineCount,
            'accurate_total' => $total,
            'pushed_at' => now(),
            'pushed_by' => $userId,
            'synced_at' => now(),
            'last_error' => null,
            'compare_note' => null,
        ]);

        $response = $this->client->post('/accurate/api/journal-voucher/save.do', $payload);
        usleep(130000);

        if (! ($response['ok'] ?? false)) {
            $message = $response['message'] ?? 'Accurate menolak pembuatan JV.';
            $record->update([
                'status' => InternalPaymentExternal::STATUS_FAILED,
                'last_error' => $message,
                'synced_at' => now(),
            ]);
            $this->log($payment, 'create', false, $message, $userId, ['payload' => $payload]);

            return $this->result(false, $payment, $message);
        }

        $saved = $response['body']['r'] ?? $response['body']['d'] ?? [];
        $accurateId = is_array($saved) ? ($saved['id'] ?? null) : null;

        if ($accurateId === null) {
            $again = $this->client->lookupByNumber('journal-voucher', (string) $payment->jv_number);
            if (($again['ok'] ?? false) && is_array($again['row'] ?? null)) {
                $accurateId = $again['row']['id'] ?? null;
            }
        }

        $record->update([
            'status' => InternalPaymentExternal::STATUS_CREATED,
            'source' => InternalPaymentExternal::SOURCE_APP,
            'match_status' => InternalPaymentExternal::MATCH_SAME,
            'accurate_id' => $accurateId,
            'accurate_line_count' => $lineCount,
            'accurate_total' => $total,
            'pushed_at' => now(),
            'pushed_by' => $userId,
            'synced_at' => now(),
            'last_error' => null,
            'compare_note' => null,
        ]);

        $message = 'JV ' . $payment->jv_number . ' berhasil dibuat di Accurate Online.';
        $this->log($payment, 'create', true, $message, $userId, [
            'accurate_id' => $accurateId,
            'line_count' => $lineCount,
            'total' => $total,
        ]);

        return $this->result(true, $payment, $message, [
            'status' => InternalPaymentExternal::STATUS_CREATED,
        ]);
    }

    /**
     * Refresh status untuk sekumpulan payment (maks. 50 nomor per panggilan).
     *
     * @param  Collection<int,InternalPayment>|array<int,InternalPayment>  $payments
     * @return array{checked:int,found:int,not_found:int,same:int,different:int,errors:int,message:?string}
     */
    public function refreshMany(Collection|array $payments, ?int $userId = null): array
    {
        $payments = collect($payments)->filter(fn ($p) => $p instanceof InternalPayment)->values();
        if ($payments->isEmpty()) {
            return ['checked' => 0, 'found' => 0, 'not_found' => 0, 'same' => 0, 'different' => 0, 'errors' => 0, 'message' => null];
        }

        $numbers = $payments->pluck('jv_number')->filter()->unique()->values()->all();
        $query = [
            'sp.pageSize' => 100,
            'sp.page' => 1,
            'fields' => 'id,number,transDate,description',
            'filter.number.op' => 'EQUAL',
        ];
        foreach ($numbers as $index => $number) {
            $query['filter.number.val[' . $index . ']'] = $number;
        }

        $lookup = $this->client->get('/accurate/api/journal-voucher/list.do', $query);
        if (! ($lookup['ok'] ?? false)) {
            $message = $lookup['message'] ?? 'Gagal menghubungi Accurate Online.';
            foreach ($payments as $payment) {
                $record = $this->ensureRecord($payment);
                $record->update(['last_error' => $message, 'synced_at' => now()]);
            }

            return [
                'checked' => $payments->count(),
                'found' => 0,
                'not_found' => 0,
                'same' => 0,
                'different' => 0,
                'errors' => $payments->count(),
                'message' => $message,
            ];
        }

        $foundRows = [];
        foreach (($lookup['body']['d'] ?? []) as $row) {
            $foundRows[(string) ($row['number'] ?? '')] = $row;
        }

        $results = [
            'checked' => $payments->count(),
            'found' => 0,
            'not_found' => 0,
            'same' => 0,
            'different' => 0,
            'errors' => 0,
            'message' => null,
        ];

        $detailRequests = [];
        $detailPayments = [];

        foreach ($payments as $payment) {
            $record = $this->ensureRecord($payment);
            $row = $foundRows[(string) $payment->jv_number] ?? null;

            if (! is_array($row)) {
                $results['not_found']++;
                $record->update([
                    'status' => InternalPaymentExternal::STATUS_NOT_CREATED,
                    'source' => InternalPaymentExternal::SOURCE_NONE,
                    'accurate_id' => null,
                    'match_status' => InternalPaymentExternal::MATCH_UNKNOWN,
                    'compare_note' => 'Tidak ditemukan di Accurate Online.',
                    'last_error' => null,
                    'synced_at' => now(),
                ]);
                continue;
            }

            $results['found']++;
            $detailRequests[] = [
                'path' => '/accurate/api/journal-voucher/detail.do',
                'query' => ['id' => $row['id']],
            ];
            $detailPayments[] = [$payment, $record, $row];
        }

        if ($detailRequests !== []) {
            // Ambil detail 2 per batch + jeda, agar aman di bawah limit 8 request/detik.
            $details = [];
            foreach (array_chunk($detailRequests, 2, true) as $chunk) {
                $keys = array_keys($chunk);
                $batch = $this->client->getMany(array_values($chunk), 2);
                foreach ($batch as $i => $detailResult) {
                    $details[$keys[$i]] = $detailResult;
                }
                usleep(350000);
            }

            foreach ($detailPayments as $index => [$payment, $record, $row]) {
                $detailResult = $details[$index] ?? null;

                if (! is_array($detailResult) || ! ($detailResult['ok'] ?? false)) {
                    $results['errors']++;
                    $isApp = $record->source === InternalPaymentExternal::SOURCE_APP && $record->pushed_at !== null;
                    $record->update([
                        'accurate_id' => $row['id'] ?? null,
                        'status' => $isApp
                            ? InternalPaymentExternal::STATUS_CREATED
                            : InternalPaymentExternal::STATUS_EXISTS,
                        'source' => $isApp
                            ? InternalPaymentExternal::SOURCE_APP
                            : InternalPaymentExternal::SOURCE_EXISTING,
                        'match_status' => InternalPaymentExternal::MATCH_UNKNOWN,
                        'compare_note' => $detailResult['message'] ?? 'Detail JV tidak bisa dibaca.',
                        'synced_at' => now(),
                    ]);
                    continue;
                }

                $detail = $detailResult['body']['d'] ?? [];
                $applied = $this->applyDetail($payment, $record, $row, $detail, $userId);
                if ($applied['same'] === null) {
                    $results['errors']++;
                } else {
                    $results[$applied['same'] ? 'same' : 'different']++;
                }
            }
        }

        return $results;
    }

    /**
     * @param  array<string,mixed>  $row
     * @param  array<string,mixed>  $detail
     * @return array{same:?bool}
     */
    private function applyDetail(
        InternalPayment $payment,
        InternalPaymentExternal $record,
        array $row,
        array $detail,
        ?int $userId
    ): array {
        $isApp = $record->source === InternalPaymentExternal::SOURCE_APP && $record->pushed_at !== null;

        $expected = null;
        try {
            $expected = $this->buildPayload($payment);
        } catch (Throwable $e) {
            // Mapping belum lengkap: status tetap ada, perbandingan tidak bisa dilakukan.
            $record->update([
                'accurate_id' => $row['id'] ?? null,
                'status' => $isApp
                    ? InternalPaymentExternal::STATUS_CREATED
                    : InternalPaymentExternal::STATUS_EXISTS,
                'source' => $isApp
                    ? InternalPaymentExternal::SOURCE_APP
                    : InternalPaymentExternal::SOURCE_EXISTING,
                'match_status' => InternalPaymentExternal::MATCH_UNKNOWN,
                'compare_note' => $e->getMessage(),
                'synced_at' => now(),
            ]);

            return ['same' => null];
        }

        $actualLines = $detail['detailJournalVoucher'] ?? [];
        $compare = $this->compare($expected, $detail, $actualLines);

        $record->update([
            'accurate_id' => $row['id'] ?? null,
            'status' => $isApp
                ? ($compare['same'] ? InternalPaymentExternal::STATUS_CREATED : InternalPaymentExternal::STATUS_MISMATCH)
                : ($compare['same'] ? InternalPaymentExternal::STATUS_EXISTS : InternalPaymentExternal::STATUS_MISMATCH),
            'source' => $isApp
                ? InternalPaymentExternal::SOURCE_APP
                : InternalPaymentExternal::SOURCE_EXISTING,
            'match_status' => $compare['same']
                ? InternalPaymentExternal::MATCH_SAME
                : InternalPaymentExternal::MATCH_DIFFERENT,
            'accurate_line_count' => count($actualLines),
            'accurate_total' => $compare['actual_total'],
            'compare_note' => $compare['same'] ? null : $compare['note'],
            'last_error' => null,
            'synced_at' => now(),
        ]);

        if (! $compare['same']) {
            $this->log($payment, 'refresh', true, 'JV ada tetapi berbeda: ' . $compare['note'], $userId, [
                'accurate_id' => $row['id'] ?? null,
                'expected' => $expected['detailJournalVoucher'],
                'actual' => $this->normalizeActual($actualLines),
            ]);
        }

        return ['same' => $compare['same']];
    }

    /**
     * @param  array<string,mixed>  $expected
     * @param  array<string,mixed>  $detail
     * @param  array<int,array<string,mixed>>  $actualLines
     * @return array{same:bool,note:?string,actual_total:float}
     */
    private function compare(array $expected, array $detail, array $actualLines): array
    {
        $expectedDate = (string) ($expected['transDate'] ?? '');
        $actualDate = (string) ($detail['transDate'] ?? '');

        $expectedLines = $this->normalizeExpected($expected['detailJournalVoucher'] ?? []);
        $actual = $this->normalizeActual($actualLines);

        $sameLines = $expectedLines === $actual;
        $sameDate = $expectedDate === $actualDate;

        $actualTotal = round(array_sum(array_map(
            fn ($line) => $line['amountType'] === 'DEBIT' ? $line['amount'] : 0,
            $actualLines
        )), 2);

        if ($sameLines && $sameDate) {
            return ['same' => true, 'note' => null, 'actual_total' => $actualTotal];
        }

        $notes = [];
        if (! $sameDate) {
            $notes[] = 'tanggal ' . ($expectedDate ?: '-') . ' vs ' . ($actualDate ?: '-');
        }
        if (count($expectedLines) !== count($actual)) {
            $notes[] = count($expectedLines) . ' baris vs ' . count($actual) . ' baris';
        }

        $missing = array_values(array_diff($expectedLines, $actual));
        $extra = array_values(array_diff($actual, $expectedLines));
        foreach (array_slice($missing, 0, 5) as $line) {
            $notes[] = 'kurang: ' . $line;
        }
        foreach (array_slice($extra, 0, 5) as $line) {
            $notes[] = 'lebih: ' . $line;
        }

        if ($notes === []) {
            $notes[] = 'nilai/akun berbeda';
        }

        return [
            'same' => false,
            'note' => mb_substr(implode('; ', $notes), 0, 1000),
            'actual_total' => $actualTotal,
        ];
    }

    /**
     * @param  array<int,array<string,mixed>>  $entries
     * @return array<int,string>
     */
    private function normalizeExpected(array $entries): array
    {
        $rows = [];
        foreach ($entries as $entry) {
            $rows[] = ($entry['accountNo'] ?? '') . '|' . ($entry['amountType'] ?? '')
                . '|' . number_format((float) ($entry['amount'] ?? 0), 2, '.', '');
        }
        sort($rows);

        return $rows;
    }

    /**
     * @param  array<int,array<string,mixed>>  $lines
     * @return array<int,string>
     */
    private function normalizeActual(array $lines): array
    {
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = (string) ($line['glAccount']['no'] ?? '') . '|' . (string) ($line['amountType'] ?? '')
                . '|' . number_format((float) ($line['amount'] ?? 0), 2, '.', '');
        }
        sort($rows);

        return $rows;
    }

    /**
     * Revert/hapus JV yang dibuat aplikasi ini.
     *
     * @return array{ok:bool,message:string,payment_id:int,jv_number:string}
     */
    public function revert(InternalPayment $payment, ?int $userId = null): array
    {
        $record = $this->ensureRecord($payment);

        if (! $record->canRevert()) {
            $message = 'Revert hanya untuk JV yang dibuat aplikasi ini dan masih ada di Accurate Online.';
            $this->log($payment, 'revert', false, $message, $userId);

            return $this->result(false, $payment, $message);
        }

        $response = $this->client->delete('journal-voucher', (int) $record->accurate_id);
        usleep(130000);

        if (! ($response['ok'] ?? false)) {
            // Mungkin sudah dihapus manual: cek nomor.
            $lookup = $this->client->lookupByNumber('journal-voucher', (string) $payment->jv_number);
            $alreadyGone = ($lookup['ok'] ?? false) && ! is_array($lookup['row'] ?? null);

            if (! $alreadyGone) {
                $message = $response['message'] ?? 'Gagal menghapus JV di Accurate Online.';
                $record->update(['last_error' => $message, 'synced_at' => now()]);
                $this->log($payment, 'revert', false, $message, $userId);

                return $this->result(false, $payment, $message);
            }
        }

        $record->update([
            'status' => InternalPaymentExternal::STATUS_REVERTED,
            'accurate_id' => null,
            'match_status' => InternalPaymentExternal::MATCH_UNKNOWN,
            'compare_note' => null,
            'last_error' => null,
            'reverted_at' => now(),
            'reverted_by' => $userId,
            'synced_at' => now(),
        ]);

        $message = 'JV ' . $payment->jv_number . ' berhasil dihapus dari Accurate Online.';
        $this->log($payment, 'revert', true, $message, $userId);

        return $this->result(true, $payment, $message, [
            'status' => InternalPaymentExternal::STATUS_REVERTED,
        ]);
    }

    public function clearStatuses(): int
    {
        return InternalPaymentExternal::query()->delete();
    }

    /**
     * @param  array<string,mixed>  $extra
     * @return array{ok:bool,status?:string,skipped?:bool,message:string,payment_id:int,jv_number:string}
     */
    private function result(bool $ok, InternalPayment $payment, string $message, array $extra = []): array
    {
        return array_merge([
            'ok' => $ok,
            'message' => $message,
            'payment_id' => (int) $payment->id,
            'jv_number' => (string) $payment->jv_number,
        ], $extra);
    }

    /**
     * @param  array<string,mixed>  $context
     */
    private function log(
        InternalPayment $payment,
        string $action,
        bool $success,
        string $message,
        ?int $userId,
        array $context = []
    ): void {
        try {
            InternalPaymentExternalLog::create([
                'internal_payment_id' => $payment->id,
                'jv_number' => $payment->jv_number,
                'action' => $action,
                'success' => $success,
                'message' => mb_substr($message, 0, 2000),
                'context' => $context ?: null,
                'user_id' => $userId,
            ]);
        } catch (Throwable) {
            // Audit log tidak boleh menggagalkan operasi utama.
        }
    }
}
