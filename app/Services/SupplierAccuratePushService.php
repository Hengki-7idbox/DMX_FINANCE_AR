<?php

namespace App\Services;

use App\Models\PaymentTerm;
use App\Models\Supplier;
use RuntimeException;

/**
 * Kirim master vendor dari tab Supplier External ke Accurate Online.
 *
 * Alur: cek duplikat berdasarkan vendorNo (filter.no) -> bila belum ada
 * kirim ke vendor/save.do -> simpan accurate_id ke lokal. Vendor yang sudah
 * punya accurate_id tidak dikirim ulang.
 */
class SupplierAccuratePushService
{
    private const ACCURATE_TERM_NAMES = [
        'COD' => 'C.O.D',
        'NET7' => 'net 7',
        'NET14' => 'net 14',
        'NET15' => 'net 15',
        'NET21' => 'net 21',
        'NET30' => 'net 30',
        'NET45' => 'net 45',
        'NET60' => 'net 60',
    ];

    private AccurateApiClient $client;

    public function __construct(?AccurateApiClient $client = null)
    {
        $this->client = $client ?? new AccurateApiClient();
    }

    /**
     * @param  array<int,int|string>  $ids
     * @return array{processed:int,pushed:int,exists:int,skipped:int,failed:int,warnings:array<int,string>,results:array<int,array<string,mixed>>}
     */
    public function pushMany(array $ids): array
    {
        $this->assertConfigured();

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $suppliers = Supplier::with('paymentTerm')
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();

        $stats = [
            'processed' => 0,
            'pushed' => 0,
            'exists' => 0,
            'skipped' => 0,
            'failed' => 0,
            'warnings' => [],
            'results' => [],
        ];

        foreach ($suppliers as $index => $supplier) {
            $result = $this->pushSupplier($supplier);
            $stats['processed']++;

            $bucket = match ($result['status']) {
                'pushed' => 'pushed',
                'exists' => 'exists',
                'skipped' => 'skipped',
                default => 'failed',
            };
            $stats[$bucket]++;

            if (! $result['ok'] && count($stats['warnings']) < 100) {
                $stats['warnings'][] = $result['code'] . ': ' . $result['message'];
            }

            $stats['results'][] = $result;

            // Batas Accurate 8 request/detik; tiap vendor bisa memakai 2 request.
            if ($index < $suppliers->count() - 1) {
                usleep(130000);
            }
        }

        return $stats;
    }

    /**
     * @return array{ok:bool,status:string,id:int,code:string,accurate_id:?int,message:string}
     */
    public function pushOne(Supplier $supplier): array
    {
        $this->assertConfigured();
        $supplier->loadMissing('paymentTerm');

        return $this->pushSupplier($supplier);
    }

