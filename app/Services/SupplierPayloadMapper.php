<?php

namespace App\Services;

use App\Models\PaymentTerm;
use App\Support\DateParser;
use SimpleXMLElement;

/**
 * Normalisasi data vendor dari berbagai sumber (XML Accurate Desktop,
 * Excel "Daftar Pemasok" Accurate Online, dan API vendor/detail.do)
 * menjadi satu payload kolom tabel suppliers.
 */
class SupplierPayloadMapper
{
    /** @var array<string,int>|null */
    private ?array $termIds = null;

    /**
     * @return array<string,mixed>
     */
    public function fromXml(SimpleXMLElement $node): array
    {
        $code = trim((string) $node->PERSONNO);

        $tax = CustomerXmlImporter::normalizeTin((string) $node->TAX1EXEMPTIONNO, $code);
        if (in_array($tax['status'], ['empty', 'placeholder', 'invalid'], true)) {
            $fallback = CustomerXmlImporter::normalizeTin((string) $node->TAX2EXEMPTIONNO, $code);
            if (in_array($fallback['status'], ['valid', 'pad20', 'npwp15', 'nitku'], true)) {
                $tax = $fallback;
            }
        }

        $taxAddress = $this->squish(
            (string) $node->TAXADDRESS1 . ' ' . (string) $node->TAXADDRESS2
        );

        return [
            'supplier_name' => mb_substr($this->squish((string) $node->NAME), 0, 255),
            'category' => $this->categoryFromCode($code),
            'tax_number' => $tax['tax_number'] !== null ? mb_substr($tax['tax_number'], 0, 30) : null,
            'tax_address' => $taxAddress !== '' ? mb_substr($taxAddress, 0, 1000) : null,
            'address_line1' => $this->nullable((string) $node->ADDRESSLINE1, 1000),
            'address_line2' => $this->nullable((string) $node->ADDRESSLINE2, 255),
            'city' => $this->nullable((string) $node->CITY, 100),
            'state' => $this->nullable((string) $node->STATEPROV, 100),
            'zip_code' => $this->nullable((string) $node->ZIPCODE, 20),
            'country' => $this->nullable((string) $node->COUNTRY, 100),
            'phone' => $this->nullable((string) $node->PHONE, 255),
            'contact' => $this->nullable((string) $node->CONTACT, 255),
            'fax' => $this->nullable((string) $node->FAX, 255),
            'email' => $this->nullable((string) $node->EMAIL, 255),
            'website' => $this->nullable((string) $node->WEBPAGE, 255),
            'currency' => $this->currency((string) $node->CURRENCYID),
            'payment_term_id' => $this->termIdFor((string) $node->TERMSID),
            'balance' => $this->parseAmount((string) $node->BALANCE),
            'default_inclusive_tax' => trim((string) $node->DEFAULTINCLUSIVETAX) === '1',
            'status' => trim((string) $node->SUSPENDED) === '1' ? 'INACTIVE' : 'ACTIVE',
            'notes' => $this->nullable((string) $node->NOTES, 1000),
        ];
    }

