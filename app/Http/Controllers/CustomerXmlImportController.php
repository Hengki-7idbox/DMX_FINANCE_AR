<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\CustomerXmlImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

class CustomerXmlImportController extends Controller
{
    /**
     * File sementara import dihapus otomatis setelah 2 jam.
     */
    private const TTL_HOURS = 2;

    public function init(Request $request, CustomerXmlImporter $importer): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'source_type' => ['required', 'in:internal,external'],
        ]);

        $upload = $request->file('file');
        $extension = strtolower((string) $upload->getClientOriginalExtension());

        if ($extension !== 'xml') {
            return response()->json([
                'message' => 'File harus berformat .xml (hasil export customer dari Accurate).',
            ], 422);
        }

        $this->cleanup();

        try {
            $meta = $importer->inspect($upload->getRealPath());
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'XML tidak bisa dibaca: ' . $e->getMessage(),
            ], 422);
        }

        if ($meta['total'] === 0) {
            return response()->json([
                'message' => 'Tidak ada elemen <CUSTOMER> di dalam file XML.',
            ], 422);
        }

        $token = (string) Str::uuid();
        $directory = $this->directory();
        File::ensureDirectoryExists($directory);
        $upload->move($directory, $token . '.xml');

        $state = [
            'token' => $token,
            'source_type' => $data['source_type'],
            'file_name' => $upload->getClientOriginalName(),
            'total' => $meta['total'],
            'branch_code' => $meta['branch_code'],
            'exim_id' => $meta['exim_id'],
            'duplicate_codes' => $meta['duplicate_codes'],
            'offset' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'warnings' => [],
            'started_at' => now()->toDateTimeString(),
        ];

        File::put($this->statePath($token), json_encode($state, JSON_UNESCAPED_UNICODE));

        return response()->json([
            'ok' => true,
            'token' => $token,
            'file_name' => $state['file_name'],
            'source_type' => $state['source_type'],
            'total' => $state['total'],
            'branch_code' => $state['branch_code'],
            'branch_warning' => $this->branchWarning($state['source_type'], $state['branch_code']),
        ]);
    }

    public function chunk(Request $request, CustomerXmlImporter $importer): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
        ]);

        $state = $this->state($data['token']);
        if ($state === null) {
            return response()->json([
                'message' => 'Sesi import tidak ditemukan atau sudah kedaluwarsa. Ulangi upload.',
            ], 404);
        }

        if ($state['offset'] >= $state['total']) {
            return response()->json([
                'ok' => true,
                'total' => $state['total'],
                'offset' => $state['offset'],
                'done' => true,
                'counts' => $this->counts($state),
                'warnings' => $state['warnings'],
            ]);
        }

        try {
            $result = $importer->process(
                $this->xmlPath($data['token']),
                $state['source_type'],
                (int) $state['offset'],
                CustomerXmlImporter::CHUNK_SIZE
            );
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Gagal memproses data: ' . $e->getMessage(),
            ], 500);
        }

        $state['offset'] = (int) $state['offset'] + (int) $result['processed'];
        $state['created'] += (int) $result['created'];
        $state['updated'] += (int) $result['updated'];
        $state['unchanged'] += (int) $result['unchanged'];
        $state['skipped'] += (int) $result['skipped'];
        $state['warnings'] = array_slice(
            array_merge($state['warnings'], $result['warnings']),
            0,
            CustomerXmlImporter::MAX_WARNINGS
        );

        File::put($this->statePath($data['token']), json_encode($state, JSON_UNESCAPED_UNICODE));

        return response()->json([
            'ok' => true,
            'total' => $state['total'],
            'offset' => $state['offset'],
            'done' => $state['offset'] >= $state['total'],
            'counts' => $this->counts($state),
            'warnings' => $result['warnings'],
        ]);
    }

    public function finish(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
        ]);

        $state = $this->state($data['token']);

        $this->forget($data['token']);

        if ($state === null) {
            return response()->json([
                'message' => 'Sesi import tidak ditemukan atau sudah selesai.',
            ], 404);
        }

        return response()->json([
            'ok' => true,
            'file_name' => $state['file_name'],
            'source_type' => $state['source_type'],
            'total' => $state['total'],
            'counts' => $this->counts($state),
            'warnings' => $state['warnings'],
            'duplicate_codes' => $state['duplicate_codes'] ?? [],
        ]);
    }

    /**
     * @return array{created:int,updated:int,unchanged:int,skipped:int}
     */
    private function counts(array $state): array
    {
        return [
            'created' => (int) $state['created'],
            'updated' => (int) $state['updated'],
            'unchanged' => (int) $state['unchanged'],
            'skipped' => (int) $state['skipped'],
        ];
    }

    private function branchWarning(string $sourceType, string $branchCode): ?string
    {
        $settingKey = $sourceType === 'internal' ? 'branch_code_internal' : 'branch_code_external';
        $expected = trim((string) Setting::get($settingKey, ''));

        if ($branchCode === '' || $expected === '' || $branchCode === $expected) {
            return null;
        }

        return 'BranchCode file (' . $branchCode . ') berbeda dengan cabang '
            . strtoupper($sourceType) . ' (' . $expected . '). '
            . 'Pastikan file memang untuk tab ini.';
    }

    private function state(string $token): ?array
    {
        $path = $this->statePath($token);
        if (!File::isFile($path)) {
            return null;
        }

        $state = json_decode((string) File::get($path), true);

        return is_array($state) ? $state : null;
    }

    private function forget(string $token): void
    {
        File::delete([$this->xmlPath($token), $this->statePath($token)]);
    }

    private function directory(): string
    {
        return storage_path('app/imports/customer-xml');
    }

    private function xmlPath(string $token): string
    {
        return $this->directory() . DIRECTORY_SEPARATOR . $token . '.xml';
    }

    private function statePath(string $token): string
    {
        return $this->directory() . DIRECTORY_SEPARATOR . $token . '.json';
    }

    private function cleanup(): void
    {
        $directory = $this->directory();
        if (!File::isDirectory($directory)) {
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
