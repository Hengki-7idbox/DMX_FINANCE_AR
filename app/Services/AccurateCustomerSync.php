<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PaymentTerm;
use RuntimeException;

/**
 * Menarik customer dari Accurate Online lalu menyimpannya ke tab External.
 *
 * Dua mode:
 *   - cepat  : hanya field dari endpoint list (nama, kontak, NPWP, status).
 *   - lengkap: tambah detail per customer (alamat & termin), diproses per chunk.
 *
 * Aturan aman: data lama tidak dihapus dan tidak ditimpa null.
 */
class AccurateCustomerSync
{
    public const PAGE_SIZE = 100;
    public const MAX_PAGES = 50;
    public const DETAIL_CHUNK = 20;

    private const LIST_FIELDS = 'id,customerNo,name,email,mobilePhone,workPhone,fax,npwpNo,nitku,wpType,category,suspended';

    /** @var array<string,int> */
    private array $groupIds = [];

    private ?int $codTermId = null;

    public function __construct(private AccurateApiClient $client)
    {
    }

    public function configured(): bool
    {
        return $this->client->configured();
    }

    /**
     * Tarik seluruh customer dari Accurate Online (endpoint list, paginasi).
     *
     * @return array<int,array<string,mixed>>
     */
    public function listAll(): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('API Token dan Signature Secret Accurate belum diisi di Settings.');
        }

        $all = [];
        $page = 1;
        $pageCount = 1;

        do {
            $result = $this->client->get('/accurate/api/customer/list.do', [
                'sp.pageSize' => self::PAGE_SIZE,
                'sp.page' => $page,
                'fields' => self::LIST_FIELDS,
            ]);

            if (! ($result['ok'] ?? false)) {
                throw new RuntimeException(
                    'Gagal menarik daftar customer Accurate: ' . ($result['message'] ?? 'respons tidak dikenal')
                );
            }

            foreach (($result['body']['d'] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $code = trim((string) ($row['customerNo'] ?? ''));
                if ($code === '') {
                    continue;
                }

                $all[$code] = $row;
            }

            $pageCount = (int) ($result['body']['sp']['pageCount'] ?? 1);
            $page++;

            usleep(150000);
        } while ($page <= $pageCount && $page <= self::MAX_PAGES);

        if ($all === []) {
            throw new RuntimeException('Accurate tidak mengembalikan daftar customer.');
        }

        return array_values($all);
    }

    /**
     * Simpan satu potongan customer (upsert berdasarkan kode).
     *
     * @param  array<int,array<string,mixed>>  $rows
     * @return array{processed:int,created:int,updated:int,unchanged:int,skipped:int,warnings:array<int,string>}
     */
    public function applyChunk(array $rows, bool $withDetail = false): array
    {
        $stats = [
            'processed' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'warnings' => [],
        ];

        $codes = [];
        foreach ($rows as $row) {
            $code = trim((string) ($row['customerNo'] ?? ''));
            if ($code !== '' && mb_strlen($code) <= 100) {
                $codes[$code] = true;
            }
        }

        $existing = [];
        if ($codes !== []) {
            $existing = Customer::withTrashed()
                ->where('source_type', Customer::SOURCE_EXTERNAL)
                ->whereIn('customer_code', array_keys($codes))
                ->get()
                ->keyBy('customer_code')
                ->all();
        }

        foreach ($rows as $row) {
            $code = trim((string) ($row['customerNo'] ?? ''));

            if ($code === '' || mb_strlen($code) > 100) {
                $stats['processed']++;
                $stats['skipped']++;
                $this->warn($stats, 'Baris tanpa Customer No. / kode > 100 karakter dilewati.');

                continue;
            }

            $name = $this->squish((string) ($row['name'] ?? ''));
            if ($name === '') {
                $stats['processed']++;
                $stats['skipped']++;
                $this->warn($stats, "Customer {$code}: nama kosong, dilewati.");

                continue;
            }

            $detail = null;
            if ($withDetail) {
                $detail = $this->detail((int) ($row['id'] ?? 0));
            }

            $current = $existing[$code] ?? null;
            $payload = $this->payload($row, $detail, $current, $code);

            if ($current === null) {
                $created = Customer::create($payload + [
                    'source_type' => Customer::SOURCE_EXTERNAL,
                    'customer_code' => $code,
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

        return $stats;
    }

    public function detail(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        usleep(120000);

        $result = $this->client->get('/accurate/api/customer/detail.do', ['id' => $id]);
        if (! ($result['ok'] ?? false)) {
            return null;
        }

        $detail = $result['body']['d'] ?? null;

        return is_array($detail) ? $detail : null;
    }

    /**
     * @param  array<string,mixed>  $row
     * @param  array<string,mixed>|null  $detail
     * @return array<string,mixed>
     */
    private function payload(array $row, ?array $detail, ?Customer $current, string $code): array
    {
        $wpType = mb_strtoupper(trim((string) ($row['wpType'] ?? '')));
        $type = $wpType === 'NPWP' ? 'CORPORATE' : 'RETAIL';

        $payload = [
            'customer_name' => mb_substr($this->squish((string) ($row['name'] ?? '')), 0, 255),
            'status' => ! empty($row['suspended']) ? 'INACTIVE' : 'ACTIVE',
        ];

        $email = $this->squish((string) ($row['email'] ?? ''));
        if ($email !== '') {
            $payload['email'] = mb_substr($email, 0, 255);
        }

        $phone = $this->firstNonEmpty([
            $row['mobilePhone'] ?? null,
            $row['workPhone'] ?? null,
            $row['fax'] ?? null,
        ]);
        if ($phone !== null) {
            $payload['phone'] = mb_substr($phone, 0, 255);
        }

        $tax = CustomerXmlImporter::normalizeTin((string) ($row['npwpNo'] ?? ''), $code);
        if (in_array($tax['status'], ['valid', 'pad20', 'npwp15', 'nitku'], true)) {
            $payload['tax_number'] = mb_substr((string) $tax['tax_number'], 0, 30);
        }

        $nitku = $this->squish((string) ($row['nitku'] ?? ''));
        if ($nitku !== '') {
            $payload['nitku'] = mb_substr($nitku, 0, 30);
        }

        if ($current === null) {
            $payload['customer_type'] = $type;
            $payload['customer_group_id'] = $this->groupIdForType($type);
            $payload['payment_term_id'] = $this->codTermId();
            $payload['credit_limit'] = 0;
        }

        if ($detail !== null) {
            $street = $this->squish((string) ($detail['billStreet'] ?? ''));
            if ($street === '') {
                $street = $this->squish((string) ($detail['taxStreet'] ?? ''));
            }
            if ($street !== '') {
                $payload['address'] = mb_substr($street, 0, 500);
            }

            $city = $this->squish((string) ($detail['billCity'] ?? ''));
            if ($city === '') {
                $city = $this->squish((string) ($detail['taxCity'] ?? ''));
            }
            if ($city !== '') {
                $payload['city'] = mb_substr($city, 0, 100);
            }

            $term = $detail['term'] ?? null;
            if (is_array($term)) {
                $termId = $this->termIdFrom($term);
                if ($termId !== null) {
                    $payload['payment_term_id'] = $termId;
                }
            }
        }

        return $payload;
    }

    private function groupIdForType(string $type): int
    {
        if (isset($this->groupIds[$type])) {
            return $this->groupIds[$type];
        }

        $code = $type === 'CORPORATE' ? 'GRP-002' : 'GRP-003';
        $name = $type === 'CORPORATE' ? 'Corporate' : 'Retail';

        $group = CustomerGroup::firstOrCreate(
            ['group_code' => $code],
            ['group_name' => $name, 'description' => 'Dibuat otomatis oleh sync Accurate Online', 'status' => 'ACTIVE']
        );

        return $this->groupIds[$type] = $group->id;
    }

    private function codTermId(): int
    {
        if ($this->codTermId === null) {
            $term = PaymentTerm::firstOrCreate(
                ['term_code' => 'COD'],
                ['term_name' => 'Cash On Delivery', 'days' => 0, 'description' => 'Default sync Accurate Online', 'status' => 'ACTIVE']
            );
            $this->codTermId = $term->id;
        }

        return $this->codTermId;
    }

    /**
     * @param  array<string,mixed>  $term
     */
    private function termIdFrom(array $term): ?int
    {
        $name = trim((string) ($term['name'] ?? ''));
        $netDays = isset($term['netDays']) ? (int) $term['netDays'] : null;

        $terms = PaymentTerm::query()->get(['id', 'term_name', 'days']);
        if ($terms->isEmpty()) {
            return null;
        }

        foreach ($terms as $row) {
            if ($name !== '' && strcasecmp((string) $row->term_name, $name) === 0) {
                return (int) $row->id;
            }
        }

        if ($netDays === null && preg_match('/(\d+)/', $name, $match) === 1) {
            $netDays = (int) $match[1];
        }

        if ($netDays === null) {
            return null;
        }

        $bestId = null;
        $bestDiff = null;

        foreach ($terms as $row) {
            $diff = abs((int) $row->days - $netDays);
            if ($bestDiff === null || $diff < $bestDiff) {
                $bestDiff = $diff;
                $bestId = (int) $row->id;
            }
        }

        // Jangan menebak terlalu jauh (mis. termin khusus 90 hari).
        return ($bestDiff !== null && $bestDiff <= 15) ? $bestId : null;
    }

    /**
     * @param  array<int,mixed>  $values
     */
    private function firstNonEmpty(array $values): ?string
    {
        foreach ($values as $value) {
            if (! is_scalar($value)) {
                continue;
            }
            $text = $this->squish((string) $value);
            if ($text !== '') {
                return $text;
            }
        }

        return null;
    }

    private function squish(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? '' : $value;
    }

    /**
     * @param  array{warnings:array<int,string>}  $stats
     */
    private function warn(array &$stats, string $message): void
    {
        if (count($stats['warnings']) < 20) {
            $stats['warnings'][] = $message;
        }
    }
}
