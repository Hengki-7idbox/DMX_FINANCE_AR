<?php

namespace App\Http\Controllers;

use App\Services\SupplierAccurateSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

class SupplierAccurateSyncController extends Controller
{
    private const TTL_HOURS = 2;

    public function init(Request $request, SupplierAccurateSyncService $service): JsonResponse
    {
        $data = $request->validate([
            'source_type' => ['required', 'in:internal,external'],
        ]);

        if ($data['source_type'] !== 'external') {
            return response()->json([
                'message' => 'Sinkron API hanya tersedia untuk tab External. '
                    . 'Gunakan Import Excel/XML untuk tab Internal.',
            ], 422);
        }

        if (! $service->client()->configured()) {
            return response()->json([
                'message' => 'API Token dan Signature Secret Accurate belum diisi di Settings.',
            ], 422);
        }

        $this->cleanup();

        try {
            $prepared = $service->prepare();
        } catch (Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        if ($prepared['total'] === 0) {
            return response()->json([
                'message' => 'Tidak ada vendor yang dikembalikan Accurate.',
            ], 422);
        }

        $token = (string) Str::uuid();
        $state = [
            'token' => $token,
            'source_type' => 'external',
            'items' => $prepared['items'],
            'total' => $prepared['total'],
            'row_count' => $prepared['row_count'],
            'branches' => $prepared['branches'],
            'offset' => 0,
            'counts' => [
                'created' => 0,
                'updated' => 0,
                'unchanged' => 0,
                'skipped' => 0,
                'failed' => 0,
            ],
            'warnings' => [],
            'started_at' => now()->toDateTimeString(),
        ];

        $this->save($token, $state);

        return response()->json([
            'ok' => true,
            'token' => $token,
            'total' => $state['total'],
            'row_count' => $state['row_count'],
            'branches' => $state['branches'],
        ]);
    }

    public function chunk(Request $request, SupplierAccurateSyncService $service): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'offset' => ['required', 'integer', 'min:0'],
        ]);

        $token = $data['token'];
        $state = $this->load($token);

        if ($state === null) {
            return response()->json([
                'message' => 'Sesi sinkron kedaluwarsa. Klik Update dari Accurate lagi.',
            ], 422);
        }

        $offset = (int) $data['offset'];
        $slice = array_slice($state['items'], $offset, SupplierAccurateSyncService::DETAIL_CHUNK);

        $warnings = [];

        if ($slice !== []) {
            try {
                $result = $service->processItems($slice, $state['source_type']);
            } catch (Throwable $e) {
                return response()->json([
                    'message' => 'Gagal menarik detail vendor: ' . $e->getMessage(),
                ], 500);
            }

            foreach (['created', 'updated', 'unchanged', 'skipped', 'failed'] as $key) {
                $state['counts'][$key] += (int) ($result[$key] ?? 0);
            }

            $state['warnings'] = array_slice(
                array_merge($state['warnings'], $result['warnings']),
                0,
                SupplierAccurateSyncService::MAX_WARNINGS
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
                'message' => 'Sesi sinkron kedaluwarsa. Klik Update dari Accurate lagi.',
            ], 422);
        }

        File::delete($this->path($token));

        return response()->json([
            'ok' => true,
            'source_type' => $state['source_type'],
            'total' => (int) $state['total'],
            'row_count' => (int) ($state['row_count'] ?? 0),
            'branches' => $state['branches'] ?? [],
            'counts' => $state['counts'],
            'warnings' => $state['warnings'],
        ]);
    }

    private function directory(): string
    {
        return storage_path('app/imports/supplier-accurate');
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
