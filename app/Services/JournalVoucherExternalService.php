<?php

namespace App\Services;

use App\Models\JournalVoucher;
use App\Models\JournalVoucherImport;
use App\Models\JournalVoucherLine;
use App\Models\MappingJournalAccount;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Jurnal Voucher External Lama:
 * XML Accurate Desktop -> mapping akun -> Accurate Online (/journal-voucher).
 */
class JournalVoucherExternalService
{
    private const MODULE = 'journal-voucher';

    public function __construct(
        private AccurateApiClient $client,
        private JournalAccountMappingService $mapping,
    ) {
    }

    /**
     * @return array{created:int,updated:int,skipped:int,line_count:int,total_amount:float,warnings:array<int,string>}
     */
    public function store(string $content, string $fileName, ?int $userId = null): array
    {
        $parsed = (new JournalVoucherXmlParser())->parse($content);
        $warnings = $parsed['warnings'];

        $external = [];
        try {
            $external = $this->mapping->externalAccounts();
        } catch (Throwable $e) {
            $warnings[] = 'Daftar akun Accurate tidak bisa dibaca: ' . $e->getMessage()
                . ' Mapping tetap memakai kode yang sama.';
        }

        $accountMap = MappingJournalAccount::query()
            ->active()
            ->whereNotNull('kode_external')
            ->where('kode_external', '<>', '')
            ->pluck('kode_external', 'kode_internal')
            ->map(fn ($code) => trim((string) $code))
            ->all();

        $branchCode = $parsed['branch_code'] ?? null;

        $unmapped = [];
        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use (
            $parsed,
            $fileName,
            $userId,
            $accountMap,
            $external,
            $branchCode,
            &$warnings,
            &$unmapped,
            &$created,
            &$updated,
            &$skipped
        ) {
            $import = JournalVoucherImport::create([
                'file_name' => $fileName,
                'exim_id' => $parsed['exim_id'],
                'branch_code' => $parsed['branch_code'],
                'voucher_count' => $parsed['voucher_count'],
                'line_count' => $parsed['line_count'],
                'total_amount' => $parsed['total_amount'],
                'user_id' => $userId,
            ]);

            foreach ($parsed['vouchers'] as $row) {
                $voucher = JournalVoucher::firstOrNew(['number' => $row['number']]);
                $isNew = ! $voucher->exists;
                $locked = $voucher->exists && $voucher->alreadyInAccurate();

                $voucher->fill([
                    'upload_id' => $import->id,
                    'transaction_id' => $row['transaction_id'],
                    'trans_date' => $row['trans_date'],
                    'description' => $row['description'],
                    'source' => $row['source'],
                    'trans_type' => $row['trans_type'],
                    'amount' => $row['amount'],
                ]);

                $lines = [];
                $missing = [];
                foreach ($row['lines'] as $line) {
                    $externalCode = $this->resolveExternalAccount(
                        (string) $line['account_internal'],
                        $line['currency'] ?? null,
                        $branchCode,
                        $accountMap,
                        $external
                    );
                    if ($externalCode === null) {
                        $missing[$line['account_internal']] = true;
                    }

                    $lines[] = [
                        'journal_voucher_id' => null,
                        'key_id' => $line['key_id'],
                        'account_internal' => $line['account_internal'],
                        'account_external' => $externalCode,
                        'amount' => $line['amount'],
                        'debit' => $line['debit'],
                        'credit' => $line['credit'],
                        'description' => $line['description'],
                        'customer_no' => $line['customer_no'],
                        'vendor_no' => $line['vendor_no'],
                        'rate' => $line['rate'],
                        'prime_amount' => $line['prime_amount'],
                        'currency' => $line['currency'],
                    ];
                }

                if ($missing !== []) {
                    foreach (array_keys($missing) as $code) {
                        $unmapped[$code] = true;
                    }
                }

                if ($locked) {
                    // Jangan turunkan status dokumen yang sudah ada/dibuat aplikasi.
                    $voucher->save();
                    $skipped++;
                } elseif ($row['trans_date'] === null) {
                    $voucher->status = JournalVoucher::STATUS_SKIPPED;
                    $voucher->message = 'Tanggal transaksi tidak valid.';
                    $voucher->save();
                    $skipped++;
                } elseif ($missing !== []) {
                    $voucher->status = JournalVoucher::STATUS_SKIPPED;
                    $voucher->message = 'Akun belum dimapping: ' . implode(', ', array_keys($missing)) . '.';
                    $voucher->save();
                    $skipped++;
                } else {
                    $voucher->status = JournalVoucher::STATUS_READY;
                    $voucher->message = null;
                    $voucher->accurate_id = null;
                    $voucher->accurate_number = null;
                    $voucher->sent_at = null;
                    $voucher->reverted_at = null;
                    $voucher->reverted_by = null;
                    $voucher->save();
                    $isNew ? $created++ : $updated++;
                }

                $voucher->lines()->delete();
                foreach ($lines as &$line) {
                    $line['journal_voucher_id'] = $voucher->id;
                }
                unset($line);
                JournalVoucherLine::insert($lines);
            }
        });

