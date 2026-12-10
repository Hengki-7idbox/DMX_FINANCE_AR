<?php

namespace App\Services;

use RuntimeException;
use SimpleXMLElement;

class SupplierXmlImporter
{
    public const CHUNK_SIZE = 50;
    public const MAX_WARNINGS = 100;

    private SupplierPayloadMapper $mapper;

    private SupplierWriter $writer;

    public function __construct(?SupplierPayloadMapper $mapper = null, ?SupplierWriter $writer = null)
    {
        $this->mapper = $mapper ?? new SupplierPayloadMapper();
        $this->writer = $writer ?? new SupplierWriter();
    }

    /**
     * Baca metadata XML tanpa menulis data.
     *
     * @return array{total:int,branch_code:string,exim_id:string,duplicate_codes:array<int,string>}
     */
    public function inspect(string $path): array
    {
        $xml = $this->loadXml($path);
        $nodes = $xml->xpath('//VENDOR') ?: [];

        $counts = [];
        foreach ($nodes as $node) {
            $code = trim((string) $node->PERSONNO);
            if ($code === '') {
                continue;
            }

            $counts[$code] = ($counts[$code] ?? 0) + 1;
        }

        $duplicates = [];
        foreach ($counts as $code => $count) {
            if ($count > 1) {
                $duplicates[] = (string) $code;
            }
        }

        return [
            'total' => count($nodes),
            'branch_code' => trim((string) ($xml['BranchCode'] ?? '')),
            'exim_id' => trim((string) ($xml['EximID'] ?? '')),
            'duplicate_codes' => $duplicates,
        ];
    }

    /**
     * Proses sebagian node VENDOR (offset + limit), lalu simpan.
     *
     * @return array{offset:int,total:int,processed:int,created:int,updated:int,unchanged:int,skipped:int,warnings:array<int,string>,done:bool}
     */
    public function process(string $path, string $sourceType, int $offset, int $limit = self::CHUNK_SIZE): array
    {
        $nodes = $this->loadXml($path)->xpath('//VENDOR') ?: [];
        $total = count($nodes);

        $offset = max(0, $offset);
        $limit = max(1, min(200, $limit));

        $stats = [
            'offset' => $offset,
            'total' => $total,
            'processed' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'warnings' => [],
        ];

        $slice = array_slice($nodes, $offset, $limit);
        if ($slice === []) {
            $stats['done'] = true;

            return $stats;
        }

        foreach ($slice as $node) {
            $code = trim((string) $node->PERSONNO);
            $payload = $this->mapper->fromXml($node);

            if ($code === '') {
                $this->warn($stats, 'Baris tanpa PERSONNO dilewati.');
                $stats['processed']++;
                $stats['skipped']++;

                continue;
            }

            if (trim((string) ($payload['supplier_name'] ?? '')) === '') {
                $this->warn($stats, "Vendor {$code}: NAME kosong, dilewati.");
                $stats['processed']++;
                $stats['skipped']++;

                continue;
            }

            if (($payload['tax_number'] ?? null) !== null
                && ! preg_match('/^\d{16}$/', (string) $payload['tax_number'])) {
                $this->warn(
                    $stats,
                    "Vendor {$code}: NPWP/NIK '{$payload['tax_number']}' bukan 16 digit."
                );
            }

            $status = $this->writer->save($sourceType, $code, $payload);
            $stats[$status]++;
            $stats['processed']++;
        }

        $stats['done'] = ($offset + $stats['processed']) >= $total;

        return $stats;
    }

    /**
     * @param array{offset:int,total:int,processed:int,created:int,updated:int,unchanged:int,skipped:int,warnings:array<int,string>,done?:bool} $stats
     */
    private function warn(array &$stats, string $message): void
    {
        if (count($stats['warnings']) < 20) {
            $stats['warnings'][] = $message;
        }
    }

    private function loadXml(string $path): SimpleXMLElement
    {
        if (! is_file($path)) {
            throw new RuntimeException('File XML sementara tidak ditemukan. Ulangi upload.');
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $xml = simplexml_load_file($path);
        $error = libxml_get_last_error();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            throw new RuntimeException(
                'XML tidak valid' . ($error ? ': ' . trim($error->message) : '.')
            );
        }

        return $xml;
    }
}
