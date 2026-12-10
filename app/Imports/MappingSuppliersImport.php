<?php

namespace App\Imports;

use App\Models\MappingSupplier;
use App\Models\Supplier;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

/**
 * Import Mapping Supplier / Vendor.
 *
 * Format utama (2 kolom, baris 1 header):
 *   Kolom A = Kode Internal
 *   Kolom B = Kode External
 * Nama internal/external diambil otomatis dari master supplier.
 *
 * Format lama tetap didukung: kolom dikenali dari nama header
 * (Kode/VendorID/SupplierID Internal & External), sehingga posisi kolom
 * tidak harus A/B. Bila header tidak dikenali, dipakai A/B.
 *
 * Aturan:
 *  - kode kosong -> dilewati
 *  - nama dari master supplier; bila tidak ada -> nama file; bila tidak ada -> kode
 *  - baris tanpa master tetap dimasukkan dan dicatat sebagai "perlu perhatian"
 *  - satu kode internal hanya punya satu mapping (upsert by kode_internal)
 *  - satu kode external dipakai lebih dari satu internal -> dihitung sebagai duplikat
 */
class MappingSuppliersImport implements ToCollection
{
    private const WARNING_LIMIT = 50;

    private int $created = 0;
    private int $updated = 0;
    private int $skipped = 0;
    private int $duplicates = 0;
    private int $attention = 0;

    /** @var array<int, string> */
    private array $warnings = [];

    /** @var array<string, string> kode external => kode internal pertama di file */
    private array $seenExternal = [];

    public function __construct(private string $defaultBranch = MappingSupplier::DEFAULT_BRANCH)
    {
        $this->defaultBranch = in_array($defaultBranch, ['ALL', 'JKT', 'SBY'], true)
            ? $defaultBranch
            : MappingSupplier::DEFAULT_BRANCH;
    }

    public function collection(Collection $rows): void
    {
        $rows = $rows->map(fn ($row) => $this->rowToArray($row))->values();

        $layout = $this->resolveLayout($rows);

        $internalNames = Supplier::query()
            ->where('source_type', Supplier::SOURCE_INTERNAL)
            ->pluck('supplier_name', 'supplier_code');

        $externalNames = Supplier::query()
            ->where('source_type', Supplier::SOURCE_EXTERNAL)
            ->pluck('supplier_name', 'supplier_code');

        for ($i = $layout['header'] + 1; $i < $rows->count(); $i++) {
            $row = $rows[$i] ?? null;
            if (! is_array($row)) {
                continue;
            }

            $kodeInternal = $this->clean($row[$layout['internal']] ?? null);
            $kodeExternal = $this->clean($row[$layout['external']] ?? null);

            if ($kodeInternal === '' || $kodeExternal === '') {
                $this->skipped++;
                continue;
            }

            $fileInternal = $layout['name_internal'] !== null
                ? $this->clean($row[$layout['name_internal']] ?? null)
                : '';
            $fileExternal = $layout['name_external'] !== null
                ? $this->clean($row[$layout['name_external']] ?? null)
                : '';

            $masterInternal = $internalNames[$kodeInternal] ?? null;
            $masterExternal = $externalNames[$kodeExternal] ?? null;

            $namaInternal = (string) ($masterInternal ?: ($fileInternal !== '' ? $fileInternal : $kodeInternal));
            $namaExternal = (string) ($masterExternal ?: ($fileExternal !== '' ? $fileExternal : $kodeExternal));

            $needsAttention = false;

            if ($masterInternal === null) {
                $needsAttention = true;
                $this->warn(
                    "Internal [{$kodeInternal}] tidak ada di master supplier; nama memakai "
                    . ($fileInternal !== '' ? 'nama dari file' : 'kode') . '.'
                );
            }

            if ($masterExternal === null) {
                $needsAttention = true;
                $this->warn(
                    "External [{$kodeExternal}] tidak ada di master supplier; nama memakai "
                    . ($fileExternal !== '' ? 'nama dari file' : 'kode') . '.'
                );
            }

            if ($needsAttention) {
                $this->attention++;
            }

            $branch = $layout['branch'] !== null
                ? strtoupper($this->clean($row[$layout['branch']] ?? null))
                : '';

            if (! in_array($branch, ['ALL', 'JKT', 'SBY'], true)) {
                $branch = $this->defaultBranch;
            }

            $sourceId = $layout['id'] !== null ? ($row[$layout['id']] ?? null) : null;
            $sourceId = is_numeric($sourceId) ? (int) $sourceId : null;

            $payload = [
                'source_id' => $sourceId,
                'branch' => $branch,
                'kode_internal' => $this->limit($kodeInternal, 100),
                'kode_external' => $this->limit($kodeExternal, 100),
                'nama_internal' => $this->limit($namaInternal, 255),
                'nama_external' => $this->limit($namaExternal, 255),
            ];

            if ($this->isDuplicateExternal($payload)) {
                $this->duplicates++;
                $this->warn(
                    "External [{$kodeExternal}] dipakai lebih dari satu kode internal "
                    . "(termasuk {$kodeInternal}). Periksa mapping agar tidak salah vendor."
                );
            }

            $this->upsert($payload);
        }
    }

