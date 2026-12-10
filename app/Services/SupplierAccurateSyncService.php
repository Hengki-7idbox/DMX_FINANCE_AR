<?php

namespace App\Services;

use RuntimeException;

/**
 * Tarik master vendor langsung dari Accurate Online (modul vendor).
 *
 * Dipakai tombol "Update dari Accurate" pada tab Supplier External.
 * Daftar diambil bertahap (100/halaman), lalu detail per vendor
 * (dibutuhkan karena list.do tidak memuat kode, mata uang, termin, NPWP).
 */
class SupplierAccurateSyncService
{
    public const PAGE_SIZE = 100;
    public const DETAIL_CHUNK = 20;
    public const MAX_WARNINGS = 100;

    private AccurateApiClient $client;

    private SupplierPayloadMapper $mapper;

    private SupplierWriter $writer;

    public function __construct(
        ?AccurateApiClient $client = null,
        ?SupplierPayloadMapper $mapper = null,
        ?SupplierWriter $writer = null
    ) {
        $this->client = $client ?? new AccurateApiClient();
        $this->mapper = $mapper ?? new SupplierPayloadMapper();
        $this->writer = $writer ?? new SupplierWriter();
    }

    public function client(): AccurateApiClient
    {
        return $this->client;
    }

    /**
     * Ambil seluruh ID vendor dari Accurate (6 halaman untuk 535 vendor).
     *
     * @return array{items:array<int,array{id:int,name:string,branch:?string}>,total:int,row_count:int,branches:array<int,string>}
     */
    public function prepare(): array
    {
        if (! $this->client->configured()) {
            throw new RuntimeException(
                'API Token dan Signature Secret Accurate belum diisi di Settings.'
            );
        }

        $page = 1;
        $pageCount = 1;
        $rowCount = 0;
        $items = [];
        $branches = [];

        do {
            $result = $this->client->get('/accurate/api/vendor/list.do', [
                'sp.pageSize' => self::PAGE_SIZE,
                'sp.page' => $page,
                'fields' => 'id,name,vendorBranchName',
            ]);

            if (! ($result['ok'] ?? false)) {
                throw new RuntimeException(
                    (string) ($result['message'] ?? 'Gagal mengambil daftar vendor dari Accurate.')
                );
            }

            $sp = is_array($result['body']['sp'] ?? null) ? $result['body']['sp'] : [];
            $pageCount = max(1, (int) ($sp['pageCount'] ?? 1));
            $rowCount = (int) ($sp['rowCount'] ?? $rowCount);

            foreach (($result['body']['d'] ?? []) as $row) {
                if (! is_array($row) || empty($row['id'])) {
                    continue;
                }

                $id = (int) $row['id'];
                $branch = trim((string) ($row['vendorBranchName'] ?? ''));

                $items[$id] = [
                    'id' => $id,
                    'name' => trim((string) ($row['name'] ?? '')),
                    'branch' => $branch !== '' ? $branch : null,
                ];

                if ($branch !== '') {
                    $branches[$branch] = true;
                }
            }

            $page++;
        } while ($page <= $pageCount);

        return [
            'items' => array_values($items),
            'total' => count($items),
            'row_count' => $rowCount,
            'branches' => array_keys($branches),
        ];
    }

    /**
     * Tarik detail + simpan untuk sekumpulan vendor.
     *
     * @param  array<int,array{id:int,name?:string,branch?:?string}>  $items
     * @return array{processed:int,created:int,updated:int,unchanged:int,skipped:int,failed:int,warnings:array<int,string>}
     */
    public function processItems(array $items, string $sourceType): array
    {
        $stats = [
            'processed' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'warnings' => [],
        ];

        if ($items === []) {
            return $stats;
        }

        $requests = [];
        foreach ($items as $item) {
            $requests[] = [
                'path' => '/accurate/api/vendor/detail.do',
                'query' => ['id' => (int) $item['id']],
            ];
        }

        $results = $this->client->getMany($requests, 8);

        foreach ($results as $index => $result) {
            $stats['processed']++;
            $item = $items[$index] ?? [];
            $id = (int) ($item['id'] ?? 0);

            // Batas 8 request/detik: ulangi sekali setelah jeda.
            if (! ($result['ok'] ?? false) && (int) ($result['status'] ?? 0) === 429) {
                usleep(400000);
                $result = $this->client->get('/accurate/api/vendor/detail.do', ['id' => $id]);
            }

            if (! ($result['ok'] ?? false)) {
                $stats['failed']++;
                $this->warn(
                    $stats,
                    'Vendor id ' . $id . ' gagal: ' . ($result['message'] ?? 'respons tidak dikenal')
                );

                continue;
            }

            $detail = $result['body']['d'] ?? null;
            if (! is_array($detail)) {
                $stats['failed']++;
                $this->warn($stats, 'Vendor id ' . $id . ' tidak mengembalikan detail.');
                continue;
            }

            $code = trim((string) ($detail['vendorNo'] ?? ''));
            $payload = $this->mapper->fromAccurateDetail($detail);

            if ($code === '' || trim((string) ($payload['supplier_name'] ?? '')) === '') {
                $stats['skipped']++;
                $this->warn($stats, 'Vendor id ' . $id . ': kode/nama kosong, dilewati.');
                continue;
            }

            $status = $this->writer->save($sourceType, $code, $payload);
            $stats[$status]++;
        }

        return $stats;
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
