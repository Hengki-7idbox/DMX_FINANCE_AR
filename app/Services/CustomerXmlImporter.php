<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PaymentTerm;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SimpleXMLElement;

class CustomerXmlImporter
{
    public const CHUNK_SIZE = 50;
    public const MAX_WARNINGS = 100;

    /**
     * Termin XML Accurate -> termin aplikasi (selisih hari terdekat).
     */
    private const TERM_MAP = [
        'C.O.D' => 'COD',
        'Net 7' => 'COD',
        'Net 14' => 'NET15',
        'Net 21' => 'NET15',
        'Net 30' => 'NET30',
    ];

    /**
     * CUSTOMERTYPEID internal (jenis dagangan) -> customer_type aplikasi.
     */
    private const INTERNAL_TYPE_MAP = [
        'TOKO - TOKO' => 'RETAIL',
        'SUPERMARKET' => 'RETAIL',
        'ONLINE' => 'RETAIL',
        'FRUIT' => 'DISTRIBUTOR',
        'VEGETABLE' => 'DISTRIBUTOR',
        'MUSHROOM' => 'DISTRIBUTOR',
        'CARROT' => 'DISTRIBUTOR',
        'DRIED MUSHROOM' => 'DISTRIBUTOR',
        'GINGKO' => 'DISTRIBUTOR',
        'GINGER' => 'DISTRIBUTOR',
        'FROZEN' => 'DISTRIBUTOR',
    ];

    /**
     * CUSTOMERTYPEID external (penanda NPWP/KTP) -> customer_type aplikasi.
     */
    private const EXTERNAL_TYPE_MAP = [
        'KTP' => 'RETAIL',
        'NON NPWP' => 'RETAIL',
        'NPWP' => 'CORPORATE',
        'B' => 'CORPORATE',
    ];

    private const ALLOWED_TYPES = [
        'DISTRIBUTOR',
        'CORPORATE',
        'RETAIL',
        'GOVERNMENT',
        'RESELLER',
        'INTERNAL',
    ];

    /** @var array<string,int>|null */
    private ?array $termIds = null;

    private ?CustomerGroup $defaultGroup = null;

