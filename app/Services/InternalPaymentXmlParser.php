<?php

namespace App\Services;

use App\Support\DateParser;
use RuntimeException;

/**
 * Parse XML Accurate Desktop dengan root elemen OTHERPAYMENT.
 *
 * Satu file berisi banyak OTHERPAYMENT; tiap payment punya 1+ ACCOUNTLINE
 * (akun beban/akun lawan) dan satu akun kas/bank di header (GLACCOUNT).
 */
class InternalPaymentXmlParser
{
    private const BRANCH_ACCOUNTS = [
        '110101' => 'JKT',
        '110201' => 'JKT',
        '110102' => 'SBY',
        '110202' => 'SBY',
    ];

    /**
     * @return array{
     *     payments:array<int,array<string,mixed>>,
     *     payment_count:int,
     *     line_count:int,
     *     total_amount:float,
     *     exim_id:?string,
     *     branch_code:?string,
     *     warnings:array<int,string>
     * }
     */
    public function parse(string $xmlContent): array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlContent);
        $error = libxml_get_last_error();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            throw new RuntimeException(
                'File XML tidak valid' . ($error ? ': ' . trim($error->message) : '.')
            );
        }

        if (! isset($xml->TRANSACTIONS)) {
            throw new RuntimeException('Struktur XML tidak ditemukan (tag TRANSACTIONS tidak ada).');
        }

        $nodes = $xml->TRANSACTIONS->OTHERPAYMENT ?? [];
        if (count($nodes) === 0) {
            throw new RuntimeException(
                'Tidak ada elemen OTHERPAYMENT di file XML. '
                . 'Pastikan file adalah export Payment (Other Payment) dari Accurate Desktop.'
            );
        }

        $payments = [];
        $lineCount = 0;
        $total = 0.0;
        $warnings = [];

        foreach ($nodes as $node) {
            $transactionId = trim((string) $node->TRANSACTIONID);
            $jvNumber = trim((string) $node->JVNUMBER);

            if ($transactionId === '') {
                $warnings[] = 'Baris tanpa TRANSACTIONID dilewati.';
                continue;
            }

            $lines = [];
            foreach ($node->ACCOUNTLINE as $line) {
                $glAccount = trim((string) $line->GLACCOUNT);
                if ($glAccount === '') {
                    continue;
                }

                $lines[] = [
                    'key_id' => is_numeric((string) $line->KeyID) ? (int) $line->KeyID : null,
                    'gl_account' => $glAccount,
                    'amount' => $this->number((string) $line->GLAMOUNT),
                    'prime_amount' => $this->number((string) $line->PRIMEAMOUNT),
                    'description' => $this->nullable((string) $line->DESCRIPTION, 1000),
                    'rate' => $this->rate((string) $line->RATE),
                    'currency' => $this->nullable((string) $line->CURRENCYNAME, 10),
                    'tax_date' => DateParser::parseString((string) $line->TXDATE),
                    'posted' => $this->bool((string) $line->POSTED),
                ];
            }

            if ($lines === []) {
                $warnings[] = "Payment {$transactionId} tanpa ACCOUNTLINE dilewati.";
                continue;
            }

            $amount = $this->number((string) $node->JVAMOUNT);
            $cashBank = trim((string) $node->GLACCOUNT);

            $payments[] = [
                'transaction_id' => $transactionId,
                'jv_number' => $jvNumber,
                'trans_date' => DateParser::parseString((string) $node->TRANSDATE),
                'branch' => $this->branch($cashBank, $jvNumber),
                'cash_bank_account' => $cashBank !== '' ? $cashBank : null,
                'payee' => $this->nullable((string) $node->PAYEE, 255),
                'description' => $this->nullable((string) $node->TRANSDESCRIPTION, 2000),
                'amount' => $amount,
                'cheque_no' => $this->nullable((string) $node->CHEQUENO, 100),
                'void_cheque' => $this->bool((string) $node->VOIDCHEQUE),
                'source' => $this->nullable((string) $node->SOURCE, 20),
                'trans_type' => $this->nullable((string) $node->TRANSTYPE, 50),
                'rate' => $this->rate((string) $node->RATE),
                'lines' => $lines,
            ];

            $lineCount += count($lines);
            $total += $amount;
        }

        if ($payments === []) {
            throw new RuntimeException('Tidak ada OTHERPAYMENT yang valid di file XML.');
        }

        return [
            'payments' => $payments,
            'payment_count' => count($payments),
            'line_count' => $lineCount,
            'total_amount' => round($total, 2),
            'exim_id' => trim((string) ($xml['EximID'] ?? '')) ?: null,
            'branch_code' => trim((string) ($xml['BranchCode'] ?? '')) ?: null,
            'warnings' => array_slice($warnings, 0, 50),
        ];
    }

    private function branch(string $cashAccount, string $jvNumber): string
    {
        if (isset(self::BRANCH_ACCOUNTS[$cashAccount])) {
            return self::BRANCH_ACCOUNTS[$cashAccount];
        }

        return str_starts_with(strtoupper($jvNumber), 'SBY') ? 'SBY' : 'JKT';
    }

    private function number(string $raw): float
    {
        $raw = trim($raw);

        return $raw === '' ? 0.0 : round((float) $raw, 2);
    }

    private function rate(string $raw): float
    {
        $raw = trim($raw);

        return $raw === '' ? 1.0 : (float) $raw;
    }

    private function bool(string $raw): bool
    {
        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'y'], true);
    }

    private function nullable(string $raw, int $max): ?string
    {
        $raw = trim((string) preg_replace('/\s+/u', ' ', $raw));

        return $raw === '' ? null : mb_substr($raw, 0, $max);
    }
}