    /**
     * @return array{ok:bool,status:string,id:int,code:string,accurate_id:?int,message:string}
     */
    private function pushSupplier(Supplier $supplier): array
    {
        $code = trim((string) $supplier->supplier_code);

        if ($supplier->source_type !== Supplier::SOURCE_EXTERNAL) {
            return $this->result(false, 'skipped', $supplier, 'Hanya supplier tab External yang bisa dikirim ke Accurate Online.');
        }

        if ($supplier->accurate_id !== null) {
            $message = 'Sudah ada di Accurate Online (ID ' . $supplier->accurate_id . ').';
            $supplier->forceFill([
                'accurate_sync_status' => 'sent',
                'accurate_sync_message' => $message,
                'accurate_synced_at' => $supplier->accurate_synced_at ?? now(),
            ])->save();

            return $this->result(true, 'exists', $supplier, $message);
        }

        if ($code === '' || trim((string) $supplier->supplier_name) === '') {
            $message = 'Kode atau nama supplier kosong, tidak bisa dikirim.';
            $this->markFailed($supplier, $message);

            return $this->result(false, 'failed', $supplier, $message);
        }

        $existing = $this->findExistingVendor($code);
        if (! $existing['ok']) {
            $message = 'Gagal cek duplikat ke Accurate: ' . $existing['message'];
            $this->markFailed($supplier, $message);

            return $this->result(false, 'failed', $supplier, $message);
        }

        if ($existing['id'] !== null) {
            $supplier->forceFill([
                'accurate_id' => $existing['id'],
                'accurate_sync_status' => 'sent',
                'accurate_sync_message' => 'Sudah ada di Accurate Online (ID ' . $existing['id'] . ').',
                'accurate_synced_at' => now(),
            ])->save();

            return $this->result(true, 'exists', $supplier, 'Sudah ada di Accurate Online (ID ' . $existing['id'] . ').');
        }

        $payload = $this->buildPayload($supplier);
        $response = $this->client->post('/accurate/api/vendor/save.do', $payload);

        if (! ($response['ok'] ?? false)) {
            $message = 'Accurate menolak: ' . ($response['message'] ?? 'respons tidak dikenal.');
            $this->markFailed($supplier, $message);

            return $this->result(false, 'failed', $supplier, $message);
        }

        $doc = is_array($response['body']['d'] ?? null) ? $response['body']['d'] : [];
        $accurateId = isset($doc['id']) && is_numeric($doc['id']) ? (int) $doc['id'] : null;

        if ($accurateId === null) {
            // Sebagian respons hanya mengembalikan s=true; ambil ID lewat lookup kode.
            $lookup = $this->findExistingVendor($code);
            if ($lookup['ok'] && $lookup['id'] !== null) {
                $accurateId = $lookup['id'];
            }
        }

        if ($accurateId === null) {
            $message = 'Vendor tersimpan di Accurate tetapi ID tidak terbaca. Klik Kirim lagi untuk sinkron ID.';
            $this->markFailed($supplier, $message);

            return $this->result(false, 'failed', $supplier, $message);
        }

        $supplier->forceFill([
            'accurate_id' => $accurateId,
            'accurate_sync_status' => 'sent',
            'accurate_sync_message' => 'Berhasil dikirim ke Accurate Online (ID ' . $accurateId . ').',
            'accurate_synced_at' => now(),
        ])->save();

        return $this->result(true, 'pushed', $supplier, 'Berhasil dikirim ke Accurate Online.');
    }

    /**
     * Payload vendor/save.do berdasarkan field lokal supplier.
     *
     * @return array<string,mixed>
     */
    public function buildPayload(Supplier $supplier): array
    {
        $address = $this->joinAddress($supplier->address_line1, $supplier->address_line2);
        $taxAddress = trim((string) ($supplier->tax_address ?? ''));

        $payload = [
            'vendorNo' => trim((string) $supplier->supplier_code),
            'name' => trim((string) $supplier->supplier_name),
            'transDate' => now()->format('d/m/Y'),
            'defaultIncTax' => (bool) $supplier->default_inclusive_tax,
        ];

        $this->putString($payload, 'billStreet', $address);
        $this->putString($payload, 'billCity', $supplier->city);
        $this->putString($payload, 'billProvince', $supplier->state);
        $this->putString($payload, 'billZipCode', $supplier->zip_code);
        $this->putString($payload, 'billCountry', $supplier->country);

        if ($taxAddress !== '') {
            $payload['taxStreet'] = $taxAddress;
            $payload['taxSameAsBill'] = false;
        } elseif ($address !== '') {
            $payload['taxSameAsBill'] = true;
        }

        $this->putString($payload, 'currencyCode', $supplier->currency);
        $this->putString($payload, 'categoryName', $supplier->accurate_category);

        $termName = $this->accurateTermName($supplier->paymentTerm);
        $this->putString($payload, 'termName', $termName);

        $this->putString($payload, 'wpNumber', $supplier->tax_number);
        $this->putString($payload, 'wpName', $supplier->tax_name);
        $this->putString($payload, 'pkpNo', $supplier->nppkp);

        $this->putString($payload, 'description', $supplier->default_description);
        $this->putString($payload, 'notes', $supplier->notes);

        $this->putString($payload, 'email', $supplier->email);
        $this->putString($payload, 'fax', $supplier->fax);
        $this->putString($payload, 'website', $supplier->website);
        $this->putString($payload, 'workPhone', $supplier->phone);

        $contactName = trim((string) ($supplier->contact ?? ''));
        if ($contactName !== '') {
            $contact = ['name' => $contactName];
            $this->putString($contact, 'email', $supplier->email);
            $this->putString($contact, 'fax', $supplier->fax);
            $this->putString($contact, 'website', $supplier->website);
            $this->putString($contact, 'workPhone', $supplier->phone);
            $payload['detailContact'] = [$contact];
        }

        $payableAccount = trim((string) ($supplier->payable_account ?? ''));
        if ($payableAccount !== '') {
            $payload['vendorPayableAccountListNo'] = [$payableAccount];
        }

        return $payload;
    }

