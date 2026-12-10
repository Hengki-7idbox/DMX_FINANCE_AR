<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\SupplierExcelImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

class SupplierExcelImportController extends Controller
{
    private const TTL_HOURS = 2;

    public function init(Request $request, SupplierExcelImporter $importer): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
            'source_type' => ['required', 'in:internal,external'],
        ]);

        $this->cleanup();

        try {
            $prepared = $importer->prepare($request->file('file')->getRealPath());
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Excel tidak bisa dibaca: ' . $e->getMessage(),
            ], 422);
        }

        if ($prepared['total'] === 0) {
            return response()->json([
                'message' => 'File Excel tidak berisi baris vendor.',
            ], 422);
        }

        $codes = array_values(array_filter(array_column($prepared['rows'], 'ID Pemasok')));
        $tabWarning = $this->tabWarning($codes, $data['source_type']);

        $token = (string) Str::uuid();
        $state = [
            'token' => $token,
            'source_type' => $data['source_type'],
            'file_name' => $request->file('file')->getClientOriginalName(),
            'sheet' => $prepared['sheet'],
            'rows' => $prepared['rows'],
            'total' => $prepared['total'],
            'duplicate_codes' => $prepared['duplicate_codes'],
            'offset' => 0,
            'counts' => ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0],
            'warnings' => [],
            'started_at' => now()->toDateTimeString(),
        ];

        $this->save($token, $state);

        return response()->json([
            'ok' => true,
            'token' => $token,
            'file_name' => $state['file_name'],
            'source_type' => $state['source_type'],
            'sheet' => $state['sheet'],
            'total' => $state['total'],
            'duplicate_codes' => $prepared['duplicate_codes'],
            'tab_warning' => $tabWarning,
        ]);
    }

    public function chunk(Request $request, SupplierExcelImporter $importer): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'offset' => ['required', 'integer', 'min:0'],
        ]);

        $token = $data['token'];
        $state = $this->load($token);

        if ($state === null) {
            return response()->json([
                'message' => 'Sesi import kedaluwarsa. Silakan upload ulang file.',
            ], 422);
        }

        $offset = (int) $data['offset'];
        $slice = array_slice($state['rows'], $offset, SupplierExcelImporter::CHUNK_SIZE);
        $warnings = [];

        if ($slice !== []) {
            try {
                $result = $importer->processRows($slice, $state['source_type']);
            } catch (Throwable $e) {
                return response()->json([
                    'message' => 'Gagal memproses data: ' . $e->getMessage(),
                ], 500);
            }

            $state['counts']['created'] += $result['created'];
            $state['counts']['updated'] += $result['updated'];
            $state['counts']['unchanged'] += $result['unchanged'];
            $state['counts']['skipped'] += $result['skipped'];
            $state['warnings'] = array_slice(
                array_merge($state['warnings'], $result['warnings']),
                0,
                SupplierExcelImporter::MAX_WARNINGS
            );

            $warnings = $result['warnings'];
            $this->save($token, $state);
        }

        $processed = min((int) $state['total'], $offset + count($slice));

        return response()->json([
            'ok' => true,
            'processed' => $processed,
            'total' => (int) $state['total'],
            'counts' => $state['counts'],
            'warnings' => $warnings,
            'done' => $processed >= (int) $state['total'],
        ]);
    }

    public function finish(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
        ]);

        $token = $data['token'];
        $state = $this->load($token);

        if ($state === null) {
            return response()->json([
                'message' => 'Sesi import kedaluwarsa. Silakan upload ulang file.',
            ], 422);
        }

        File::delete($this->path($token));

        return response()->json([
            'ok' => true,
            'file_name' => $state['file_name'],
            'source_type' => $state['source_type'],
            'sheet' => $state['sheet'],
            'total' => (int) $state['total'],
            'counts' => $state['counts'],
            'warnings' => $state['warnings'],
            'duplicate_codes' => $state['duplicate_codes'] ?? [],
        ]);
    }

    /**
     * Bandingkan kode di file dengan data tab terpilih vs tab seberang.
     *
     * @param  array<int,string>  $codes
     */
    private function tabWarning(array $codes, string $sourceType): ?string
    {
        $codes = array_values(array_unique(array_filter($codes)));
        if ($codes === []) {
            return null;
        }

        $otherType = $sourceType === Supplier::SOURCE_INTERNAL
            ? Supplier::SOURCE_EXTERNAL
            : Supplier::SOURCE_INTERNAL;

        $selected = Supplier::where('source_type', $sourceType)
            ->whereIn('supplier_code', $codes)
            ->count();
        $other = Supplier::where('source_type', $otherType)
            ->whereIn('supplier_code', $codes)
            ->count();

        $threshold = max(10, (int) ceil(count($codes) * 0.8));

        if ($other >= $threshold && $other > $selected) {
            return 'Sebagian besar kode di file ini sudah ada di tab '
                . strtoupper($otherType) . ' (' . $other . ' dari ' . count($codes)
                . ' kode). Pastikan tab tujuan (' . strtoupper($sourceType) . ') sudah benar.';
        }

        return null;
    }

    private function directory(): string
    {
        return storage_path('app/imports/supplier-xlsx');
    }

    private function path(string $token): string
    {
        return $this->directory() . DIRECTORY_SEPARATOR . $token . '.json';
    }

    private function load(string $token): ?array
    {
        $path = $this->path($token);
        if (! File::isFile($path)) {
            return null;
        }

        $decoded = json_decode((string) File::get($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    private function save(string $token, array $state): void
    {
        $directory = $this->directory();
        File::ensureDirectoryExists($directory);

        File::put(
            $this->path($token),
            json_encode($state, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
        );
    }

    private function cleanup(): void
    {
        $directory = $this->directory();
        if (! File::isDirectory($directory)) {
            return;
        }

        $threshold = now()->subHours(self::TTL_HOURS)->getTimestamp();

        foreach (File::files($directory) as $file) {
            if ($file->getMTime() < $threshold) {
                File::delete($file->getPathname());
            }
        }
    }
}