        if ($unmapped !== []) {
            $warnings[] = 'Akun berikut belum punya mapping atau tidak ditemukan di Accurate Online: '
                . implode(', ', array_keys($unmapped))
                . '. Lengkapi di menu Mapping Jurnal Voucher.';
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'line_count' => $parsed['line_count'],
            'total_amount' => $parsed['total_amount'],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * @return array{ok:bool,issues:array<int,string>}
     */
    public function validate(JournalVoucher $voucher): array
    {
        $voucher->loadMissing('lines');
        $issues = [];

        if (trim((string) $voucher->number) === '') {
            $issues[] = 'Nomor JV kosong.';
        }
        if ($voucher->trans_date === null) {
            $issues[] = 'Tanggal transaksi kosong/tidak valid.';
        }
        if ($voucher->lines->isEmpty()) {
            $issues[] = 'Tidak ada baris akun.';
        }
        if ((float) $voucher->amount <= 0) {
            $issues[] = 'Nilai JV <= 0.';
        }

        $missingAccounts = $voucher->lines
            ->filter(fn (JournalVoucherLine $line) => trim((string) $line->account_external) === '')
            ->pluck('account_internal')
            ->unique()
            ->values();
        if ($missingAccounts->isNotEmpty()) {
            $issues[] = 'Akun belum dimapping: ' . $missingAccounts->implode(', ') . '.';
        }

        $external = [];
        if ($voucher->lines->contains(fn (JournalVoucherLine $line) => $this->normalizeCurrency($line->currency) !== null)) {
            try {
                $external = $this->mapping->externalAccounts();
            } catch (Throwable) {
                // Validasi mata uang dilewati bila daftar akun Accurate tidak bisa dibaca.
            }
        }

        $currencyIssues = [];
        foreach ($voucher->lines as $line) {
            $lineCurrency = $this->normalizeCurrency($line->currency);
            if ($lineCurrency === null) {
                continue;
            }

            if ($lineCurrency !== 'IDR' && (float) $line->rate <= 1) {
                $currencyIssues[] = 'Kurs baris akun ' . $line->account_internal
                    . ' (' . $line->currency . ') belum valid.';
            }

            $account = trim((string) $line->account_external);
            if ($account === '' || ! isset($external[$account])) {
                continue;
            }

            $accountCurrency = $this->normalizeCurrency($external[$account]['currency'] ?? null);
            if ($accountCurrency !== null && $accountCurrency !== $lineCurrency) {
                $currencyIssues[] = 'Mata uang akun external ' . $account . ' (' . $accountCurrency
                    . ') tidak cocok dengan mata uang baris JV ' . $line->currency . '.';
            }
        }
        foreach (array_unique($currencyIssues) as $issue) {
            $issues[] = $issue;
        }

        $balance = round((float) $voucher->lines->sum(fn (JournalVoucherLine $line) => (float) $line->amount), 2);
        if (abs($balance) > 0.005) {
            $issues[] = 'Debit dan kredit tidak seimbang (selisih ' . number_format($balance, 2, ',', '.') . ').';
        }

        return ['ok' => $issues === [], 'issues' => $issues];
    }

    /**
     * @return array<string,mixed>
     */
    public function payload(JournalVoucher $voucher): array
    {
        $voucher->loadMissing('lines');

        $details = [];
        foreach ($voucher->lines as $line) {
            $account = trim((string) $line->account_external);
            if ($account === '') {
                throw new RuntimeException('Akun ' . $line->account_internal . ' belum dimapping.');
            }

            $amount = abs((float) $line->amount);
            $item = [
                'accountNo' => $account,
                'amountType' => $line->isDebit() ? 'DEBIT' : 'CREDIT',
                'amount' => $amount,
            ];

            $lineCurrency = $this->normalizeCurrency($line->currency);
            if ($lineCurrency !== null && ($lineCurrency !== 'IDR' || (float) $line->rate != 1)) {
                $rate = (float) $line->rate;
                $primeAmount = abs((float) $line->prime_amount);
                if ($primeAmount <= 0 && $rate > 0) {
                    $primeAmount = round($amount / $rate, 2);
                }

                $item['rate'] = $rate;
                $item['primeAmount'] = $primeAmount;
            }

            if (trim((string) $line->description) !== '') {
                $item['memo'] = (string) $line->description;
            }
            if (trim((string) $line->customer_no) !== '') {
                $item['customerNo'] = (string) $line->customer_no;
                $item['subsidiaryType'] = 'CUSTOMER';
            } elseif (trim((string) $line->vendor_no) !== '') {
                $item['vendorNo'] = (string) $line->vendor_no;
                $item['subsidiaryType'] = 'VENDOR';
            }

            $details[] = $item;
        }

        return [
            'number' => (string) $voucher->number,
            'transDate' => $voucher->trans_date?->format('d/m/Y'),
            'description' => $this->descriptionWithRateInfo($voucher),
            'detailJournalVoucher' => $details,
        ];
    }

    /**
     * @param  array<string,string>  $accountMap
     * @param  array<string,array<string,mixed>>  $external
     */
    private function resolveExternalAccount(
        string $internalCode,
        ?string $currency,
        ?string $branchCode,
        array $accountMap,
        array $external
    ): ?string {
        $normalizedCurrency = $this->normalizeCurrency($currency);
        if ($branchCode !== null && $branchCode !== '' && $normalizedCurrency !== null) {
            $override = config(
                'journal_vouchers.account_overrides.' . $branchCode . '.' . $internalCode . '.' . $normalizedCurrency
            );
            if (is_string($override) && trim($override) !== '') {
                return trim($override);
            }
        }

        $mapped = $accountMap[$internalCode] ?? null;
        if ($mapped !== null && $mapped !== '') {
            return $mapped;
        }

        // Tanpa daftar akun Accurate, jangan menebak: akun yang tidak
        // dimapping ditahan supaya tidak ditolak Accurate saat push.
        return isset($external[$internalCode]) ? $internalCode : null;
    }

    private function normalizeCurrency(?string $currency): ?string
    {
        $code = strtoupper(trim((string) $currency));
        if ($code === '') {
            return null;
        }

        return match ($code) {
            'RMB', 'YUAN' => 'CNY',
            'BATH', 'BAHT' => 'THB',
            default => $code,
        };
    }

    private function descriptionWithRateInfo(JournalVoucher $voucher): string
    {
        $description = trim((string) ($voucher->description ?? ''));
        $date = $voucher->trans_date?->format('Ymd');
        $extras = [];

        foreach ($voucher->lines as $line) {
            $currency = strtoupper(trim((string) $line->currency));
            $rate = (float) $line->rate;
            if ($currency === '' || $currency === 'IDR' || $rate <= 0) {
                continue;
            }

            $key = $currency . '|' . $rate;
            if (isset($extras[$key])) {
                continue;
            }

            $label = $currency . ' : ' . $this->formatRate($rate);
            if ($date !== null && $date !== '') {
                $label .= ' - ' . $date;
            }
            $extras[$key] = $label;
        }

        if ($extras === []) {
            return $description;
        }

        $suffix = implode(' | ', $extras);

        return $description === '' ? $suffix : $description . ' | ' . $suffix;
    }

    private function formatRate(float $rate): string
    {
        if (abs($rate - round($rate)) < 0.000001) {
            return number_format($rate, 0, ',', '.');
        }

        $formatted = number_format($rate, 2, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }

    /**
     * @param  array<int,int>  $ids
     * @return array<int,array<string,mixed>>
     */
    public function push(array $ids, bool $dryRun = false, ?int $userId = null): array
    {
        $vouchers = JournalVoucher::with('lines')->whereIn('id', $ids)->orderBy('id')->get();
        $results = [];

        foreach ($vouchers as $voucher) {
            $base = [
                'id' => $voucher->id,
                'number' => $voucher->number,
                'trans_date' => $voucher->trans_date?->format('d/m/Y'),
                'amount' => (float) $voucher->amount,
            ];

            if ($voucher->alreadyInAccurate()) {
                $results[] = $base + [
                    'status' => 'skipped',
                    'message' => 'Sudah ada di Accurate (' . ($voucher->accurate_number ?: $voucher->number) . ') — dilewati.',
                ];
                continue;
            }

            $validation = $this->validate($voucher);
            if (! $validation['ok']) {
                $message = implode(' ', $validation['issues']);
                if (! $dryRun) {
                    $voucher->update(['status' => JournalVoucher::STATUS_FAILED, 'message' => $message]);
                }
                $results[] = $base + ['status' => 'failed', 'message' => $message];
                continue;
            }

            $payload = $this->payload($voucher);

            if ($dryRun) {
                $results[] = $base + [
                    'status' => 'ready',
                    'message' => 'Simulasi — tidak ada data dikirim.',
                    'payload' => $payload,
                ];
                continue;
            }

            $lookup = $this->client->lookupByNumber(self::MODULE, (string) $voucher->number);
            usleep(130000); // <= 8 request/detik
            if (! ($lookup['ok'] ?? false)) {
                $message = 'Gagal cek nomor ke Accurate: ' . ($lookup['message'] ?? 'unknown');
                $voucher->update(['status' => JournalVoucher::STATUS_FAILED, 'message' => $message]);
                $results[] = $base + ['status' => 'failed', 'message' => $message];
                continue;
            }

            if (is_array($lookup['row'] ?? null)) {
                $voucher->update([
                    'status' => JournalVoucher::STATUS_EXISTS,
                    'accurate_id' => $lookup['row']['id'] ?? null,
                    'accurate_number' => $lookup['row']['number'] ?? $voucher->number,
                    'message' => 'Sudah ada di Accurate — dilewati.',
                    'reverted_at' => null,
                    'reverted_by' => null,
                    'sent_at' => now(),
                ]);
                $results[] = $base + [
                    'status' => 'exists',
                    'message' => 'Sudah ada di Accurate — dilewati.',
                    'accurate_id' => $voucher->accurate_id,
                ];
                continue;
            }

            $response = $this->client->post('/accurate/api/' . self::MODULE . '/save.do', $payload);
            usleep(130000);

            if (! ($response['ok'] ?? false)) {
                $message = $response['message'] ?? 'Gagal menyimpan ke Accurate.';
                $voucher->update([
                    'status' => JournalVoucher::STATUS_FAILED,
                    'message' => $message,
                    'request_json' => json_encode($payload),
                    'response_json' => json_encode($response['body'] ?? []),
                ]);
                $results[] = $base + ['status' => 'failed', 'message' => $message];
                continue;
            }

            $saved = $response['body']['d'] ?? $response['body']['r'] ?? [];
            if (isset($saved[0]) && is_array($saved[0])) {
                $saved = $saved[0];
            }
            $accurateId = is_array($saved) ? ($saved['id'] ?? null) : null;
            $accurateNumber = is_array($saved) ? ($saved['number'] ?? null) : null;

            if ($accurateId === null) {
                $found = $this->client->findByNumber(self::MODULE, (string) $voucher->number);
                $accurateId = $found['id'] ?? null;
                $accurateNumber = $found['number'] ?? null;
            }

            $voucher->update([
                'status' => JournalVoucher::STATUS_SENT,
                'accurate_id' => $accurateId,
                'accurate_number' => $accurateNumber ?: $voucher->number,
                'sent_at' => now(),
                'reverted_at' => null,
                'reverted_by' => null,
                'message' => null,
                'request_json' => json_encode($payload),
                'response_json' => json_encode($response['body'] ?? []),
            ]);

            $results[] = $base + [
                'status' => 'sent',
                'message' => 'Jurnal Voucher dibuat di Accurate.',
                'accurate_id' => $accurateId,
                'accurate_number' => $accurateNumber ?: $voucher->number,
            ];
        }

        return $results;
    }

    /**
     * @param  array<int,int>  $ids
     * @return array<int,array<string,mixed>>
     */
    public function revert(array $ids, ?int $userId = null): array
    {
        $vouchers = JournalVoucher::whereIn('id', $ids)->orderBy('id')->get();
        $results = [];

        foreach ($vouchers as $voucher) {
            $base = ['id' => $voucher->id, 'number' => $voucher->number];

            if ($voucher->status !== JournalVoucher::STATUS_SENT) {
                $results[] = $base + [
                    'status' => 'skipped',
                    'message' => 'Hanya JV yang dibuat aplikasi ini yang bisa dihapus.',
                ];
                continue;
            }

            $accurateId = $voucher->accurate_id;
            if ($accurateId === null) {
                $found = $this->client->findByNumber(self::MODULE, (string) $voucher->number);
                $accurateId = $found['id'] ?? null;
            }

            if ($accurateId === null) {
                $results[] = $base + [
                    'status' => 'skipped',
                    'message' => 'JV tidak ditemukan di Accurate.',
                ];
                continue;
            }

            $response = $this->client->delete(self::MODULE, (int) $accurateId);
            usleep(130000);

            if (! ($response['ok'] ?? false)) {
                $results[] = $base + [
                    'status' => 'failed',
                    'message' => $response['message'] ?? 'Gagal menghapus di Accurate.',
                ];
                continue;
            }

            $voucher->update([
                'status' => JournalVoucher::STATUS_REVERTED,
                'accurate_id' => (int) $accurateId,
                'reverted_at' => now(),
                'reverted_by' => $userId,
                'message' => 'Direvert: JV dihapus dari Accurate.',
            ]);
            $results[] = $base + ['status' => 'reverted', 'message' => 'Berhasil direvert.'];
        }

        return $results;
    }

    /**
     * @param  array<int,int>  $ids
     * @return array<int,array<string,mixed>>
     */
    public function refresh(array $ids): array
    {
        $vouchers = JournalVoucher::whereIn('id', $ids)->orderBy('id')->get();
        $results = [];

        foreach ($vouchers as $voucher) {
            $base = ['id' => $voucher->id, 'number' => $voucher->number];
            $lookup = $this->client->lookupByNumber(self::MODULE, (string) $voucher->number);
            usleep(130000);

            if (! ($lookup['ok'] ?? false)) {
                $results[] = $base + [
                    'status' => 'failed',
                    'message' => $lookup['message'] ?? 'Gagal menghubungi Accurate.',
                ];
                continue;
            }

            $row = $lookup['row'] ?? null;

            if (is_array($row)) {
                if ($voucher->status !== JournalVoucher::STATUS_SENT) {
                    $voucher->update([
                        'status' => JournalVoucher::STATUS_EXISTS,
                        'accurate_id' => $row['id'] ?? $voucher->accurate_id,
                        'accurate_number' => $row['number'] ?? $voucher->number,
                        'message' => 'Ditemukan di Accurate.',
                    ]);
                }
                $results[] = $base + [
                    'status' => 'exists',
                    'message' => 'Ditemukan di Accurate.',
                    'accurate_id' => $row['id'] ?? null,
                ];
            } else {
                if ($voucher->status === JournalVoucher::STATUS_EXISTS) {
                    $voucher->update([
                        'status' => JournalVoucher::STATUS_READY,
                        'accurate_id' => null,
                        'accurate_number' => null,
                        'message' => null,
                    ]);
                }
                $results[] = $base + ['status' => 'missing', 'message' => 'Tidak ditemukan di Accurate.'];
            }
        }

        return $results;
    }
}