    /**
     * @return array{ok:bool,id:?int,message:?string}
     */
    private function findExistingVendor(string $code): array
    {
        $response = $this->client->get('/accurate/api/vendor/list.do', [
            'filter.no.op' => 'EQUAL',
            'filter.no.val' => $code,
            'fields' => 'id,name,vendorNo',
            'sp.pageSize' => 5,
            'sp.page' => 1,
        ]);

        if (! ($response['ok'] ?? false)) {
            return [
                'ok' => false,
                'id' => null,
                'message' => $response['message'] ?? 'respons tidak dikenal.',
            ];
        }

        $rows = is_array($response['body']['d'] ?? null) ? $response['body']['d'] : [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['id'])) {
                continue;
            }

            $rowNo = trim((string) ($row['vendorNo'] ?? ''));
            if ($rowNo === '' || strcasecmp($rowNo, $code) === 0) {
                return ['ok' => true, 'id' => (int) $row['id'], 'message' => null];
            }
        }

        return ['ok' => true, 'id' => null, 'message' => null];
    }

    private function accurateTermName(?PaymentTerm $term): ?string
    {
        if (! $term) {
            return null;
        }

        $code = strtoupper(trim((string) $term->term_code));
        if (isset(self::ACCURATE_TERM_NAMES[$code])) {
            return self::ACCURATE_TERM_NAMES[$code];
        }

        $name = trim((string) $term->term_name);

        return $name !== '' ? $name : null;
    }

    private function joinAddress(?string $line1, ?string $line2): string
    {
        return trim(implode(' ', array_filter(
            [trim((string) $line1), trim((string) $line2)],
            fn (string $value) => $value !== ''
        )));
    }

    /**
     * @param  array<string,mixed>  $payload
     */
    private function putString(array &$payload, string $key, mixed $value): void
    {
        $text = trim((string) ($value ?? ''));
        if ($text !== '') {
            $payload[$key] = $text;
        }
    }

    private function markFailed(Supplier $supplier, string $message): void
    {
        $supplier->forceFill([
            'accurate_sync_status' => 'failed',
            'accurate_sync_message' => mb_substr($message, 0, 1000),
        ])->save();
    }

    /**
     * @return array{ok:bool,status:string,id:int,code:string,accurate_id:?int,message:string}
     */
    private function result(bool $ok, string $status, Supplier $supplier, string $message): array
    {
        return [
            'ok' => $ok,
            'status' => $status,
            'id' => (int) $supplier->id,
            'code' => (string) $supplier->supplier_code,
            'accurate_id' => $supplier->accurate_id !== null ? (int) $supplier->accurate_id : null,
            'message' => $message,
        ];
    }

    private function assertConfigured(): void
    {
        if (! $this->client->configured()) {
            throw new RuntimeException('API Token dan Signature Secret Accurate belum diisi di Settings.');
        }
    }
}
