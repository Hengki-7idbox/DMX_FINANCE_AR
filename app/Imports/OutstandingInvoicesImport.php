<?php

namespace App\Imports;

use App\Models\OutstandingInvoice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;

/**
 * Import Outstanding Invoices (export Accurate "Outstanding Invoices", .xls).
 *
 * Baris header memuat "Customer No." (biasanya baris ke-6); kolom data sparse
 * dengan pola +2 dari kolom "Customer No.":
 *   c+0 Customer No.   c+2 Customer Name   c+4 Customer Suspended  c+6 Terms Net Days
 *   c+8 Invoice No.    c+10 Invoice Date   c+12 Due Date           c+14 Invoice Amount
 *   c+16 Prime Owing   c+18 Tax Owing      c+20 Age fr Due        c+22 Customer Credit Limit
 *
 * Angka format Eropa ("399996,00"); tanggal "06 Oct 2026"; Age "3536 Day" → integer hari.
 * Upsert pada invoice_no (re-upload = update baris nomor invoice sama, bukan append).
 */
class OutstandingInvoicesImport implements ToCollection, WithChunkReading
{
    private int $created = 0;
    private int $updated = 0;
    private int $skipped = 0;
    private bool $headerFound = false;
    private ?int $colBase = null;

    /** @var array<string,int|null> kolom importer => index kolom (null = pakai offset lama) */
    private array $columns = [];

    /** @var array<int,string> invoice_no yang ADA di file import */
    private array $presentNos = [];

    public function chunkSize(): int
    {
        return 2000;
    }

    public function collection(Collection $rows): void
    {
        if (! $this->headerFound) {
            try {
                $prepared = $this->prepareRows($rows->all());
            } catch (\RuntimeException $e) {
                $this->skipped += $rows->count();

                return;
            }

            $slice = array_slice($prepared['rows'], $prepared['start']);
        } else {
            $slice = $rows->map(fn ($row) => $this->rowToArray($row))->values()->all();
        }

        $result = $this->importSlice($slice);

        $this->created += $result['created'];
        $this->updated += $result['updated'];
        $this->skipped += $result['skipped'];
        array_push($this->presentNos, ...$result['present']);
    }

    /**
     * Siapkan baris mentah menjadi data siap-import + posisi baris data pertama.
     *
     * @param  array<int,mixed>  $rawRows
     * @return array{rows:array<int,array<int,mixed>>,start:int}
     */
    public function prepareRows(array $rawRows): array
    {
        $rows = array_map(fn ($row) => $this->rowToArray($row), $rawRows);

        $header = $this->detectHeader(collect($rows));
        if ($header === null) {
            throw new \RuntimeException('Header "Customer No." tidak ditemukan. Pastikan file export Outstanding Invoices dari Accurate.');
        }

        $this->headerFound = true;
        $this->colBase = $header['col'];

        return ['rows' => array_values($rows), 'start' => $header['row'] + 1];
    }

    /**
     * Pakai kembali kolom hasil prepareRows pada request berikutnya.
     *
     * @param  array<string,int|null>  $columns
     */
    public function useColumns(array $columns, ?int $colBase = null): void
    {
        $this->columns = $columns;
        $this->colBase = $colBase;
        $this->headerFound = true;
    }

    /** @return array<string,int|null> */
    public function columns(): array
    {
        return $this->columns;
    }

    public function colBase(): ?int
    {
        return $this->colBase;
    }

    /**
     * Proses sekumpulan baris data (tanpa header). Idempoten per invoice_no.
     *
     * @param  array<int,array<int,mixed>>  $rows
     * @return array{created:int,updated:int,skipped:int,present:array<int,string>}
     */
    public function importSlice(array $rows): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $present = [];