    /**
     * Baca metadata XML tanpa menulis data.
     *
     * @return array{total:int,branch_code:string,exim_id:string,duplicate_codes:array<int,string>}
     */
    public function inspect(string $path): array
    {
        $xml = $this->loadXml($path);
        $nodes = $xml->xpath('//CUSTOMER') ?: [];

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
     * Proses sebagian node CUSTOMER (offset + limit), lalu simpan.
     *
     * @return array{offset:int,total:int,processed:int,created:int,updated:int,unchanged:int,skipped:int,warnings:array<int,string>,done:bool}
     */
    public function process(string $path, string $sourceType, int $offset, int $limit = self::CHUNK_SIZE): array
    {
        $nodes = $this->loadXml($path)->xpath('//CUSTOMER') ?: [];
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

        $codes = [];
        foreach ($slice as $node) {
            $code = trim((string) $node->PERSONNO);
            if ($code !== '') {
                $codes[$code] = true;
            }
        }

        $existing = Customer::withTrashed()
            ->where('source_type', $sourceType)
            ->whereIn('customer_code', array_keys($codes))
            ->get()
            ->keyBy('customer_code');

        DB::transaction(function () use ($slice, $sourceType, &$existing, &$stats) {
            foreach ($slice as $node) {
                $code = trim((string) $node->PERSONNO);

                if ($code === '' || mb_strlen($code) > 100) {
                    $this->warn($stats, 'Baris tanpa PERSONNO / kode > 100 karakter dilewati.');
                    $stats['processed']++;
                    $stats['skipped']++;

                    continue;
                }

                $name = trim((string) $node->NAME);
                if ($name === '') {
                    $this->warn($stats, "Customer {$code}: NAME kosong, dilewati.");
                    $stats['processed']++;
                    $stats['skipped']++;

                    continue;
                }

                $current = $existing[$code] ?? null;
                $payload = $this->payload($node, $sourceType, $current === null);

                if ($payload['tax_number'] !== null && !preg_match('/^\d{16}$/', (string) $payload['tax_number'])) {
                    $this->warn(
                        $stats,
                        "Customer {$code}: NPWP/NIK '{$payload['tax_number']}' bukan 16 digit."
                    );
                }

                if ($current === null) {
                    $created = Customer::create($payload + [
                        'customer_code' => $code,
                        'source_type' => $sourceType,
                    ]);
                    $existing[$code] = $created;
                    $stats['created']++;
                } else {
                    if ($current->trashed()) {
                        $current->restore();
                    }

                    $current->fill($payload);

                    if ($current->isDirty()) {
                        $current->save();
                        $stats['updated']++;
                    } else {
                        $stats['unchanged']++;
                    }
                }

                $stats['processed']++;
            }
        });

        $stats['done'] = ($offset + $stats['processed']) >= $total;

        return $stats;
    }

    /**
     * Normalisasi NPWP/NIK menjadi 16 digit.
     *
     * @return array{tax_number:?string,nitku:?string,status:string}
     */
    public static function normalizeTin(?string $raw, string $code = ''): array
    {
        $raw = trim((string) $raw);
        $digits = (string) preg_replace('/\D/', '', $raw);

        if ($digits === '') {
            return ['tax_number' => null, 'nitku' => null, 'status' => 'empty'];
        }

        if (trim($digits, '0') === '') {
            return ['tax_number' => null, 'nitku' => null, 'status' => 'placeholder'];
        }

        $length = strlen($digits);

        // NITKU 22 digit: 16 digit pertama adalah NPWP induk.
        if ($length === 22) {
            return [
                'tax_number' => substr($digits, 0, 16),
                'nitku' => $digits,
                'status' => 'nitku',
            ];
        }

        if ($length === 16) {
            return ['tax_number' => $digits, 'nitku' => null, 'status' => 'valid'];
        }

        // Sebagian data menyimpan 16 digit NPWP + padding "0000".
        if ($length === 20 && substr($digits, -4) === '0000') {
            return ['tax_number' => substr($digits, 0, 16), 'nitku' => null, 'status' => 'pad20'];
        }

        // NPWP lama 15 digit -> sisipkan "0" sebelum 3 digit terakhir.
        // Kode berawalan KTP tetap dikonversi bila nilainya berpola NPWP
        // (mis. 77.783.597.6-619.000), bukan NIK 15 digit tanpa pemisah.
        $looksLikeNpwp = str_contains($raw, '.') || str_contains($raw, '-');

        if ($length === 15 && ($looksLikeNpwp || stripos($code, 'KTP') === false)) {
            return [
                'tax_number' => substr($digits, 0, 12) . '0' . substr($digits, 12),
                'nitku' => null,
                'status' => 'npwp15',
            ];
        }

        return ['tax_number' => $raw, 'nitku' => null, 'status' => 'invalid'];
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

    /**
     * @return array<string,mixed>
     */
    private function payload(SimpleXMLElement $node, string $sourceType, bool $isNew): array
    {
        $code = trim((string) $node->PERSONNO);
        $address = $this->squish((string) $node->ADDRESSLINE1 . ' ' . (string) $node->ADDRESSLINE2);

        $rawType = mb_strtoupper(trim((string) $node->CUSTOMERTYPEID));
        $typeMap = $sourceType === Customer::SOURCE_INTERNAL
            ? self::INTERNAL_TYPE_MAP
            : self::EXTERNAL_TYPE_MAP;

        if (isset($typeMap[$rawType])) {
            $type = $typeMap[$rawType];
        } elseif (in_array($rawType, self::ALLOWED_TYPES, true)) {
            $type = $rawType;
        } else {
            $type = 'CORPORATE';
        }

        $termCode = self::TERM_MAP[trim((string) $node->TERMSID)] ?? 'COD';
        $termIds = $this->termIds();

        $tax = self::normalizeTin((string) $node->TAX1EXEMPTIONNO, $code);
        if (in_array($tax['status'], ['empty', 'placeholder', 'invalid'], true)) {
            $fallback = self::normalizeTin((string) $node->TAX2EXEMPTIONNO, $code);
            if (in_array($fallback['status'], ['valid', 'pad20', 'npwp15', 'nitku'], true)) {
                $tax = $fallback;
            }
        }

        $notes = trim((string) $node->NOTES);
        if ($notes === '') {
            $notes = trim((string) $node->CONTACT);
        }

        $payload = [
            'customer_name' => mb_substr($this->squish((string) $node->NAME), 0, 255),
            'customer_type' => $type,
            'tax_number' => $tax['tax_number'] !== null ? mb_substr($tax['tax_number'], 0, 30) : null,
            'address' => $address !== '' ? mb_substr($address, 0, 500) : null,
            'city' => $this->nullable((string) $node->CITY, 100),
            'phone' => $this->nullable((string) $node->PHONE, 255),
            'email' => $this->nullable((string) $node->EMAIL, 255),
            'payment_term_id' => $termIds[$termCode] ?? $termIds['COD'],
            'credit_limit' => round((float) trim((string) $node->CREDITLIMIT), 2),
            'status' => trim((string) $node->SUSPENDED) === '1' ? 'INACTIVE' : 'ACTIVE',
            'notes' => $this->nullable($notes, 500),
        ];

        if ($isNew) {
            $payload['customer_group_id'] = $this->defaultGroup()->id;
        }

        if ($tax['nitku'] !== null) {
            $payload['nitku'] = mb_substr($tax['nitku'], 0, 30);
        }

        return $payload;
    }

    /**
     * @return array<string,int>
     */
    private function termIds(): array
    {
        if ($this->termIds === null) {
            $this->termIds = PaymentTerm::query()->pluck('id', 'term_code')->all();

            if (!isset($this->termIds['COD'])) {
                $term = PaymentTerm::firstOrCreate(
                    ['term_code' => 'COD'],
                    [
                        'term_name' => 'Cash On Delivery',
                        'days' => 0,
                        'description' => 'Default payment term untuk import XML',
                        'status' => 'ACTIVE',
                    ]
                );
                $this->termIds['COD'] = $term->id;
            }
        }

        return $this->termIds;
    }

    private function defaultGroup(): CustomerGroup
    {
        if ($this->defaultGroup === null) {
            $this->defaultGroup = CustomerGroup::firstOrCreate(
                ['group_code' => 'GRP-001'],
                [
                    'group_name' => 'Distributor',
                    'description' => 'Default group untuk import customer XML',
                    'status' => 'ACTIVE',
                ]
            );
        }

        return $this->defaultGroup;
    }

    private function loadXml(string $path): SimpleXMLElement
    {
        if (!is_file($path)) {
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

    private function nullable(string $value, int $max): ?string
    {
        $value = $this->squish($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function squish(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? '' : $value;
    }
}
