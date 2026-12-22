<?php

namespace App\Services;

use App\Models\MappingAccount;
use App\Models\MappingCustomer;
use App\Models\Setting;

/**
 * Aturan konversi pelunasan internal -> external.
 *
 *  - BANKACCOUNT diganti rekening external (default 110201)
 *  - BILLTOID internal dipetakan ke kode customer external
 *  - Semua angka pembayaran/diskon diambil apa adanya dari XML
 *  - Satu-satunya tambahan: diskon PPN (210410) karena invoice di
 *    Accurate Online memakai PPN, sedangkan invoice Accurate Desktop tidak
 *  - Selisih kecil (<= 25.000) setelah diskon PPN dibukukan sebagai biaya:
 *      tepat 10.000 -> 602200 (Biaya Pos & Meterai)
 *      lainnya      -> 602100 (Biaya Administrasi Bank)
 *  - Pemetaan akun internal -> external dibaca dari tabel mapping_accounts
 *    (fallback ke konstanta DISCOUNT_ACCOUNT_MAP bila tabel belum diisi).
 */
class PelunasanRules
{
    public const DEFAULT_BANK_NO = '110201';
    public const DEFAULT_DISC_ACCOUNT = '210410';
    public const DEFAULT_PAYMENT_METHOD = 'BANK_TRANSFER';
    public const STAMP_FEE_ACCOUNT = '602200';
    public const BANK_FEE_ACCOUNT = '602100';
    public const DEFAULT_OTHER_INCOME_ACCOUNT = '710400';
    public const DEFAULT_OTHER_EXPENSE_ACCOUNT = '602800';
    // Harus akun liabilitas (OTHER_CURRENT_LIABILITY), bukan ACCOUNT_PAYABLE:
    // akun AP mewajibkan vendor pada jurnal sehingga jurnal overpay gagal.
    public const DEFAULT_TITIPAN_ACCOUNT = '210205';
    public const DEFAULT_CLEARING_ACCOUNT = '110294';
    public const DEFAULT_AR_ACCOUNT = '110301';
    public const RESIDUAL_TOLERANCE = 25000.0;
    public const OVERPAY_TOLERANCE = 10000.0;
    public const SMALL_DIFF_LIMIT = 10000.0;

    /** Fallback hardcode — dipakai bila tabel mapping_accounts kosong/tidak ditemukan. */
    public const DISCOUNT_ACCOUNT_MAP = [
        '602000' => '602100',
        '602100' => '602200',
        '410300' => '440101',
    ];

    /** @var array<string, array<string,string>>|null cache per cabang */
    private ?array $customerMaps = null;

    /** @var array<string, array<string, array<string,string>>>|null */
    private ?array $accountMap = null;

    public function bankNo(): string
    {
        return (string) (Setting::get('pelunasan_bank_no') ?: self::DEFAULT_BANK_NO);
    }

    public function discAccount(): string
    {
        return (string) (Setting::get('pelunasan_disc_account') ?: self::DEFAULT_DISC_ACCOUNT);
    }

    public function paymentMethod(): string
    {
        return (string) (Setting::get('pelunasan_payment_method') ?: self::DEFAULT_PAYMENT_METHOD);
    }

    public function ppnRate(): float
    {
        return ((float) Setting::get('tax_rate', 11)) / 100;
    }

    public function otherIncomeAccount(): string
    {
        return (string) (Setting::get('pelunasan_other_income_account')
            ?: self::DEFAULT_OTHER_INCOME_ACCOUNT);
    }

    public function otherExpenseAccount(): string
    {
        try {
            $value = Setting::get('pelunasan_other_expense_account');
        } catch (\Throwable) {
            $value = null;
        }

        return (string) ($value ?: self::DEFAULT_OTHER_EXPENSE_ACCOUNT);
    }

    public function titipanAccount(): string
    {
        return (string) (Setting::get('pelunasan_titipan_account')
            ?: self::DEFAULT_TITIPAN_ACCOUNT);
    }

    /**
     * Akun clearing titipan customer (wajib tipe Kas & Bank agar bisa dipakai
     * sebagai bankNo sales-receipt). Saldo akhir wajib 0 setiap bulan.
     */
    public function clearingAccount(): string
    {
        return (string) (Setting::get('pelunasan_clearing_account')
            ?: self::DEFAULT_CLEARING_ACCOUNT);
    }

