<?php

namespace App\Services;

use App\Models\MappingJournalAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Menarik daftar akun Accurate Online dan mengisi mapping Jurnal Voucher.
 *
 * Prioritas auto-fill:
 *   1. Nama akun sama (jika nama internal tersedia).
 *   2. Kode akun sama.
 *   3. Tidak ditemukan -> dibiarkan untuk diisi manual.
 *
 * Bila beberapa akun external punya nama yang sama, mapping ditandai
 * "ambiguous" dan user harus memilih manual (tidak menebak).
 */
class JournalAccountMappingService
{
    private const CACHE_KEY = 'accurate.glaccounts.v2';
    private const CACHE_TTL = 3600;

    public function __construct(private AccurateApiClient $client)
    {
    }

    /**
     * @return array<string,array{no:string,name:string,account_type:?string,currency:?string}>
     */
    public function externalAccounts(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }

        $accounts = Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            if (! $this->client->configured()) {
                throw new RuntimeException('API Token dan Signature Secret Accurate belum diisi di Settings.');
            }

            $all = [];
            $page = 1;
            $pageCount = 1;

            do {
                $result = $this->client->get('/accurate/api/glaccount/list.do', [
                    'sp.pageSize' => 100,
                    'sp.page' => $page,
                    'fields' => 'id,no,name,accountType,currency',
                ]);

                if (! ($result['ok'] ?? false)) {
                    throw new RuntimeException(
                        'Gagal menarik daftar akun Accurate: ' . ($result['message'] ?? 'respons tidak dikenal')
                    );
                }

                foreach (($result['body']['d'] ?? []) as $row) {
                    $no = trim((string) ($row['no'] ?? ''));
                    if ($no === '') {
                        continue;
                    }

                    $currency = $row['currency'] ?? null;
                    if (is_array($currency)) {
                        $currency = $currency['code'] ?? null;
                    }
                    $currency = trim((string) $currency);

                    $all[$no] = [
                        'no' => $no,
                        'name' => (string) ($row['name'] ?? ''),
                        'account_type' => $row['accountType'] ?? null,
                        'currency' => $currency !== '' ? strtoupper($currency) : null,
                    ];
                }

                $pageCount = (int) ($result['body']['sp']['pageCount'] ?? 1);
                $page++;
            } while ($page <= $pageCount && $page <= 10);

            if ($all === []) {
                throw new RuntimeException('Accurate tidak mengembalikan daftar akun.');
            }

            ksort($all);

            return $all;
        });

        return is_array($accounts) ? $accounts : [];
    }

    /**
     * @return array<int,string>
     */
    public function internalAccountCodes(): array
    {
        $lineCodes = DB::table('internal_payment_lines')
            ->whereNotNull('gl_account')
            ->where('gl_account', '<>', '')
            ->distinct()
            ->pluck('gl_account');

        $bankCodes = DB::table('internal_payments')
            ->whereNotNull('cash_bank_account')
            ->where('cash_bank_account', '<>', '')
            ->distinct()
            ->pluck('cash_bank_account');

        $jvCodes = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('journal_voucher_lines')) {
            $jvCodes = DB::table('journal_voucher_lines')
                ->whereNotNull('account_internal')
                ->where('account_internal', '<>', '')
                ->distinct()
                ->pluck('account_internal');
        }

        return $lineCodes
            ->merge($bankCodes)
            ->merge($jvCodes)
            ->map(fn ($code) => trim((string) $code))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array{mapped:int,ambiguous:int,unmapped:int,skipped:int,total:int}
     */
    public function autoFill(bool $overwrite = false): array
    {
        $external = $this->externalAccounts();
        $codes = $this->internalAccountCodes();

        $byName = [];
        foreach ($external as $no => $row) {
            $key = $this->normalizeName($row['name']);
            if ($key !== '') {
                $byName[$key][] = $row;
            }
        }

        $counts = [
            'mapped' => 0,
            'ambiguous' => 0,
            'unmapped' => 0,
            'skipped' => 0,
            'total' => count($codes),
        ];

        foreach ($codes as $code) {
            $mapping = MappingJournalAccount::firstOrNew(['kode_internal' => $code]);

            if (! $overwrite && $mapping->exists && $mapping->kode_external) {
                $counts['skipped']++;
                continue;
            }

            $mapping->nama_internal = $mapping->nama_internal ?: ($mapping->nama_external ?: null);

            $matched = null;
            $matchType = MappingJournalAccount::MATCH_MANUAL;
            $candidates = [];

            // 1. Nama sama.
            $nameKey = $this->normalizeName((string) $mapping->nama_internal);
            if ($nameKey !== '' && isset($byName[$nameKey])) {
                $candidates = $byName[$nameKey];
                if (count($candidates) === 1) {
                    $matched = $candidates[0];
                    $matchType = MappingJournalAccount::MATCH_NAME;
                } else {
                    $matchType = MappingJournalAccount::MATCH_AMBIGUOUS;
                }
            }

            // 2. Kode sama.
            if ($matched === null && $matchType !== MappingJournalAccount::MATCH_AMBIGUOUS && isset($external[$code])) {
                $matched = $external[$code];
                $matchType = MappingJournalAccount::MATCH_CODE;
            }

            if ($matched !== null) {
                $mapping->kode_external = $matched['no'];
                $mapping->nama_external = $matched['name'];
                $mapping->match_type = $matchType;
                $mapping->catatan = null;
                $counts['mapped']++;
            } elseif ($matchType === MappingJournalAccount::MATCH_AMBIGUOUS) {
                $mapping->kode_external = null;
                $mapping->nama_external = implode(' | ', array_map(
                    fn ($row) => $row['no'] . ' - ' . $row['name'],
                    array_slice($candidates, 0, 8)
                ));
                $mapping->match_type = MappingJournalAccount::MATCH_AMBIGUOUS;
                $mapping->catatan = 'Nama akun sama ditemukan di beberapa akun external. Pilih manual.';
                $counts['ambiguous']++;
            } else {
                $mapping->kode_external = null;
                $mapping->nama_external = null;
                $mapping->match_type = MappingJournalAccount::MATCH_MANUAL;
                $mapping->catatan = 'Belum ada akun external yang cocok. Isi manual.';
                $counts['unmapped']++;
            }

            $mapping->is_active = true;
            $mapping->save();
        }

        return $counts;
    }

    public function normalizeName(string $name): string
    {
        $name = html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $name = mb_strtolower(trim($name), 'UTF-8');

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $name) ?? '';
    }
}
