<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Import master vendor dari file Excel "Daftar Pemasok" Accurate Online.
 *
 * Header dibaca berdasarkan nama (bukan posisi), sehingga urutan kolom
 * boleh berubah selama nama header tetap sama.
 */
class SupplierExcelImporter
{
    public const CHUNK_SIZE = 50;
    public const MAX_WARNINGS = 100;

    private const SHEET_NAME = 'Daftar Pemasok';

    private const REQUIRED_HEADERS = ['ID Pemasok', 'Nama'];

    private SupplierPayloadMapper $mapper;

    private SupplierWriter $writer;

    public function __construct(?SupplierPayloadMapper $mapper = null, ?SupplierWriter $writer = null)
    {
        $this->mapper = $mapper ?? new SupplierPayloadMapper();
        $this->writer = $writer ?? new SupplierWriter();
    }

    /**
     * Baca file Excel menjadi baris asosiatif (header => nilai).
     *
     * @return array{
     *     rows:array<int,array<string,string>>,
     *     total:int,
     *     sheet:string,
     *     headers:array<int,string>,
     *     duplicate_codes:array<int,string>
     * }
     */
    public function prepare(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        $sheet = $this->pickSheet($spreadsheet);

        try {
            $matrix = $sheet->toArray(null, true, true, false);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        if ($matrix === []) {
            throw new RuntimeException('File Excel tidak berisi data.');
        }

        [$headerRow, $headers] = $this->detectHeader($matrix);

        $indexes = [];
        foreach ($headers as $index => $label) {
            $label = $this->cleanHeader($label);
            if ($label !== '' && ! isset($indexes[$label])) {
                $indexes[$label] = $index;
            }
        }

        foreach (self::REQUIRED_HEADERS as $required) {
            if (! isset($indexes[$required])) {
                throw new RuntimeException(
                    "Kolom \"{$required}\" tidak ditemukan. Pastikan file adalah export "
                    . "Daftar Pemasok dari Accurate Online."
                );
            }
        }

        $rows = [];
        $counts = [];
        $rowCount = count($matrix);

        for ($i = $headerRow + 1; $i < $rowCount; $i++) {
            $source = $matrix[$i] ?? [];
            $row = [];
            $hasValue = false;

            foreach ($indexes as $label => $index) {
                $value = $source[$index] ?? '';
                $value = is_scalar($value) ? trim((string) $value) : '';
                $row[$label] = $value;

                if ($value !== '') {
                    $hasValue = true;
                }
            }

            if (! $hasValue) {
                continue;
            }

            $code = $row['ID Pemasok'] ?? '';
            $name = $row['Nama'] ?? '';

            // Baris footer/ringkasan tanpa kode dan nama dilewati.
            if ($code === '' && $name === '') {
                continue;
            }

            if ($code !== '') {
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }

            $rows[] = $row;
        }

        $duplicates = [];
        foreach ($counts as $code => $count) {
            if ($count > 1) {
                $duplicates[] = (string) $code;
            }
        }

        return [
            'rows' => $rows,
            'total' => count($rows),
            'sheet' => $sheet->getTitle(),
            'headers' => array_values(array_filter($headers, fn ($h) => $this->cleanHeader($h) !== '')),
            'duplicate_codes' => $duplicates,
        ];
    }

    /**
     * Proses sekumpulan baris Excel (idempotent per kode vendor).
     *
     * @param  array<int,array<string,string>>  $rows
     * @return array{processed:int,created:int,updated:int,unchanged:int,skipped:int,warnings:array<int,string>}
     */
    public function processRows(array $rows, string $sourceType): array
    {
        $stats = [
            'processed' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'warnings' => [],
        ];

        foreach ($rows as $row) {
            $code = trim((string) ($row['ID Pemasok'] ?? ''));
            $payload = $this->mapper->fromExcelRow($row);

            if ($code === '') {
                $this->warn($stats, 'Baris tanpa ID Pemasok dilewati.');
                $stats['processed']++;
                $stats['skipped']++;

                continue;
            }

            if (trim((string) ($payload['supplier_name'] ?? '')) === '') {
                $this->warn($stats, "Vendor {$code}: Nama kosong, dilewati.");
                $stats['processed']++;
                $stats['skipped']++;

                continue;
            }

            if (($payload['tax_number'] ?? null) !== null
                && ! preg_match('/^\d{16}$/', (string) $payload['tax_number'])) {
                $this->warn(
                    $stats,
                    "Vendor {$code}: NPWP '{$payload['tax_number']}' bukan 16 digit."
                );
            }

            $status = $this->writer->save($sourceType, $code, $payload);
            $stats[$status]++;
            $stats['processed']++;
        }

        return $stats;
    }

    /**
     * @param  array<int,array<int,mixed>>  $matrix
     * @return array{0:int,1:array<int,string>}
     */
    private function detectHeader(array $matrix): array
    {
        $limit = min(10, count($matrix));

        for ($i = 0; $i < $limit; $i++) {
            $row = is_array($matrix[$i] ?? null) ? $matrix[$i] : [];
            $labels = array_map(fn ($value) => $this->cleanHeader(is_scalar($value) ? (string) $value : ''), $row);

            if (in_array('ID Pemasok', $labels, true) && in_array('Nama', $labels, true)) {
                return [$i, array_map(fn ($value) => is_scalar($value) ? (string) $value : '', $row)];
            }
        }

        throw new RuntimeException(
            'Header "ID Pemasok" dan "Nama" tidak ditemukan pada 10 baris pertama. '
            . 'Pastikan file adalah export Daftar Pemasok dari Accurate Online.'
        );
    }

    /**
     * @param  \PhpOffice\PhpSpreadsheet\Spreadsheet  $spreadsheet
     */
    private function pickSheet($spreadsheet): Worksheet
    {
        $byName = $spreadsheet->getSheetByName(self::SHEET_NAME);

        return $byName ?? $spreadsheet->getActiveSheet();
    }

    private function cleanHeader(string $label): string
    {
        $label = trim(str_replace(["\u{FEFF}", "\xc2\xa0"], ' ', $label));

        return (string) preg_replace('/\s+/u', ' ', $label);
    }

    /**
     * @param array{warnings:array<int,string>} $stats
     */
    private function warn(array &$stats, string $message): void
    {
        if (count($stats['warnings']) < 20) {
            $stats['warnings'][] = $message;
        }
    }
}
