<?php

namespace Tests\Unit;

use App\Services\PelunasanRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PelunasanRulesTest extends TestCase
{
    private function rules(): PelunasanRules
    {
        return new PelunasanRules();
    }

    #[DataProvider('ppnProvider')]
    public function test_diskon_ppn(
        float $settled,
        float $total,
        float $dpp,
        float $ppn,
        float $expected
    ): void {
        $this->assertSame($expected, $this->rules()->ppnDiscount($settled, $total, $dpp, $ppn));
    }

    public static function ppnProvider(): array
    {
        return [
            // Uang + diskon XML pas di DPP -> PPN penuh.
            'pas dpp' => [2290000.0, 2541900.0, 2290000.0, 251900.0, 251900.0],
            // Pembayaran sebagian -> proporsional.
            'sebagian' => [1960000.0, 2486400.0, 2240000.0, 246400.0, 215600.0],
            'sebagian kecil' => [540000.0, 610500.0, 550000.0, 60500.0, 59400.0],
            // Di antara DPP dan total -> sisa pembulatan.
            'pembulatan 3' => [1400000.0, 1400003.0, 1261264.0, 138739.0, 3.0],
            'pembulatan 2' => [700000.0, 700002.0, 630632.0, 69370.0, 2.0],
            // Sudah menutup total -> tidak ada diskon.
            'lunas' => [4162500.0, 4162500.0, 3750000.0, 412500.0, 0.0],
            // Invoice tanpa PPN.
            'non ppn' => [2510000.0, 2510000.0, 0.0, 0.0, 0.0],
        ];
    }

    #[DataProvider('feeProvider')]
    public function test_biaya_penutup(float $residual, float $amount, ?string $account): void
    {
        $this->assertSame(
            ['amount' => $amount, 'account' => $account],
            $this->rules()->residualFee($residual)
        );
    }

    public function test_akun_diskon_xml_dipetakan_ke_akun_online(): void
    {
        $rules = $this->rules();

        // 602000 Desktop = bank charge -> 602100 Online (Biaya Administrasi Bank).
        $this->assertSame('602100', $rules->mapDiscountAccount('602000'));
        // 602100 Desktop = stamp fee -> 602200 Online (Biaya Pos & Meterai).
        $this->assertSame('602200', $rules->mapDiscountAccount('602100'));
        // 410300 Desktop = sales discount -> 440101 Online (Diskon Penjualan IDR).
        $this->assertSame('440101', $rules->mapDiscountAccount('410300'));
        // Akun yang sudah sesuai dibiarkan.
        $this->assertSame('440101', $rules->mapDiscountAccount('440101'));
        $this->assertSame('210410', $rules->mapDiscountAccount('210410'));
    }

    public static function feeProvider(): array
    {
        return [
            'tepat 10.000 -> biaya lain-lain' => [10000.0, 10000.0, PelunasanRules::DEFAULT_OTHER_EXPENSE_ACCOUNT],
            '1 -> biaya lain-lain' => [1.0, 1.0, PelunasanRules::DEFAULT_OTHER_EXPENSE_ACCOUNT],
            '11.100 -> biaya bank' => [11100.0, 11100.0, PelunasanRules::BANK_FEE_ACCOUNT],
            '25.000 -> biaya bank' => [25000.0, 25000.0, PelunasanRules::BANK_FEE_ACCOUNT],
            'di atas 25.000 -> tidak ditutup' => [25001.0, 0.0, null],
            'nol' => [0.0, 0.0, null],
        ];
    }
}