    /**
     * @param  array<string,string>  $row  baris Excel dengan key = header asli.
     * @return array<string,mixed>
     */
    public function fromExcelRow(array $row): array
    {
        $code = $this->value($row, 'ID Pemasok');

        $payload = [
            'supplier_name' => mb_substr($this->value($row, 'Nama'), 0, 255),
            'category' => $this->categoryFromCode($code),
            'accurate_category' => $this->nullable($this->value($row, 'Kategori'), 100),
            'tax_number' => $this->taxNumber($this->value($row, 'NPWP'), $code),
            'id_card' => $this->nullable($this->value($row, 'NIK'), 30),
            'tax_name' => $this->nullable($this->value($row, 'Nama Wajib Pajak'), 255),
            'nppkp' => $this->nullable($this->value($row, 'NPPKP'), 50),
            'payable_account' => $this->nullable($this->value($row, 'Akun Utang'), 30),
            'default_description' => $this->nullable($this->value($row, 'Default Deskripsi'), 255),
            'supplier_type' => $this->nullable($this->value($row, 'Tipe Pemasok'), 50),
            'tax_address' => $this->nullable($this->value($row, 'Alamat Pajak'), 1000),
            'address_line1' => $this->nullable($this->value($row, 'Alamat Pembayaran'), 1000),
            'city' => $this->nullable($this->value($row, 'Kota'), 100),
            'state' => $this->nullable($this->value($row, 'Provinsi'), 100),
            'zip_code' => $this->nullable($this->value($row, 'Kode Pos'), 20),
            'country' => $this->nullable($this->value($row, 'Negara'), 100),
            'phone' => $this->nullable(
                $this->value($row, 'No. Telp. Bisnis') ?: $this->value($row, 'Handphone'),
                255
            ),
            'contact' => $this->nullable($this->value($row, 'Kontak'), 255),
            'fax' => $this->nullable($this->value($row, 'Faximili'), 255),
            'email' => $this->nullable($this->value($row, 'Email'), 255),
            'website' => $this->nullable($this->value($row, 'Website'), 255),
            'currency' => $this->currency($this->value($row, 'Mata Uang Utama')),
            'payment_term_id' => $this->termIdFor($this->value($row, 'Syarat Pembayaran')),
            'balance' => $this->parseAmount($this->value($row, 'Saldo awal')),
            'balance_date' => $this->parseDate($this->value($row, 'Saldo awal per tanggal')),
            'branch_name' => $this->nullable($this->value($row, 'Dipakai di Cabang'), 100),
            'use_bill_number' => $this->parseBool(
                $this->value($row, 'vendor_import.vendor.use_bill_number'),
                true
            ),
            'default_inclusive_tax' => $this->parseBool(
                $this->value($row, 'Default Faktur sudah termasuk Pajak'),
                false
            ),
            'notes' => $this->nullable($this->value($row, 'Catatan'), 1000),
        ];

        // Kolom suspended tidak ada di export Excel; jangan menimpa status lama.
        $suspended = $this->value($row, 'Suspended');
        if ($suspended !== '') {
            $payload['status'] = $this->parseBool($suspended, false) ? 'INACTIVE' : 'ACTIVE';
        }

        return $payload;
    }