    public function arAccount(): string
    {
        return (string) (Setting::get('pelunasan_ar_account')
            ?: self::DEFAULT_AR_ACCOUNT);
    }

    /** Akun diskon PPN (untuk detailDiscount PPN di payload). */
    public function ppnDiscountAccount(): string
    {
        return $this->discAccount();
    }

    /**
     * Ambil akun external dari akun internal.
     *
     * Prioritas: exact branch -> branch ALL -> fallback hardcode (DISCOUNT)
     * -> kode asli.
     */
    public function mapAccount(string $accountNo, string $jenis, ?string $branch = null): string
    {
        $accountNo = trim($accountNo);
        if ($accountNo === '') {
            return '';
        }

        $map = $this->getAccountMap();
        $branchKey = $branch ?? 'ALL';

        if (isset($map[$branchKey][$jenis][$accountNo])) {
            return $map[$branchKey][$jenis][$accountNo];
        }
        if (isset($map['ALL'][$jenis][$accountNo])) {
            return $map['ALL'][$jenis][$accountNo];
        }

        if ($jenis === MappingAccount::JENIS_DISCOUNT && isset(self::DISCOUNT_ACCOUNT_MAP[$accountNo])) {
            return self::DISCOUNT_ACCOUNT_MAP[$accountNo];
        }

        return $accountNo;
    }

    /** Akun diskon XML -> akun Accurate Online. */
    public function mapDiscountAccount(string $accountNo, ?string $branch = null): string
    {
        return $this->mapAccount($accountNo, MappingAccount::JENIS_DISCOUNT, $branch);
    }

    /**
     * Akun bank external. Bila XML membawa BANKACCOUNT, petakan sesuai cabang;
     * bila tidak ada mapping, pakai rekening default dari Settings.
     */
    public function bankAccount(?string $xmlBankAccount = null, ?string $branch = null): string
    {
        $raw = trim((string) $xmlBankAccount);

        // XML punya nomor rekening: pakai hasil pemetaan (bila ada).
        // Bila belum dipetakan, kirim apa adanya supaya ditolak Accurate dan
        // terlihat di panel diagnosa — jangan diam-diam pindah ke rekening lain.
        if ($raw !== '') {
            return $this->mapAccount($raw, MappingAccount::JENIS_BANK, $branch);
        }

        return $this->bankNo();
    }

    /**
     * Apakah akun internal ini sudah punya pemetaan ke akun external?
     * Dipakai panel diagnosa sebelum kirim (mencegah akun tak dikenal).
     */
    public function isAccountMapped(string $accountNo, string $branch, string $jenis): bool
    {
        $accountNo = trim($accountNo);
        if ($accountNo === '') {
            return true;
        }

        $map = $this->getAccountMap();

        if (isset($map[$branch][$jenis][$accountNo]) || isset($map['ALL'][$jenis][$accountNo])) {
            return true;
        }

        return $jenis === MappingAccount::JENIS_DISCOUNT
            && isset(self::DISCOUNT_ACCOUNT_MAP[$accountNo]);
    }

    /**
     * Peta kode customer internal -> external.
     * Bila $branch diisi: pakai baris cabang tersebut, lalu fallback ALL.
     * Bila null: pakai semua baris (kompatibilitas lama; JKT menang).
     *
     * @return array<string,string>
     */
    public function customerMap(?string $branch = null): array
    {
        $cacheKey = $branch ?? '*';
        if ($this->customerMaps !== null && array_key_exists($cacheKey, $this->customerMaps)) {
            return $this->customerMaps[$cacheKey];
        }

        $rows = MappingCustomer::query()
            ->select('kode_internal', 'kode_external', 'branch')
            ->orderBy('branch', 'desc')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $rowBranch = (string) $row->branch;

            if ($branch !== null) {
                if ($rowBranch !== $branch && $rowBranch !== 'ALL') {
                    continue;
                }
            }

            $key = trim((string) $row->kode_internal);
            if ($key !== '' && ! isset($map[$key])) {
                $map[$key] = trim((string) $row->kode_external);
            }
        }

        $this->customerMaps ??= [];
        $this->customerMaps[$cacheKey] = $map;

