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
 * Membuat, memeriksa, membandingkan, dan me-revert Pembayaran
 * (Accurate Online: Kas & Bank -> Pembayaran, modul other-payment)
 * dari data Payment Internal.
 *
 * Struktur payload other-payment:
 *   - bankNo        : nomor akun kas/bank (hasil mapping)
 *   - detailAccount : baris beban/akun lain; nilai negatif diperbolehkan
 *   - payee, transDate, number, description, chequeNo
 *
 * Baris kas/bank tidak dikirim di detailAccount karena sudah diwakili
 * oleh bankNo. Total detailAccount harus sama dengan nilai payment.
 */
class JournalVoucherService
{
    /** Modul Accurate Online untuk menu Kas & Bank -> Pembayaran. */
    public const MODULE = 'other-payment';

    public function __construct(private AccurateApiClient $client)
    {
    }

    public function ensureRecord(InternalPayment $payment): InternalPaymentExternal
    {
        $record = InternalPaymentExternal::firstOrNew([
            'internal_payment_id' => $payment->id,
        ]);

        if ($record->exists && $record->jv_number !== $payment->jv_number) {
            // Nomor dokumen berubah setelah re-import: status lama tidak berlaku.
            $record->jv_number = $payment->jv_number;
            $record->accurate_id = null;
            $record->status = InternalPaymentExternal::STATUS_NOT_CREATED;
            $record->source = InternalPaymentExternal::SOURCE_NONE;
            $record->match_status = InternalPaymentExternal::MATCH_UNKNOWN;
            $record->compare_note = 'Nomor dokumen berubah setelah re-import.';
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
     * Susun payload other-payment/save.do dari satu payment.
     *
     * @return array{bankNo:string,payee:string,transDate:string,number:string,description:string,chequeNo?:string,detailAccount:array<int,array<string,mixed>>}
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

        $bankAccount = $payment->cash_bank_account
            ? $mapping->get((string) $payment->cash_bank_account)?->kode_external
            : null;

        if (! $bankAccount) {
            throw new RuntimeException(
                'Akun kas/bank ' . ($payment->cash_bank_account ?: '-') . ' belum dimapping.'
            );
        }

        $details = [];
        $total = 0.0;

        foreach ($payment->lines as $line) {
            $amount = round((float) $line->amount, 2);
            if (abs($amount) < 0.005) {
                continue;
            }

            $row = $mapping->get((string) $line->gl_account);
            $account = $row?->kode_external;

            if (! $account) {
                throw new RuntimeException('Akun internal ' . $line->gl_account . ' belum dimapping.');
            }

            $expenseName = trim((string) ($row->nama_external ?: $row->nama_internal ?: $account));
            if ($expenseName === '') {
                $expenseName = (string) $account;
            }

            $item = [
                'accountNo' => (string) $account,
                'amount' => $amount,
                'expenseName' => mb_substr($expenseName, 0, 200),
            ];

            $memo = trim((string) ($line->description ?? ''));
            if ($memo !== '') {
                $item['memo'] = mb_substr($memo, 0, 500);
            }

            $details[] = $item;
            $total += $amount;
        }

        if ($details === []) {
            throw new RuntimeException('Tidak ada baris pembayaran yang bisa dibuat.');
        }

        $paymentAmount = round((float) $payment->amount, 2);
        if (abs($total - $paymentAmount) > 0.01) {
            throw new RuntimeException(
                'Total baris ' . number_format($total, 2, ',', '.')
                . ' tidak sama dengan nilai payment ' . number_format($paymentAmount, 2, ',', '.') . '.'
            );
        }

        $payload = [
            'bankNo' => (string) $bankAccount,
            'payee' => (string) ($payment->payee ?? ''),
            'transDate' => $payment->trans_date?->format('d/m/Y'),
            'number' => (string) $payment->jv_number,
            'description' => (string) ($payment->description ?: ('Payment ' . $payment->jv_number)),
            'detailAccount' => $details,
        ];

        if (trim((string) $payment->cheque_no) !== '') {
            $payload['chequeNo'] = (string) $payment->cheque_no;
        }

        return $payload;
    }

    /**
     * Buat Pembayaran untuk satu payment. Idempotent: nomor yang sudah ada
     * di modul Pembayaran akan dilewati.
     *
     * Nomor yang masih ada sebagai Jurnal Voucher ditolak agar tidak terjadi
     * pencatatan dobel (JV lama + Pembayaran baru).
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

        // Selalu cek nomor ke Accurate. Status lokal bisa basi bila dokumen
        // dihapus manual di Accurate Online.
        $lookup = $this->client->lookupByNumber(self::MODULE, (string) $payment->jv_number);
        if (! ($lookup['ok'] ?? false)) {
            $message = $lookup['message'] ?? 'Gagal memeriksa nomor Pembayaran ke Accurate.';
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

            // JV sudah ada: jangan dibuat ulang, tetapi ambil detailnya supaya
            // status lokal ikut akurat (sudah ada / beda), bukan hanya "ada".
            $detailResult = $this->client->get('/accurate/api/' . self::MODULE . '/detail.do', [
                'id' => (int) ($row['id'] ?? 0),
            ]);

            if (($detailResult['ok'] ?? false) && (int) ($row['id'] ?? 0) > 0) {
                $detail = $detailResult['body']['d'] ?? [];
                if (isset($detail[0]) && is_array($detail[0])) {
                    $detail = $detail[0];
                }

                $this->applyDetail($payment, $record, $row, is_array($detail) ? $detail : [], $userId);
                $record->refresh();
            } else {
                // Detail tidak terbaca: tetap catat sebagai sudah ada.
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
                    'match_status' => InternalPaymentExternal::MATCH_UNKNOWN,
                    'compare_note' => $detailResult['message'] ?? 'Detail Pembayaran tidak bisa dibaca.',
                    'synced_at' => now(),
                    'last_error' => null,
                    'reverted_at' => null,
                    'reverted_by' => null,
                ]);
            }

            $message = 'Pembayaran ' . $payment->jv_number . ' sudah ada di Accurate Online; tidak dibuat ulang.';
            if ($record->status === InternalPaymentExternal::STATUS_MISMATCH && $record->compare_note) {
                $message .= ' Perbedaan: ' . $record->compare_note;
            }
            $this->log($payment, 'create', true, $message, $userId);

            return $this->result(true, $payment, $message, [
                'skipped' => true,
                'status' => $record->status,
            ]);
        }

        // Nomor yang masih ada di Jurnal Voucher tidak boleh dibuatkan
        // Pembayaran: akan tercatat dobel di Accurate.
        $jvLookup = $this->client->lookupByNumber('journal-voucher', (string) $payment->jv_number);
        if (! ($jvLookup['ok'] ?? false)) {
            $message = $jvLookup['message'] ?? 'Gagal memeriksa Jurnal Voucher ke Accurate.';
            $record->update([
                'status' => InternalPaymentExternal::STATUS_FAILED,
                'last_error' => $message,
                'synced_at' => now(),
            ]);
            $this->log($payment, 'create', false, $message, $userId);

            return $this->result(false, $payment, $message);
        }

        if (is_array($jvLookup['row'] ?? null)) {
            $jv = $jvLookup['row'];
            $message = 'Nomor ' . $payment->jv_number
                . ' masih ada sebagai Jurnal Voucher di Accurate Online (id ' . ($jv['id'] ?? '-') . '). '
                . 'Pembayaran tidak dibuat agar tidak dobel. Hapus/migrasikan JV tersebut terlebih dahulu.';

            $record->update([
                'status' => InternalPaymentExternal::STATUS_FAILED,
                'last_error' => $message,
                'synced_at' => now(),
            ]);
            $this->log($payment, 'create', false, $message, $userId, [
                'journal_voucher_id' => $jv['id'] ?? null,
            ]);

            return $this->result(false, $payment, $message);
        }

        // Beri jeda sebelum save: dalam satu create ada 3 request berurutan
        // (other-payment, journal-voucher, save) agar tidak kena limit 8/detik.
        usleep(130000);

        $lineCount = count($payload['detailAccount']);
        $total = round(array_sum(array_map(
            fn ($entry) => (float) $entry['amount'],
            $payload['detailAccount']
        )), 2);

        // Tandai sebagai milik aplikasi SEBELUM request, supaya bila request
        // timeout tetapi dokumen sudah tercipta, retry/refresh tetap mengenali
        // sebagai milik aplikasi.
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
            'reverted_at' => null,
            'reverted_by' => null,
        ]);

        $response = $this->client->post('/accurate/api/' . self::MODULE . '/save.do', $payload);
        usleep(130000);

        if (! ($response['ok'] ?? false)) {
            $message = $response['message'] ?? 'Accurate menolak pembuatan Pembayaran.';
            $record->update([
                'status' => InternalPaymentExternal::STATUS_FAILED,
                'last_error' => $message,
                'synced_at' => now(),
            ]);
            $this->log($payment, 'create', false, $message, $userId, ['payload' => $payload]);

            return $this->result(false, $payment, $message);
        }

        $saved = $response['body']['r'] ?? $response['body']['d'] ?? [];
        if (isset($saved[0]) && is_array($saved[0])) {
            $saved = $saved[0];
        }
        $accurateId = is_array($saved) ? ($saved['id'] ?? null) : null;

        if ($accurateId === null) {
            $again = $this->client->lookupByNumber(self::MODULE, (string) $payment->jv_number);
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
            'reverted_at' => null,
            'reverted_by' => null,
        ]);

        $message = 'Pembayaran ' . $payment->jv_number . ' berhasil dibuat di Accurate Online.';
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

        $lookup = $this->client->get('/accurate/api/' . self::MODULE . '/list.do', $query);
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
                'path' => '/accurate/api/' . self::MODULE . '/detail.do',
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
                        'compare_note' => $detailResult['message'] ?? 'Detail Pembayaran tidak bisa dibaca.',
                        'synced_at' => now(),
                    ]);
                    continue;
                }

                $detail = $detailResult['body']['d'] ?? [];
                if (isset($detail[0]) && is_array($detail[0])) {
                    $detail = $detail[0];
                }

                $applied = $this->applyDetail($payment, $record, $row, is_array($detail) ? $detail : [], $userId);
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

        $actualLines = $detail['detailAccount'] ?? [];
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
            $this->log($payment, 'refresh', true, 'Pembayaran ada tetapi berbeda: ' . $compare['note'], $userId, [
                'accurate_id' => $row['id'] ?? null,
                'expected' => $expected['detailAccount'],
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
        $expectedBank = (string) ($expected['bankNo'] ?? '');
        $actualBank = (string) ($detail['bank']['no'] ?? '');

        $expectedLines = $this->normalizeExpected($expected['detailAccount'] ?? []);
        $actual = $this->normalizeActual($actualLines);

        $sameLines = $expectedLines === $actual;
        $sameDate = $expectedDate === $actualDate;
        $sameBank = $expectedBank === $actualBank;

        $actualTotal = round(array_sum(array_map(
            fn ($line) => (float) ($line['amount'] ?? 0),
            $actualLines
        )), 2);

        if ($sameLines && $sameDate && $sameBank) {
            return ['same' => true, 'note' => null, 'actual_total' => $actualTotal];
        }

        $notes = [];
        if (! $sameDate) {
            $notes[] = 'tanggal ' . ($expectedDate ?: '-') . ' vs ' . ($actualDate ?: '-');
        }
        if (! $sameBank) {
            $notes[] = 'bank ' . ($expectedBank ?: '-') . ' vs ' . ($actualBank ?: '-');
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
            $rows[] = ($entry['accountNo'] ?? '') . '|'
                . number_format((float) ($entry['amount'] ?? 0), 2, '.', '');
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
            $rows[] = (string) ($line['account']['no'] ?? '') . '|'
                . number_format((float) ($line['amount'] ?? 0), 2, '.', '');
        }
        sort($rows);

        return $rows;
    }

    /**
     * Revert/hapus Pembayaran yang dibuat aplikasi ini.
     *
     * @return array{ok:bool,message:string,payment_id:int,jv_number:string}
     */
    public function revert(InternalPayment $payment, ?int $userId = null): array
    {
        $record = $this->ensureRecord($payment);

        if (! $record->canRevert()) {
            $message = 'Revert hanya untuk Pembayaran yang dibuat aplikasi ini dan masih ada di Accurate Online.';
            $this->log($payment, 'revert', false, $message, $userId);

            return $this->result(false, $payment, $message);
        }

        $response = $this->client->delete(self::MODULE, (int) $record->accurate_id);
        usleep(130000);

        if (! ($response['ok'] ?? false)) {
            // Mungkin sudah dihapus manual: cek nomor.
            $lookup = $this->client->lookupByNumber(self::MODULE, (string) $payment->jv_number);
            $alreadyGone = ($lookup['ok'] ?? false) && ! is_array($lookup['row'] ?? null);

            if (! $alreadyGone) {
                $message = $response['message'] ?? 'Gagal menghapus Pembayaran di Accurate Online.';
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

        $message = 'Pembayaran ' . $payment->jv_number . ' berhasil dihapus dari Accurate Online.';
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