    /**
     * @param  array<string,mixed>  $detail  respons vendor/detail.do bagian d.
     * @return array<string,mixed>
     */
    public function fromAccurateDetail(array $detail): array
    {
        $code = trim((string) ($detail['vendorNo'] ?? ''));
        $name = trim((string) ($detail['name'] ?? ''));

        $currency = is_array($detail['currency'] ?? null) ? $detail['currency'] : [];
        $term = is_array($detail['term'] ?? null) ? $detail['term'] : [];
        $category = is_array($detail['category'] ?? null) ? $detail['category'] : [];

        $taxAddress = $this->squish(implode(' ', array_filter([
            (string) ($detail['taxStreet'] ?? ''),
            (string) ($detail['taxCity'] ?? ''),
            (string) ($detail['taxProvince'] ?? ''),
            (string) ($detail['taxZipCode'] ?? ''),
            (string) ($detail['taxCountry'] ?? ''),
        ])));

        $billAddress = $this->squish((string) ($detail['billStreet'] ?? ''));

        return [
            'accurate_id' => isset($detail['id']) ? (int) $detail['id'] : null,
            'supplier_name' => mb_substr($this->squish($name), 0, 255),
            'category' => $this->categoryFromCode($code),
            'accurate_category' => $this->nullable((string) ($category['name'] ?? ''), 100),
            'tax_number' => $this->taxNumber(
                (string) ($detail['npwpNo'] ?? '') ?: (string) ($detail['wpNumber'] ?? ''),
                $code
            ),
            'id_card' => $this->nullable((string) ($detail['idCard'] ?? ''), 30),
            'tax_name' => $this->nullable((string) ($detail['wpName'] ?? ''), 255),
            'nppkp' => $this->nullable((string) ($detail['pkpNo'] ?? ''), 50),
            'payable_account' => $this->payableAccount($detail),
            'default_description' => $this->nullable((string) ($detail['defaultInvoiceDesc'] ?? ''), 255),
            'supplier_type' => $this->nullable((string) ($detail['vendorTypeName'] ?? ''), 50),
            'tax_address' => $taxAddress !== '' ? mb_substr($taxAddress, 0, 1000) : null,
            'address_line1' => $billAddress !== '' ? mb_substr($billAddress, 0, 1000) : null,
            'city' => $this->nullable((string) ($detail['billCity'] ?? ''), 100),
            'state' => $this->nullable((string) ($detail['billProvince'] ?? ''), 100),
            'zip_code' => $this->nullable((string) ($detail['billZipCode'] ?? ''), 20),
            'country' => $this->nullable((string) ($detail['billCountry'] ?? ''), 100),
            'phone' => $this->nullable(
                (string) ($detail['workPhone'] ?? '') ?: (string) ($detail['mobilePhone'] ?? ''),
                255
            ),
            'contact' => $this->contact($detail),
            'fax' => $this->nullable((string) ($detail['fax'] ?? ''), 255),
            'email' => $this->nullable((string) ($detail['email'] ?? ''), 255),
            'website' => $this->nullable((string) ($detail['website'] ?? ''), 255),
            'currency' => $this->currency((string) ($currency['code'] ?? '')),
            'payment_term_id' => $this->termIdFor((string) ($term['name'] ?? '')),
            'balance' => $this->balance($detail, isset($currency['id']) ? (int) $currency['id'] : null),
            'branch_name' => $this->nullable((string) ($detail['vendorBranchName'] ?? ''), 100),
            'use_bill_number' => (bool) ($detail['useBillNumber'] ?? true),
            'default_inclusive_tax' => (bool) ($detail['defaultIncTax'] ?? false),
            'status' => ! empty($detail['suspended']) ? 'INACTIVE' : 'ACTIVE',
            'notes' => $this->nullable((string) ($detail['notes'] ?? ''), 1000),
        ];
    }

    /**
     * Kategori vendor dari prefix kode (V.LOKAL-001 => LOKAL).
     */
    public function categoryFromCode(string $code): ?string
    {
        if (! preg_match('/^V\.([^-]+)/i', $code, $matches)) {
            return null;
        }

        $category = mb_strtoupper($this->squish($matches[1]));

        return $category === '' ? null : mb_substr($category, 0, 50);
    }

    /**
     * Kode mata uang Accurate Online; nilai lama XML dipetakan ke kode ISO.
     */
    public function currency(string $raw): string
    {
        $code = mb_strtoupper(trim($raw));

        if ($code === '') {
            return 'IDR';
        }

        return match ($code) {
            'RMB' => 'CNY',
            'BAHT', 'BATH' => 'THB',
            default => mb_substr($code, 0, 10),
        };
    }

    public function termIdFor(string $raw): int
    {
        $code = $this->termCode($raw);
        $ids = $this->termIds();

        return $ids[$code] ?? $ids['COD'];
    }

    public function parseAmount(string $value): float
    {
        $value = trim($value);
        if ($value === '') {
            return 0.0;
        }

        if (str_contains($value, ',') && str_contains($value, '.')) {
            // Format Eropa: 1.234.567,89
            if (strrpos($value, ',') > strrpos($value, '.')) {
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                // Format Amerika: 1,234,567.89
                $value = str_replace(',', '', $value);
            }
        } elseif (str_contains($value, ',')) {
            $value = preg_match('/,\d{1,2}$/', $value)
                ? str_replace(',', '.', $value)
                : str_replace(',', '', $value);
        } elseif (substr_count($value, '.') > 1) {
            // Titik sebagai pemisah ribuan tanpa desimal: 1.234.567
            $value = str_replace('.', '', $value);
        }

        return round((float) $value, 2);
    }

