<?php

namespace Tests\Unit;

use App\Http\Controllers\SalesReturnController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class SalesReturnParsingTest extends TestCase
{
    private function call(string $method, mixed $value): mixed
    {
        $reflection = new ReflectionMethod(SalesReturnController::class, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke(new SalesReturnController(), $value);
    }

    #[DataProvider('dateProvider')]
    public function test_parse_date_mengenali_bulan_indonesia(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, $this->call('parseDate', $value));
    }

    public static function dateProvider(): array
    {
        return [
            'januari' => ['02 Jan 2026', '2026-01-02'],
            'mei' => ['02 Mei 2026', '2026-05-02'],
            'agustus singkat' => ['17 Agu 2026', '2026-08-17'],
            'agustus panjang' => ['2 Agustus 2026', '2026-08-02'],
            'oktober' => ['05 Okt 2026', '2026-10-05'],
            'desember' => ['31 Des 2026', '2026-12-31'],
            'english dec' => ['01 Dec 2026', '2026-12-01'],
            'english january' => ['02 January 2026', '2026-01-02'],
            'english may' => ['17 May 2026', '2026-05-17'],
            'english october' => ['05 October 2026', '2026-10-05'],
            'format iso' => ['2026-05-02', '2026-05-02'],
            'kosong' => ['', null],
            'tidak valid' => ['bukan tanggal', null],
        ];
    }

    #[DataProvider('textProvider')]
    public function test_decode_legacy_text(?string $value, ?string $expected): void
    {
        $this->assertSame($expected, $this->call('decodeLegacyText', $value));
    }

    public static function textProvider(): array
    {
        return [
            'ascii' => ['TOKO BUAH NUSANTARA', 'TOKO BUAH NUSANTARA'],
            'latin' => ['José García', 'José García'],
            'nama china' => [
                "\u{00D1}\u{00C5}\u{00BC}\u{00D3}\u{00B4}\u{00EF}\u{00B8}\u{00BB}\u{00C2}\u{00B3}\u{00D3}\u{00F1}  JAKARTA FRUIT -  PLUIT",
                '雅加达富鲁玉  JAKARTA FRUIT -  PLUIT',
            ],
            'kosong' => [null, null],
        ];
    }
}