        foreach ($rows as $i => $row) {
            if (! is_array($row)) {
                $skipped++;
                continue;
            }

            $invoiceNo = $this->invoiceNumber($row);
            $customerNo = $this->decodeLegacyText($this->clean($this->cell($row, 'customer_no', 0)));

            if ($invoiceNo === '') {
                $skipped++;
                continue;
            }

            if ($this->isFooter($row)) {
                $skipped++;
                continue;
            }

            try {
                $data = [
                    'customer_no' => $this->limit($customerNo, 50),
                    'customer_name' => $this->limit($this->decodeLegacyText($this->clean($this->cell($row, 'customer_name', 2))), 255),
                    'customer_suspended' => $this->limit($this->clean($this->cell($row, 'customer_suspended', 4)), 50),
                    'terms_net_days' => $this->parseInt($this->cell($row, 'terms_net_days', 6)),
                    'invoice_date' => $this->parseDate($this->cell($row, 'invoice_date', 10)),
                    'due_date' => $this->parseDate($this->cell($row, 'due_date', 12)),
                    'invoice_amount' => $this->parseAmount($this->cell($row, 'invoice_amount', 14)),
                    'prime_owing' => $this->parseAmount($this->cell($row, 'prime_owing', 16)),
                    'tax_owing' => $this->parseAmount($this->cell($row, 'tax_owing', 18)),
                    'age_from_due' => $this->parseAge($this->cell($row, 'age_from_due', 20)),
                    'credit_limit' => $this->parseAmount($this->cell($row, 'credit_limit', 22)),
                ];

                $model = OutstandingInvoice::updateOrCreate(
                    ['invoice_no' => $invoiceNo],
                    $data
                );

                $model->wasRecentlyCreated ? $created++ : $updated++;
                $present[] = $model->invoice_no;
            } catch (\Illuminate\Database\QueryException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $skipped++;
                Log::warning('OutstandingInvoicesImport: baris dilewati', [
                    'invoice_no' => $invoiceNo,
                    'row' => $i,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return compact('created', 'updated', 'skipped', 'present');
    }

    /** Nomor invoice dari satu baris data (dipakai juga saat finish import bertahap). */
    public function invoiceNumber(array $row): string
    {
        return $this->limit($this->clean($this->cell($row, 'invoice_no', 8)), 50);
    }

    private function col(int $offset): int
    {
        return ($this->colBase ?? 0) + $offset;
    }

    /**
     * @return array{row:int,col:int}|null
     */
    private function detectHeader(Collection $rows): ?array
    {
        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $normalized = [];
            foreach ($row as $col => $cell) {
                $label = $this->normalizeHeader($cell);
                if ($label !== '' && ! array_key_exists($label, $normalized)) {
                    $normalized[$label] = (int) $col;
                }
            }

            if (! isset($normalized['customer no'])) {
                continue;
            }

            $this->columns = $this->resolveColumns($normalized);

            return ['row' => $index, 'col' => $normalized['customer no']];
        }

        return null;
    }

    private function normalizeHeader(mixed $cell): string
    {
        if (is_object($cell) && method_exists($cell, 'getPlainText')) {
            $cell = $cell->getPlainText();
        }

        $value = strtolower(trim((string) $cell));
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return rtrim($value, " .:\t\n\r");
    }

    /**
     * Petakan header yang dikenal ke index kolomnya. Kolom yang tidak ada di
     * header akan memakai offset lama (export Accurate yang renggang).
     *
     * @param  array<string,int>  $normalized
     * @return array<string,int|null>
     */
    private function resolveColumns(array $normalized): array
    {
        $aliases = [
            'customer_no' => ['customer no', 'customer code', 'kode customer'],
            'customer_name' => ['customer name', 'nama customer', 'nama pelanggan'],
            'customer_suspended' => ['customer suspended', 'suspended', 'status'],
            'terms_net_days' => ['terms net days', 'terms', 'termin'],
            'invoice_no' => ['invoice no', 'no invoice', 'invoice number'],
            'invoice_date' => ['invoice date', 'tanggal invoice'],
            'due_date' => ['due date', 'tanggal jatuh tempo'],
            'invoice_amount' => ['invoice amount', 'nilai invoice'],
            'prime_owing' => ['prime owing', 'sisa pokok'],
            'tax_owing' => ['tax owing', 'sisa ppn'],
            'age_from_due' => ['age fr due', 'age from due', 'umur'],
            'credit_limit' => ['customer credit limit', 'credit limit', 'limit kredit'],
        ];

        $resolved = [];
        foreach ($aliases as $key => $names) {
            $resolved[$key] = null;
            foreach ($names as $name) {
                if (isset($normalized[$name])) {
                    $resolved[$key] = $normalized[$name];
                    break;
                }
            }
        }

        return $resolved;
    }

    /** Ambil nilai sel berdasarkan nama kolom; fallback ke offset lama. */
    private function cell(array $row, string $key, int $legacyOffset): mixed
    {
        $col = $this->columns[$key] ?? null;

        return $col !== null
            ? ($row[$col] ?? null)
            : ($row[$this->col($legacyOffset)] ?? null);
    }

    private function isFooter(array $row): bool
    {
        foreach ($row as $cell) {
            $v = strtolower(trim((string) $cell));
            if ($v === '') {
                continue;
            }
            if (str_contains($v, 'accurate accounting')
                || str_starts_with($v, 'printed on')
                || str_starts_with($v, 'page ')) {
                return true;
            }
        }

        return false;
    }

    private function rowToArray(mixed $row): array
    {
        if ($row instanceof Collection) {
            $row = $row->all();
        } elseif (is_object($row) && method_exists($row, 'toArray')) {
            $row = $row->toArray();
        } elseif (! is_array($row)) {
            return [];
        }

        return array_values(array_map(function ($cell) {
            if ($cell === null) {
                return null;
            }

            if (is_object($cell)) {
                if (method_exists($cell, 'getPlainText')) {
                    return $cell->getPlainText();
                }

                if (method_exists($cell, '__toString')) {
                    return (string) $cell;
                }

                return null;
            }

            return $cell;
        }, $row));
    }

    private function clean(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_numeric($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return '';
        }

        return trim($value);
    }

    private function limit(string $value, int $max): string
    {
        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }

    /**
     * Perbaiki teks warisan export Accurate lama yang menyimpan nama China
     * sebagai byte GBK di dalam string Latin-1 (mis. "ÑÅ¼Ó´ï¸»" -> "雅加达富鲁玉").
     * Hanya diterapkan bila hasil decode valid dan mengandung karakter Han.
     */
    private function decodeLegacyText(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        if (! preg_match('/[^\x20-\x7E]/', $value)) {
            return $value;
        }

        $raw = @mb_convert_encoding($value, 'ISO-8859-1', 'UTF-8');

        if (! is_string($raw) || $raw === '' || $raw === $value) {
            return $value;
        }

        $decoded = @mb_convert_encoding($raw, 'UTF-8', 'GBK');

        if (! is_string($decoded) || $decoded === '' || ! mb_check_encoding($decoded, 'UTF-8')) {
            return $value;
        }

        if (! preg_match('/\p{Han}/u', $decoded)) {
            return $value;
        }

        // Pastikan decode bisa dikembalikan ke byte asal (tidak ada substitusi karakter).
        if (@mb_convert_encoding($decoded, 'GBK', 'UTF-8') !== $raw) {
            return $value;
        }

        return $decoded;
    }

    private function parseInt(mixed $value): ?int
    {
        $raw = $this->clean($value);
        if ($raw === '') {
            return null;
        }

        return preg_match('/-?\d+/', $raw, $m) ? (int) $m[0] : null;
    }

    private function parseAge(mixed $value): ?int
    {
        return $this->parseInt($value);
    }

    private function parseDate(mixed $value): ?string
    {
        $raw = $this->clean($value);
        if ($raw === '') {
            return null;
        }

        foreach (['d M Y', 'd M y'] as $format) {
            $parsed = \DateTime::createFromFormat($format, $raw);
            if ($parsed !== false) {
                return $parsed->format('Y-m-d');
            }
        }

        $ts = strtotime($raw);

        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    private function parseAmount(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        if (! is_string($value)) {
            return 0.0;
        }

        $s = str_replace([' ', "\xc2\xa0"], '', trim($value));

        if (str_contains($s, ',') && str_contains($s, '.')) {
            if (strrpos($s, ',') > strrpos($s, '.')) {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } else {
                $s = str_replace(',', '', $s);
            }
        } elseif (str_contains($s, ',')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        }

        return is_numeric($s) ? (float) $s : 0.0;
    }

    public function getCreatedCount(): int
    {
        return $this->created;
    }

    public function getUpdatedCount(): int
    {
        return $this->updated;
    }

    public function getSkippedCount(): int
    {
        return $this->skipped;
    }

    /**
     * @return array<int,string>
     */
    public function getPresentInvoiceNos(): array
    {
        return array_values(array_unique($this->presentNos));
    }
}
