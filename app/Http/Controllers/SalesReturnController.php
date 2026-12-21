<?php

namespace App\Http\Controllers;

use App\Models\SalesReturn;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SalesReturnController extends Controller
{
    /**
     * Singkatan & nama bulan bahasa Indonesia dan Inggris dari export Accurate.
     */
    private const MONTHS = [
        'jan' => 1, 'januari' => 1, 'january' => 1,
        'feb' => 2, 'februari' => 2, 'february' => 2,
        'mar' => 3, 'maret' => 3, 'march' => 3,
        'apr' => 4, 'april' => 4,
        'mei' => 5, 'may' => 5,
        'jun' => 6, 'juni' => 6, 'june' => 6,
        'jul' => 7, 'juli' => 7, 'july' => 7,
        'agu' => 8, 'agt' => 8, 'ags' => 8, 'agustus' => 8, 'aug' => 8, 'august' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9,
        'okt' => 10, 'oktober' => 10, 'oct' => 10, 'october' => 10,
        'nov' => 11, 'november' => 11,
        'des' => 12, 'desember' => 12, 'dec' => 12, 'december' => 12,
    ];

    public function index(Request $request)
    {
        $bulan = $request->filled('bulan') ? (int) $request->input('bulan') : null;
        $tahun = $request->filled('tahun') ? (int) $request->input('tahun') : null;

        // Tanpa filter periode: tampilkan bulan terakhir yang ada datanya,
        // supaya hasil import langsung terlihat (bukan bulan berjalan yang bisa kosong).
        if ($bulan === null && $tahun === null) {
            $latest = SalesReturn::max('return_date');
            $anchor = $latest ? Carbon::parse($latest) : now();
            $bulan = (int) $anchor->month;
            $tahun = (int) $anchor->year;
        }

        $query = SalesReturn::query();

        if ($request->filled('customer_name')) {
            $query->where('customer_name', 'like', '%' . $request->input('customer_name') . '%');
        }

        $query->whereMonth('return_date', $bulan ?? now()->month)
            ->whereYear('return_date', $tahun ?? now()->year);

        $returns = $query
            ->orderByDesc('return_date')
            ->orderBy('return_no')
            ->orderBy('id')
            ->get();

        return view('retur-sales.index', compact('returns', 'bulan', 'tahun'));
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
        ]);

        try {
            $sheet = IOFactory::load($request->file('file')->getRealPath())->getActiveSheet();
        } catch (\Throwable $e) {
            return back()->with('error', 'File tidak bisa dibaca: ' . $e->getMessage());
        }

        if (trim((string) $sheet->getCell('B6')->getValue()) !== 'Customer No.'
            || trim((string) $sheet->getCell('H6')->getValue()) !== 'Invoice No.') {
            return back()->with('error', 'Format file tidak dikenali. Gunakan export Accurate "Sales Return by Item".');
        }

        $rows = [];
        $skipped = 0;

        for ($r = 7; $r <= $sheet->getHighestRow(); $r++) {
            $returnNo = trim((string) $sheet->getCell('H' . $r)->getValue());

            if ($returnNo === '' || $returnNo === 'Invoice No.') {
                $skipped++;
                continue;
            }

            $rows[] = [
                'customer_code' => $this->nullableString($sheet->getCell('B' . $r)->getValue()),
                'customer_name' => $this->decodeLegacyText($this->nullableString($sheet->getCell('D' . $r)->getValue())),
                'invoice_no' => $this->nullableString($sheet->getCell('F' . $r)->getValue()),
                'return_no' => $returnNo,
                'return_date' => $this->parseDate($sheet->getCell('J' . $r)->getValue()),
                'item_no' => $this->nullableString($sheet->getCell('L' . $r)->getValue()),
                'item_description' => $this->decodeLegacyText($this->nullableString($sheet->getCell('N' . $r)->getValue())),
                'unit_price' => $this->parseNumber($sheet->getCell('P' . $r)->getValue()),
                'quantity' => $this->parseNumber($sheet->getCell('R' . $r)->getValue()),
                'unit' => $this->nullableString($sheet->getCell('T' . $r)->getValue()),
                'amount' => $this->parseNumber($sheet->getCell('V' . $r)->getValue()),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($rows === []) {
            return back()->with('error', 'Tidak ada baris retur yang terbaca dari file.');
        }

        $missingDates = count(array_filter($rows, static fn (array $row): bool => $row['return_date'] === null));

        if ($missingDates === count($rows)) {
            return back()->with('error', 'Semua tanggal retur gagal dibaca. Periksa format kolom Invoice Date (contoh: 02 Jan 2026).');
        }

        $returnNos = array_values(array_unique(array_column($rows, 'return_no')));

        DB::transaction(function () use ($rows, $returnNos) {
            SalesReturn::whereIn('return_no', $returnNos)->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                SalesReturn::insert($chunk);
            }
        });

        $message = count($rows) . ' baris retur (' . count($returnNos) . ' nomor retur) berhasil diimport.';

        if ($missingDates > 0) {
            $message .= ' ' . $missingDates . ' baris tanggalnya tidak terbaca.';
        }

        return back()->with('success', $message);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Perbaiki teks warisan export Accurate lama yang menyimpan nama China
     * sebagai byte GBK di dalam string Latin-1 (mis. "ÑÅ¼Ó´ï¸»" -> "雅加达富鲁玉").
     * Hanya diterapkan bila hasil decode valid dan mengandung karakter Han.
     */
    private function decodeLegacyText(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (!preg_match('/[^\x20-\x7E]/', $value)) {
            return $value;
        }

        $raw = @mb_convert_encoding($value, 'ISO-8859-1', 'UTF-8');

        if (!is_string($raw) || $raw === '' || $raw === $value) {
            return $value;
        }

        $decoded = @mb_convert_encoding($raw, 'UTF-8', 'GBK');

        if (!is_string($decoded) || $decoded === '' || !mb_check_encoding($decoded, 'UTF-8')) {
            return $value;
        }

        if (!preg_match('/\p{Han}/u', $decoded)) {
            return $value;
        }

        // Pastikan decode bisa dikembalikan ke byte asal (tidak ada substitusi karakter).
        if (@mb_convert_encoding($decoded, 'GBK', 'UTF-8') !== $raw) {
            return $value;
        }

        return $decoded;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('Y-m-d');
        }

        // Sel tanggal Excel berupa angka serial (contoh 46023).
        if (is_int($value) || is_float($value)) {
            $serial = (float) $value;

            if ($serial >= 1 && $serial <= 100000) {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($serial)->format('Y-m-d');
            }

            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        // Format export Accurate: "02 Mei 2026", "2 Agustus 2026", dst.
        if (preg_match('/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/', $value, $matches)) {
            $month = self::MONTHS[strtolower($matches[2])] ?? null;

            if ($month !== null) {
                return Carbon::createFromDate((int) $matches[3], $month, (int) $matches[1])->format('Y-m-d');
            }
        }

        // Cadangan untuk format angka, mis. 02/05/2026 atau 2026-05-02.
        if (!preg_match('/^\d{1,4}[\/\-. ]\d{1,2}[\/\-. ]\d{2,4}/', $value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseNumber(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return 0.0;
        }

        $value = str_replace(["\u{00A0}", ' '], '', $value);
        $negative = str_starts_with($value, '-')
            || (str_starts_with($value, '(') && str_ends_with($value, ')'));

        $value = trim($value, '()');
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);

        $number = (float) $value;

        return $negative ? -abs($number) : $number;
    }
}
