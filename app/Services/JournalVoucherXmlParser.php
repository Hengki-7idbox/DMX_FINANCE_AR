<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Parser XML Jurnal Voucher Accurate Desktop (NMEXML/TRANSACTIONS/JV).
 *
 * Angka diambil apa adanya dari XML. Tanda GLAMOUNT menentukan DEBIT
 * (positif) atau CREDIT (negatif); akun dipetakan terpisah oleh service.
 */
class JournalVoucherXmlParser
{
    /**
     * @return array{
     *     exim_id:?string,
     *     branch_code:?string,
     *     vouchers:array<int,array<string,mixed>>,
     *     voucher_count:int,
     *     line_count:int,
     *     total_amount:float,
     *     warnings:array<int,string>
     * }
     */
    public function parse(string $content): array
    {
        if (trim($content) === '') {
            throw new RuntimeException('File XML kosong.');
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NOCDATA);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            $message = $errors !== [] ? trim($errors[0]->message) : 'format tidak dikenal';

            throw new RuntimeException('XML tidak valid: ' . $message);
        }

        if ($xml->getName() !== 'NMEXML' || ! isset($xml->TRANSACTIONS)) {
            throw new RuntimeException('Struktur XML bukan export Jurnal Voucher Accurate Desktop (NMEXML/TRANSACTIONS).');
        }

        $vouchers = [];
        $lineCount = 0;
        $total = 0.0;
        $warnings = [];
        $seen = [];

        foreach ($xml->TRANSACTIONS->JV as $node) {
            $number = trim((string) $node->JVNUMBER);
            if ($number === '') {
                $warnings[] = 'Ada JV tanpa JVNUMBER — dilewati.';
                continue;
            }
            if (isset($seen[$number])) {
                $warnings[] = 'Nomor JV ganda di XML: ' . $number . ' — data terakhir dipakai.';
            }
            $seen[$number] = true;

            $date = $this->normalizeDate((string) $node->TRANSDATE);
            if ($date === null) {
                $warnings[] = $number . ': tanggal "' . trim((string) $node->TRANSDATE) . '" tidak valid.';
            }

            $lines = [];
            foreach ($node->ACCOUNTLINE as $line) {
                $account = trim((string) $line->GLACCOUNT);
                if ($account === '') {
                    $warnings[] = $number . ': ada baris tanpa GLACCOUNT.';
                    continue;
                }

                $amount = (float) $line->GLAMOUNT;
                $description = trim((string) $line->DESCRIPTION);

                $lines[] = [
                    'key_id' => is_numeric((string) $line->KeyID) ? (int) $line->KeyID : null,
                    'account_internal' => $account,
                    'amount' => $amount,
                    'debit' => $amount > 0 ? $amount : 0.0,
                    'credit' => $amount < 0 ? abs($amount) : 0.0,
                    'description' => $description !== '' ? $description : null,
                    'customer_no' => trim((string) $line->CUSTOMERNO) ?: null,
                    'vendor_no' => trim((string) $line->VENDORNO) ?: null,
                    'rate' => (float) ($line->RATE ?: 1),
                    'prime_amount' => (float) ($line->PRIMEAMOUNT ?: $line->GLAMOUNT),
                    'currency' => trim((string) $line->CURRENCYNAME) ?: null,
                ];
            }

            if ($lines === []) {
                $warnings[] = $number . ': tidak punya baris akun — dilewati.';
                continue;
            }

            $lineCount += count($lines);
            $sumDebit = array_sum(array_map(fn (array $line) => $line['debit'] - $line['credit'], $lines));
            if (abs($sumDebit) > 0.005) {
                $warnings[] = $number . ': total debit dan kredit tidak seimbang (selisih ' . number_format($sumDebit, 2, ',', '.') . ').';
            }

            $amount = (float) $node->JVAMOUNT;
            if ($amount <= 0) {
                $amount = array_sum(array_column($lines, 'debit'));
            }
            $total += $amount;

            $vouchers[] = [
                'transaction_id' => trim((string) $node->TRANSACTIONID) ?: null,
                'number' => $number,
                'trans_date' => $date,
                'description' => trim((string) $node->TRANSDESCRIPTION) ?: null,
                'source' => trim((string) $node->SOURCE) ?: null,
                'trans_type' => trim((string) $node->TRANSTYPE) ?: null,
                'amount' => $amount,
                'lines' => $lines,
            ];
        }

        if ($vouchers === []) {
            throw new RuntimeException('Tidak ada JV yang bisa dibaca dari file XML.');
        }

        return [
            'exim_id' => trim((string) ($xml['EximID'] ?? '')) ?: null,
            'branch_code' => trim((string) ($xml['BranchCode'] ?? '')) ?: null,
            'vouchers' => $vouchers,
            'voucher_count' => count($vouchers),
            'line_count' => $lineCount,
            'total_amount' => round($total, 2),
            'warnings' => $warnings,
        ];
    }

    private function normalizeDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            $date = \DateTime::createFromFormat('!' . $format, $raw);
            if ($date !== false && $date->format($format) === $raw) {
                return $date->format('Y-m-d');
            }
        }

        try {
            return Carbon::parse($raw)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