        return $map;
    }

    public function externalCode(string $internalCode, ?string $branch = null): ?string
    {
        $code = trim($internalCode);
        $mapped = $this->customerMap($branch)[$code] ?? null;

        return $mapped !== null && trim($mapped) !== '' ? trim($mapped) : null;
    }

    /**
     * Apakah nomor dokumen termasuk DBM (uang masuk)?
     * Mengenali DBM sebagai token: DBM-2601-001, SBY-DBM-2601-001, DBM_SBY_...
     * Halaman ini khusus pelunasan/penerimaan, jadi DKM (uang keluar) dilewati.
     */
    public function isDbm(?string $sequenceNo): bool
    {
        $seq = strtoupper(trim((string) $sequenceNo));
        if ($seq === '') {
            return false;
        }

        return (bool) preg_match('/(^|[^A-Z0-9])DBM([^A-Z0-9]|$)/', $seq);
    }

    /** Deteksi PPN dari kode customer external — sama dengan converter v2. */
    public function isKenaPpn(?string $code): bool
    {
        $code = strtoupper(trim((string) $code));
        if (str_contains($code, 'TNPWP')) {
            return false;
        }
        if (str_contains($code, 'KTP') || str_contains($code, 'NPWP')) {
            return true;
        }

        return false;
    }

    /**
     * Akun tujuan selisih LEBIH bayar (cheque > total invoice):
     * - <= 25.000 -> Pendapatan Lain-lain
     * - >  25.000 -> Uang Titipan Customer
     */
    public function overpayAccount(float $excess): ?string
    {
        if ($excess <= 0) {
            return null;
        }

        return $excess <= self::OVERPAY_TOLERANCE
            ? $this->otherIncomeAccount()
            : $this->titipanAccount();
    }

    /**
     * Diskon PPN untuk satu invoice.
     *
     * $settled = uang XML + diskon XML (bukan hanya uang masuk).
     * - sudah menutup total invoice  -> 0 (tidak ada PPN yang perlu didiskon)
     * - menutup DPP / di bawah DPP   -> proporsional (penuh bila settled = DPP)
     * - di antara DPP dan total      -> sisa PPN (pembulatan Rp 1-3)
     */
    public function ppnDiscount(float $settled, float $total, float $dpp, float $ppn): float
    {
        if ($total <= 0 || $ppn <= 0) {
            return 0.0;
        }

        if ($settled >= $total - 0.005) {
            return 0.0;
        }

        if ($dpp > 0 && $settled <= $dpp) {
            $ratio = max(0.0, min(1.0, $settled / $dpp));

            return round(min($ppn, $ppn * $ratio), 2);
        }

        return round(min($ppn, max(0.0, $total - $settled)), 2);
    }

    /**
     * Biaya penutup selisih kecil setelah diskon PPN.
     *
     * @return array{amount:float, account:?string}
     */
    public function residualFee(float $residual): array
    {
        $residual = round($residual, 2);

        if ($residual <= 0 || $residual > self::RESIDUAL_TOLERANCE) {
            return ['amount' => 0.0, 'account' => null];
        }

        // Selisih kurang <= Rp10.000 masuk Biaya Lain-lain.
        if ($residual <= self::SMALL_DIFF_LIMIT) {
            return ['amount' => $residual, 'account' => $this->otherExpenseAccount()];
        }

        return [
            'amount' => $residual,
            'account' => self::BANK_FEE_ACCOUNT,
        ];
    }

    /**
     * @return array<string, array<string, array<string,string>>>
     */
    private function getAccountMap(): array
    {
        if ($this->accountMap !== null) {
            return $this->accountMap;
        }

        try {
            $rows = MappingAccount::query()
                ->select('branch', 'jenis', 'kode_internal', 'kode_external')
                ->get();
        } catch (\Throwable) {
            // Unit test murni tanpa koneksi database: pakai fallback hardcode.
            return $this->accountMap = [];
        }

        $map = [];
        foreach ($rows as $row) {
            $branch = (string) $row->branch;
            $jenis = (string) $row->jenis;

            $map[$branch][$jenis][trim((string) $row->kode_internal)] = trim((string) $row->kode_external);
        }

        return $this->accountMap = $map;
    }
}