    /**
     * Tentukan baris header dan indeks kolom yang dipakai.
     *
     * @return array{header:int, internal:int, external:int, name_internal:?int, name_external:?int, branch:?int, id:?int}
     */
    private function resolveLayout(Collection $rows): array
    {
        $fallback = [
            'header' => -1,
            'internal' => 0,
            'external' => 1,
            'name_internal' => null,
            'name_external' => null,
            'branch' => null,
            'id' => null,
        ];

        $scan = min($rows->count(), 10);

        for ($i = 0; $i < $scan; $i++) {
            $row = $rows[$i] ?? null;
            if (! is_array($row)) {
                continue;
            }

            $headers = array_map(fn ($cell) => $this->normalizeHeader($cell), $row);

            $internal = $this->findCodeColumn($headers, 'internal');
            $external = $this->findCodeColumn($headers, 'external');

            if ($internal === null || $external === null) {
                continue;
            }

            return [
                'header' => $i,
                'internal' => $internal,
                'external' => $external,
                'name_internal' => $this->findNameColumn($headers, 'internal'),
                'name_external' => $this->findNameColumn($headers, 'external'),
                'branch' => $this->findKeywordColumn($headers, ['cabang', 'branch']),
                'id' => $this->findKeywordColumn($headers, ['id', 'no', 'no.']),
            ];
        }

        return $fallback;
    }

    private function normalizeHeader(mixed $value): string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return '';
        }

        $value = strtolower(trim((string) $value));

        return (string) preg_replace('/\s+/', ' ', $value);
    }

    /**
     * @param  array<int, string>  $headers
     */
    private function findCodeColumn(array $headers, string $keyword): ?int
    {
        $fallback = null;

        foreach ($headers as $index => $header) {
            if ($header === '' || ! str_contains($header, $keyword)) {
                continue;
            }

            // "Nama Internal" bukan kolom kode.
            if (str_contains($header, 'nama') || str_contains($header, 'name')) {
                continue;
            }

            if (str_contains($header, 'kode')
                || str_contains($header, 'code')
                || str_contains($header, 'vendorid')
                || str_contains($header, 'vendor id')
                || str_contains($header, 'supplierid')
                || str_contains($header, 'supplier id')) {
                return $index;
            }

            if ($fallback === null) {
                $fallback = $index;
            }
        }

        return $fallback;
    }

    /**
     * @param  array<int, string>  $headers
     */
    private function findNameColumn(array $headers, string $keyword): ?int
    {
        foreach ($headers as $index => $header) {
            if ($header === '' || ! str_contains($header, $keyword)) {
                continue;
            }

            if (str_contains($header, 'nama') || str_contains($header, 'name')) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, string>  $keywords
     */
    private function findKeywordColumn(array $headers, array $keywords): ?int
    {
        foreach ($headers as $index => $header) {
            foreach ($keywords as $keyword) {
                if ($header === $keyword) {
                    return $index;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isDuplicateExternal(array $payload): bool
    {
        $external = (string) $payload['kode_external'];
        $internal = (string) $payload['kode_internal'];

        if (isset($this->seenExternal[$external]) && $this->seenExternal[$external] !== $internal) {
            return true;
        }

        $this->seenExternal[$external] = $internal;

        return MappingSupplier::query()
            ->where('kode_external', $external)
            ->where('kode_internal', '!=', $internal)
            ->exists();
    }

    private function upsert(array $payload): void
    {
        $existing = MappingSupplier::where('kode_internal', $payload['kode_internal'])->first();

        if ($existing) {
            $existing->fill($payload);
            $existing->save();
            $this->updated++;

            return;
        }

        MappingSupplier::create($payload);
        $this->created++;
    }

    private function warn(string $message): void
    {
        if (count($this->warnings) < self::WARNING_LIMIT) {
            $this->warnings[] = $message;
        }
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

    public function getDuplicateCount(): int
    {
        return $this->duplicates;
    }

    public function getAttentionCount(): int
    {
        return $this->attention;
    }

    /**
     * @return array<int, string>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }
}