    public function nullable(string $value, int $max): ?string
    {
        $value = $this->squish($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    public function squish(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? '' : $value;
    }

    private function termCode(string $raw): string
    {
        $normalized = strtolower($this->squish($raw));

        return match ($normalized) {
            'c.o.d', 'cod', 'cash on delivery' => 'COD',
            'net 7', 'net7' => 'NET7',
            'net 14', 'net14' => 'NET14',
            'net 15', 'net15' => 'NET15',
            'net 21', 'net21' => 'NET21',
            'net 30', 'net30' => 'NET30',
            default => 'COD',
        };
    }

    /**
     * @return array<string,int>
     */
    private function termIds(): array
    {
        if ($this->termIds !== null) {
            return $this->termIds;
        }

        $definitions = [
            'COD' => ['Cash On Delivery', 0],
            'NET7' => ['Net 7 Days', 7],
            'NET14' => ['Net 14 Days', 14],
            'NET15' => ['Net 15 Days', 15],
            'NET21' => ['Net 21 Days', 21],
            'NET30' => ['Net 30 Days', 30],
        ];

        $this->termIds = PaymentTerm::query()->pluck('id', 'term_code')->all();

        foreach ($definitions as $code => [$name, $days]) {
            if (isset($this->termIds[$code])) {
                continue;
            }

            $term = PaymentTerm::firstOrCreate(
                ['term_code' => $code],
                [
                    'term_name' => $name,
                    'days' => $days,
                    'description' => 'Dibuat otomatis untuk import vendor Accurate',
                    'status' => 'ACTIVE',
                ]
            );

            $this->termIds[$code] = $term->id;
        }

        return $this->termIds;
    }

    private function taxNumber(string $raw, string $code): ?string
    {
        $tax = CustomerXmlImporter::normalizeTin($raw, $code);

        return $tax['tax_number'] !== null ? mb_substr($tax['tax_number'], 0, 30) : null;
    }

    private function parseDate(string $raw): ?string
    {
        return DateParser::parseString($raw);
    }

    private function parseBool(string $raw, bool $default): bool
    {
        $value = strtolower(trim($raw));
        if ($value === '') {
            return $default;
        }

        return in_array($value, ['1', 'true', 'ya', 'yes', 'y'], true);
    }

    /**
     * @param  array<string,string>  $row
     */
    private function value(array $row, string $key): string
    {
        $value = $row[$key] ?? '';
        $value = is_scalar($value) ? trim((string) $value) : '';

        // Sebagian export Accurate menyimpan "&" sebagai "&amp;" (double-encoded).
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @param  array<string,mixed>  $detail
     */
    private function payableAccount(array $detail): ?string
    {
        $list = $detail['vendorPayableAccountList'] ?? [];
        if (is_array($list) && isset($list[0]) && is_array($list[0])) {
            return $this->nullable((string) ($list[0]['no'] ?? ''), 30);
        }

        return null;
    }

    /**
     * @param  array<string,mixed>  $detail
     */
    private function contact(array $detail): ?string
    {
        $list = $detail['detailContact'] ?? [];
        if (is_array($list) && isset($list[0]) && is_array($list[0])) {
            $contact = $list[0]['name'] ?? $list[0]['contactName'] ?? null;
            if (is_scalar($contact) && trim((string) $contact) !== '') {
                return $this->nullable((string) $contact, 255);
            }
        }

        $view = trim((string) ($detail['contactInfoView'] ?? ''));
        $name = trim((string) ($detail['name'] ?? ''));

        return $view !== '' && $view !== $name ? $this->nullable($view, 255) : null;
    }

    /**
     * @param  array<string,mixed>  $detail
     */
    private function balance(array $detail, ?int $currencyId): float
    {
        $list = $detail['balanceList'] ?? [];
        if (! is_array($list) || $list === []) {
            return 0.0;
        }

        $chosen = null;
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }

            if ($currencyId !== null && isset($row['currencyId']) && (int) $row['currencyId'] === $currencyId) {
                $chosen = $row;
                break;
            }

            if ($chosen === null) {
                $chosen = $row;
            }
        }

        return round((float) ($chosen['balance'] ?? 0), 2);
    }
}
