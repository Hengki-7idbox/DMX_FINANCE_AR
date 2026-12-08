<?php

namespace App\Imports;

use App\Models\Customer;
use App\Models\MappingCustomer;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

/**
 * Import Mapping Customer.
 *
 * Format utama (2 kolom, baris 1 header):
 *   Kolom A = Kode Internal
 *   Kolom B = Kode External
 * Nama internal/external diambil otomatis dari master customer.
 *
 * Format lama (Mapping Customer.xlsx) tetap didukung: kolom dikenali dari
 * nama header (CustomerID_Internal / CustomerID_External), sehingga posisi
 * kolom tidak harus A/B. Bila header tidak dikenali, dipakai A/B.
 *
 * Aturan:
 *  - kode kosong -> dilewati
 *  - nama dari master customer; bila tidak ada -> nama file; bila tidak ada -> kode
 *  - baris tanpa master tetap dimasukkan dan dicatat sebagai "perlu perhatian"
 *  - duplikat (internal sudah punya external lain di cabang sama) tetap dibuat
 *    dan dihitung sebagai peringatan
 */
class MappingCustomersImport implements ToCollection
{
    private const WARNING_LIMIT = 50;

    private int $created = 0;
    private int $updated = 0;
    private int $skipped = 0;
    private int $duplicates = 0;
    private int $attention = 0;

    /** @var array<int, string> */
    private array $warnings = [];

    public function __construct(private string $defaultBranch = 'JKT')
    {
        $this->defaultBranch = in_array($defaultBranch, ['JKT', 'SBY'], true) ? $defaultBranch : 'JKT';
    }

    public function collection(Collection $rows): void
    {
        $rows = $rows->map(fn ($row) => $this->rowToArray($row))->values();

        $layout = $this->resolveLayout($rows);

        $internalNames = Customer::query()
            ->where('source_type', Customer::SOURCE_INTERNAL)
            ->pluck('customer_name', 'customer_code');

        $externalNames = Customer::query()
            ->where('source_type', Customer::SOURCE_EXTERNAL)
            ->pluck('customer_name', 'customer_code');

        for ($i = $layout['header'] + 1; $i < $rows->count(); $i++) {
            $row = $rows[$i] ?? null;
            if (!is_array($row)) {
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
                    "Internal [{$kodeInternal}] tidak ada di master customer; nama memakai "
                    . ($fileInternal !== '' ? 'nama dari file' : 'kode') . '.'
                );
            }

            if ($masterExternal === null) {
                $needsAttention = true;
                $this->warn(
                    "External [{$kodeExternal}] tidak ada di master customer; nama memakai "
                    . ($fileExternal !== '' ? 'nama dari file' : 'kode') . '.'
                );
            }

            if ($needsAttention) {
                $this->attention++;
            }

            $branch = $layout['branch'] !== null
                ? strtoupper($this->clean($row[$layout['branch']] ?? null))
                : '';

            if (!in_array($branch, ['JKT', 'SBY'], true)) {
                $branch = str_starts_with(strtoupper($kodeExternal), 'SBY') ? 'SBY' : $this->defaultBranch;
            }

            $sourceId = $layout['id'] !== null ? ($row[$layout['id']] ?? null) : null;
            $sourceId = is_numeric($sourceId) ? (int) $sourceId : null;

            $this->upsert([
                'source_id' => $sourceId,
                'branch' => $branch,
                'kode_internal' => $this->limit($kodeInternal, 100),
                'kode_external' => $this->limit($kodeExternal, 100),
                'nama_internal' => $this->limit($namaInternal, 255),
                'nama_external' => $this->limit($namaExternal, 255),
            ]);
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
            if (!is_array($row)) {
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
        if (!is_string($value) && !is_numeric($value)) {
            return '';
        }

        $value = strtolower(trim((string) $value));

        return (string) preg_replace('/\s+/', ' ', $value);
    }

    /**
     * @param array<int, string> $headers
     */
    private function findCodeColumn(array $headers, string $keyword): ?int
    {
        $fallback = null;

        foreach ($headers as $index => $header) {
            if ($header === '' || !str_contains($header, $keyword)) {
                continue;
            }

            // "CustomerName_Internal" bukan kolom kode.
            if (str_contains($header, 'nama') || str_contains($header, 'name')) {
                continue;
            }

            if (str_contains($header, 'kode')
                || str_contains($header, 'code')
                || str_contains($header, 'customerid')
                || str_contains($header, 'customer id')) {
                return $index;
            }

            if ($fallback === null) {
                $fallback = $index;
            }
        }

        return $fallback;
    }

    /**
     * @param array<int, string> $headers
     */
    private function findNameColumn(array $headers, string $keyword): ?int
    {
        foreach ($headers as $index => $header) {
            if ($header === '' || !str_contains($header, $keyword)) {
                continue;
            }

            if (str_contains($header, 'nama') || str_contains($header, 'name')) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, string> $keywords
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

    private function upsert(array $payload): void
    {
        $existing = MappingCustomer::where('branch', $payload['branch'])
            ->where('kode_internal', $payload['kode_internal'])
            ->where('kode_external', $payload['kode_external'])
            ->first();

        if ($existing) {
            $existing->fill($payload);
            $existing->save();
            $this->updated++;

            return;
        }

        // Satu kode internal sebaiknya hanya punya satu pasangan per cabang.
        if (MappingCustomer::where('branch', $payload['branch'])
            ->where('kode_internal', $payload['kode_internal'])
            ->exists()) {
            $this->duplicates++;
        }

        MappingCustomer::create($payload);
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
        } elseif (!is_array($row)) {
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

        if (!is_string($value)) {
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
