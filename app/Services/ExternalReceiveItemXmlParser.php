<?php

namespace App\Services;

use RuntimeException;

/**
 * Parser XML "Purchase Receive Item" (format NMEXML / Exim Accurate Desktop).
 *
 * Hanya node RECIEVEITEM operation="Add" yang diambil. Node operation="Del"
 * dihitung lalu diabaikan. Semua field XML disimpan di raw_data masing-masing
 * dokumen/baris agar data mentah tetap bisa diaudit.
 */
class ExternalReceiveItemXmlParser
{
    /**
     * @return array{
     *     exim_id: ?string,
     *     branch_code: ?string,
     *     ignored_del_count: int,
     *     documents: array<int,array<string,mixed>>
     * }
     */
    public function parseFile(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('File XML tidak ditemukan.');
        }

        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            throw new RuntimeException('File XML kosong atau tidak bisa dibaca.');
        }

        return $this->parseString($raw);
    }

    /**
     * @return array{
     *     exim_id: ?string,
     *     branch_code: ?string,
     *     ignored_del_count: int,
     *     documents: array<int,array<string,mixed>>
     * }
     */
    public function parseString(string $raw): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            $first = $errors[0]->message ?? 'format tidak dikenali';

            throw new RuntimeException('XML tidak valid: ' . trim($first));
        }

        if (! isset($xml->TRANSACTIONS)) {
            throw new RuntimeException('Struktur XML tidak sesuai: elemen TRANSACTIONS tidak ditemukan.');
        }

        $documents = [];
        $ignoredDel = 0;
        $branchCode = $this->string($xml['BranchCode'] ?? null);

        foreach ($xml->TRANSACTIONS->RECIEVEITEM as $node) {
            if (strcasecmp((string) ($node['operation'] ?? ''), 'Add') !== 0) {
                $ignoredDel++;
                continue;
            }

            $documents[] = $this->parseDocument($node, $branchCode);
        }

        if ($documents === []) {
            throw new RuntimeException('Tidak ada dokumen RECIEVEITEM operation="Add" di dalam XML.');
        }

        return [
            'exim_id' => $this->string($xml['EximID'] ?? null),
            'branch_code' => $branchCode,
            'ignored_del_count' => $ignoredDel,
            'documents' => $documents,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function parseDocument(\SimpleXMLElement $node, ?string $branchCode): array
    {
        $raw = $this->collectRawChildren($node, ['ITEMLINE']);
        $raw['_operation'] = (string) ($node['operation'] ?? '');
        $raw['_request_id'] = (string) ($node['REQUESTID'] ?? '');

        $rate = $this->decimal($this->value($node, 'RATE'), 1.0);
        $currency = abs($rate - 1.0) > 0.000001 ? 'USD' : 'IDR';

        $lines = [];
        $lineNo = 0;

        foreach ($node->ITEMLINE as $lineNode) {
            $lineNo++;

            $rawLine = $this->collectRawChildren($lineNode);
            $rawLine['_operation'] = (string) ($lineNode['operation'] ?? '');

            $quantity = $this->decimal($this->value($lineNode, 'QUANTITY'));
            $bruto = $this->value($lineNode, 'BRUTOUNITPRICE');
            $unitPriceRaw = $bruto !== '' ? $bruto : $this->value($lineNode, 'UNITPRICE');
            $price = $this->decimal($unitPriceRaw);
            $ratio = $this->decimal($this->value($lineNode, 'UNITRATIO'), 1.0);

            $lines[] = [
                'line_no' => $lineNo,
                'key_id' => $this->string($lineNode->KeyID ?? null),
                'item_no' => $this->string($lineNode->ITEMNO ?? null) ?? '',
                'description' => $this->cleanText($lineNode->ITEMOVDESC ?? null),
                'quantity' => $quantity,
                'item_unit' => $this->string($lineNode->ITEMUNIT ?? null),
                'unit_ratio' => $ratio,
                'bruto_unit_price' => $price,
                'unit_price' => $price,
                'disc_percent' => $this->decimalOrNull($this->value($lineNode, 'ITEMDISCPC')),
                'warehouse_id' => $this->string($lineNode->WAREHOUSEID ?? null),
                'raw_data' => $rawLine,
            ];
        }

        return [
            'vendor_no' => $this->string($node->VENDORID ?? null) ?? '',
            'receive_number' => $this->string($node->INVOICENO ?? null) ?? '',
            'transaction_id' => $this->string($node->TRANSACTIONID ?? null),
            'sequence_no' => $this->string($node->SEQUENCENO ?? null),
            'trans_date' => $this->date($node->INVOICEDATE ?? null),
            'ship_date' => $this->date($node->SHIPDATE ?? null),
            'tax_date' => $this->date($node->TAXDATE ?? null),
            'currency_code' => $currency,
            'rate' => $rate,
            'taxable' => $this->boolean($node->INVOICEISTAXABLE ?? null),
            'inclusive_tax' => $this->boolean($node->INCLUSIVETAX ?? null),
            'tax1_code' => $this->string($node->TAX1CODE ?? null),
            'tax2_code' => $this->string($node->TAX2CODE ?? null),
            'tax1_rate' => $this->decimalOrNull($this->value($node, 'TAX1RATE')),
            'tax2_rate' => $this->decimalOrNull($this->value($node, 'TAX2RATE')),
            'payment_term_name' => $this->string($node->TERMSID ?? null),
            'warehouse_name' => $this->string($node->WAREHOUSEID ?? null),
            'description' => $this->cleanText($node->DESCRIPTION ?? null),
            'total_amount' => $this->decimal($this->value($node, 'INVOICEAMOUNT')),
            'cash_discount' => $this->decimal($this->value($node, 'CASHDISCOUNT')),
            'cash_disc_percent' => $this->decimalOrNull($this->value($node, 'CASHDISCPC')),
            'po_number' => $this->string($node->PURCHASEORDERNO ?? null),
            'ap_account' => $this->string($node->APACCOUNT ?? null),
            'fob' => $this->string($node->FOB ?? null),
            'branch_code' => $branchCode,
            'raw_data' => $raw,
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<int,string>  $skip
     * @return array<string,string>
     */
    private function collectRawChildren(\SimpleXMLElement $node, array $skip = []): array
    {
        $out = [];

        foreach ($node->children() as $name => $child) {
            if (in_array($name, $skip, true)) {
                continue;
            }

            $out[$name] = (string) $child;
        }

        return $out;
    }

    private function value(\SimpleXMLElement $node, string $name): string
    {
        if (! isset($node->{$name})) {
            return '';
        }

        return (string) $node->{$name};
    }

    private function string(mixed $value): ?string
    {
        if ($value instanceof \SimpleXMLElement) {
            $value = (string) $value;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function cleanText(mixed $value): ?string
    {
        $value = $this->string($value);
        if ($value === null) {
            return null;
        }

        if (! mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        // Teks China di file Exim tersimpan sebagai mojibake GBK yang terbaca Latin-1.
        if (preg_match('/[\x{00C0}-\x{00FF}]{2,}/u', $value) !== 1) {
            return $value;
        }

        $bytes = @mb_convert_encoding($value, 'Windows-1252', 'UTF-8');
        if (! is_string($bytes) || $bytes === '') {
            return $value;
        }

        $fixed = @mb_convert_encoding($bytes, 'UTF-8', 'GB18030');
        if (! is_string($fixed) || $fixed === '' || ! mb_check_encoding($fixed, 'UTF-8')) {
            return $value;
        }

        if (str_contains($fixed, "\u{FFFD}")) {
            return $value;
        }

        return trim($fixed);
    }

    private function decimal(string $value, float $default = 0.0): float
    {
        $value = trim(str_replace([' ', ','], ['', '.'], $value));
        if ($value === '' || ! is_numeric($value)) {
            return $default;
        }

        return (float) $value;
    }

    private function decimalOrNull(string $value): ?float
    {
        $value = trim(str_replace([' ', ','], ['', '.'], $value));

        return ($value === '' || ! is_numeric($value)) ? null : (float) $value;
    }

    private function date(mixed $value): ?string
    {
        $value = $this->string($value);
        if ($value === null) {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }

    private function boolean(mixed $value): bool
    {
        $value = $this->string($value);

        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'y'], true);
    }
}
