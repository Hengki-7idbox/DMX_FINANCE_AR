<?php

namespace App\Services;

use App\Models\ExternalReceiveItem;
use App\Models\ExternalReceiveItemLine;
use App\Models\Setting;
use App\Models\Supplier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ExternalReceiveItemService
{
    private const CACHE_EXISTING = 'accurate.external-receive-items.existing';

    /** Batas aman Accurate: 8 request/detik & 8 paralel. */
    private const CONCURRENCY = 6;

    /** Jumlah dokumen per request bulk-save. */
    private const DOCS_PER_REQUEST = 4;

    private const ITEM_CHUNK = 40;

    public function __construct(
        private readonly AccurateApiClient $client,
        private readonly ExternalReceiveItemXmlParser $parser,
    ) {
    }

    /**
     * Baca XML Purchase Receive Item, simpan/upsert dokumen + baris ke lokal,
     * cek duplikat ke Accurate (vendorNo + receiveNumber), dan cek master unit.
     *
     * Metode ini TIDAK mengirim dokumen ke Accurate Online.
     *
     * @return array<string,mixed>
     */
    public function import(string $path, ?string $originalFilename = null, ?int $userId = null): array
    {
        $parsed = $this->parser->parseFile($path);
        $documents = $parsed['documents'];

        $itemNos = [];
        foreach ($documents as $doc) {
            foreach ($doc['lines'] as $line) {
                $no = trim((string) ($line['item_no'] ?? ''));
                if ($no !== '') {
                    $itemNos[$no] = true;
                }
            }
        }

        $itemResult = $this->fetchItemMaster(array_keys($itemNos));
        $existingResult = $this->fetchExistingNumbers(true);
        $existingMap = $existingResult['ok'] ? $existingResult['numbers'] : [];
        $vendorNames = $this->vendorNameMap(array_values(array_unique(array_map(
            fn (array $doc) => (string) ($doc['vendor_no'] ?? ''),
            $documents
        ))));

        $now = now();
        $newCount = 0;
        $existsCount = 0;
        $submittedCount = 0;
        $warningLines = 0;
        $processedIds = [];
        $lineRows = [];

        DB::transaction(function () use (
            $documents,
            $existingResult,
            $existingMap,
            $itemResult,
            $vendorNames,
            $now,
            $originalFilename,
            &$newCount,
            &$existsCount,
            &$submittedCount,
            &$warningLines,
            &$processedIds,
            &$lineRows
        ) {
            $receiveNumbers = array_values(array_unique(array_map(
                fn (array $doc) => (string) ($doc['receive_number'] ?? ''),
                $documents
            )));

            $localMap = [];
            foreach (array_chunk($receiveNumbers, 500) as $chunk) {
                foreach (ExternalReceiveItem::query()->whereIn('receive_number', $chunk)->get() as $local) {
                    $localMap[$this->key($local->vendor_no, $local->receive_number)] = $local;
                }
            }

            foreach ($documents as $doc) {
                $vendorNo = trim((string) ($doc['vendor_no'] ?? ''));
                $receiveNumber = trim((string) ($doc['receive_number'] ?? ''));
                $key = $this->key($vendorNo, $receiveNumber);
                $local = $localMap[$key] ?? null;
                $accurate = $existingMap[$key] ?? null;

                $status = ExternalReceiveItem::STATUS_NEW;
                $message = null;
                $accurateId = null;
                $accurateNumber = null;

                if ($existingResult['ok']) {
                    if ($local && $local->status === ExternalReceiveItem::STATUS_SUBMITTED) {
                        $status = ExternalReceiveItem::STATUS_SUBMITTED;
                        $accurateId = $accurate['id'] ?? $local->accurate_id;
                        $accurateNumber = $accurate['number'] ?? $local->accurate_number;
                    } elseif ($accurate !== null) {
                        $status = ExternalReceiveItem::STATUS_EXISTS;
                        $accurateId = $accurate['id'] ?? null;
                        $accurateNumber = $accurate['number'] ?? null;
                        $message = 'Dokumen sudah ada di Accurate Online (' . ($accurate['number'] ?? '-') . ').';
                    }
                } elseif ($local && $local->status === ExternalReceiveItem::STATUS_SUBMITTED) {
                    $status = ExternalReceiveItem::STATUS_SUBMITTED;
                    $accurateId = $local->accurate_id;
                    $accurateNumber = $local->accurate_number;
                } elseif ($local && in_array($local->status, [ExternalReceiveItem::STATUS_EXISTS, ExternalReceiveItem::STATUS_EXISTS_DIFF], true)) {
                    // Cek duplikat gagal: jangan buka kunci dokumen yang sebelumnya sudah ada di Accurate.
                    $status = $local->status;
                    $accurateId = $local->accurate_id;
                    $accurateNumber = $local->accurate_number;
                    $message = $local->message;
                }

                $linePayloadRows = [];
                $warningCount = 0;
                foreach ($doc['lines'] as $line) {
                    $item = $itemResult['items'][$this->normalize($line['item_no'])] ?? null;
                    $validation = $this->validateLineUnit(
                        $line,
                        $item,
                        $itemResult['ok'] ? null : $itemResult['message']
                    );

                    if ($validation['warning'] !== null) {
                        $warningCount++;
                        $warningLines++;
                    }

                    $linePayloadRows[] = [
                        'line_no' => $line['line_no'],
                        'key_id' => $line['key_id'],
                        'item_no' => $line['item_no'],
                        'description' => $line['description'],
                        'quantity' => $line['quantity'],
                        'item_unit' => $line['item_unit'],
                        'unit_ratio' => $line['unit_ratio'],
                        'bruto_unit_price' => $line['bruto_unit_price'],
                        'unit_price' => $line['unit_price'],
                        'disc_percent' => $line['disc_percent'],
                        'warehouse_id' => $line['warehouse_id'],
                        'accurate_unit_info' => $validation['info'],
                        'validation_warning' => $validation['warning'],
                        'raw_data' => $this->encodeJson($line['raw_data']),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                $attributes = [
                    'vendor_no' => $vendorNo,
                    'vendor_name' => $vendorNames[$this->normalize($vendorNo)] ?? null,
                    'receive_number' => $receiveNumber,
                    'transaction_id' => $doc['transaction_id'],
                    'sequence_no' => $doc['sequence_no'],
                    'trans_date' => $doc['trans_date'],
                    'ship_date' => $doc['ship_date'],
                    'tax_date' => $doc['tax_date'],
                    'currency_code' => $doc['currency_code'],
                    'rate' => $doc['rate'],
                    'taxable' => $doc['taxable'],
                    'inclusive_tax' => $doc['inclusive_tax'],
                    'tax1_code' => $doc['tax1_code'],
                    'tax2_code' => $doc['tax2_code'],
                    'tax1_rate' => $doc['tax1_rate'],
                    'tax2_rate' => $doc['tax2_rate'],
                    'payment_term_name' => $doc['payment_term_name'],
                    'warehouse_name' => $doc['warehouse_name'],
                    'description' => $doc['description'],
                    'total_amount' => $doc['total_amount'],
                    'cash_discount' => $doc['cash_discount'],
                    'cash_disc_percent' => $doc['cash_disc_percent'],
                    'po_number' => $doc['po_number'],
                    'ap_account' => $doc['ap_account'],
                    'fob' => $doc['fob'],
                    'branch_code' => $doc['branch_code'],
                    'status' => $status,
                    'warning_count' => $warningCount,
                    'accurate_id' => $accurateId,
                    'accurate_number' => $accurateNumber,
                    'accurate_status' => $status === ExternalReceiveItem::STATUS_SUBMITTED
                        ? ($local?->accurate_status)
                        : null,
                    'message' => $message,
                    'payload' => $status === ExternalReceiveItem::STATUS_SUBMITTED ? $local?->payload : null,
                    'response' => $status === ExternalReceiveItem::STATUS_SUBMITTED ? $local?->response : null,
                    // Data XML baru di-upload: hasil perbandingan item lama tidak berlaku lagi.
                    'compare_data' => $status === ExternalReceiveItem::STATUS_SUBMITTED
                        ? $local?->compare_data
                        : ($existingResult['ok'] ? null : $local?->compare_data),
                    'compared_at' => $status === ExternalReceiveItem::STATUS_SUBMITTED
                        ? $local?->compared_at
                        : ($existingResult['ok'] ? null : $local?->compared_at),
                    'raw_data' => $this->encodeJson($doc['raw_data']),
                    'source_file' => $originalFilename,
                    'uploaded_at' => $now,
                    'submitted_at' => $status === ExternalReceiveItem::STATUS_SUBMITTED ? $local?->submitted_at : null,
                ];

                if ($local) {
                    $local->fill($attributes);
                    $local->save();
                    $model = $local;
                } else {
                    $model = ExternalReceiveItem::create($attributes);
                }

                $processedIds[] = $model->id;

                foreach ($linePayloadRows as $row) {
                    $row['external_receive_item_id'] = $model->id;
                    $lineRows[] = $row;
                }

                if ($status === ExternalReceiveItem::STATUS_EXISTS) {
                    $existsCount++;
                } elseif ($status === ExternalReceiveItem::STATUS_SUBMITTED) {
                    $submittedCount++;
                } else {
                    $newCount++;
                }
            }

            foreach (array_chunk($processedIds, 500) as $chunk) {
                ExternalReceiveItemLine::query()->whereIn('external_receive_item_id', $chunk)->delete();
            }

            foreach (array_chunk($lineRows, 500) as $chunk) {
                DB::table('external_receive_item_lines')->insert($chunk);
            }
        });

        return [
            'total_add' => count($documents),
            'ignored_del' => $parsed['ignored_del_count'],
            'new' => $newCount,
            'exists' => $existsCount,
            'submitted_preserved' => $submittedCount,
            'warning_lines' => $warningLines,
            'duplicate_check_ok' => $existingResult['ok'],
            'duplicate_check_message' => $existingResult['message'],
            'item_check_ok' => $itemResult['ok'],
            'item_check_message' => $itemResult['message'],
        ];
    }

    /**
     * Susun payload receive-item/save.do dari data XML apa adanya (tanpa mapping/konversi).
     * Gudang memakai setting accurate_warehouse_name karena nama gudang di XML
     * (mis. "CENTRE") tidak ada di Accurate Online.
     *
     * @return array<string,mixed>
     */
    public function buildPayload(ExternalReceiveItem $item): array
    {
        $item->loadMissing('lines');
        $headerRaw = $this->decodeRaw($item->raw_data);

        $detailItems = [];
        $useTax1 = (bool) ($item->taxable && $this->notEmpty($item->tax1_code));
        $useTax2 = (bool) ($item->taxable && $this->notEmpty($item->tax2_code));
        $warehouseName = trim((string) Setting::get('accurate_warehouse_name', 'Utama'));
        if ($warehouseName === '') {
            $warehouseName = 'Utama';
        }

        foreach ($item->lines as $line) {
            $lineRaw = $this->decodeRaw($line->raw_data);
            $row = [
                'itemNo' => $line->item_no,
                'quantity' => (float) $line->quantity,
                'itemUnitName' => $line->item_unit,
                'unitPrice' => (float) $line->unit_price,
                'useTax1' => $useTax1,
                'useTax2' => $useTax2,
                'useTax3' => false,
            ];

            if ($this->notEmpty($line->description)) {
                $row['detailName'] = $line->description;
            }

            // Gudang Accurate Online diambil dari settings (default "Utama");
            // WAREHOUSEID XML (mis. "CENTRE") hanya disimpan untuk audit lokal.
            $row['warehouseName'] = $warehouseName;

            $discRaw = trim((string) ($lineRaw['ITEMDISCPC'] ?? ''));
            if ($discRaw !== '') {
                $row['itemDiscPercent'] = $discRaw;
            } elseif ($line->disc_percent !== null && (float) $line->disc_percent != 0.0) {
                $row['itemDiscPercent'] = $this->formatNumber((float) $line->disc_percent);
            }

            $detailItems[] = $row;
        }

        $payload = [
            'receiveNumber' => $item->receive_number,
            'transDate' => $item->trans_date?->format('d/m/Y') ?? '',
            'vendorNo' => $item->vendor_no,
            'currencyCode' => $item->currency_code ?: 'IDR',
            'rate' => (float) ($item->rate ?: 1),
            'taxable' => (bool) $item->taxable,
            'inclusiveTax' => (bool) $item->inclusive_tax,
            'detailItem' => $detailItems,
        ];

        if ($this->notEmpty($item->payment_term_name)) {
            $payload['paymentTermName'] = $item->payment_term_name;
        }

        if ($item->ship_date) {
            $payload['shipDate'] = $item->ship_date->format('d/m/Y');
        }

        if ($this->notEmpty($item->description)) {
            $payload['description'] = $item->description;
        }

        $cashPercent = trim((string) ($headerRaw['CASHDISCPC'] ?? ''));
        if ($cashPercent !== '') {
            $payload['cashDiscPercent'] = $cashPercent;
        } elseif ($item->cash_disc_percent !== null && (float) $item->cash_disc_percent != 0.0) {
            $payload['cashDiscPercent'] = $this->formatNumber((float) $item->cash_disc_percent);
        }

        if ((float) $item->cash_discount != 0.0) {
            $payload['cashDiscount'] = (float) $item->cash_discount;
        }

        if ($this->notEmpty($item->fob)) {
            $payload['fobName'] = $item->fob;
        }

        return $payload;
    }

    /**
     * Bandingkan item dokumen lokal (XML) dengan dokumen yang sudah ada di Accurate Online.
     * Status hasil: exists (sama) atau exists_diff (ada selisih item).
     *
     * @return array{ok:bool,status:string,message:string,compare:array<string,mixed>,diff_count:int}
     */
    public function compareExisting(ExternalReceiveItem $item, bool $force = false): array
    {
        if (! in_array($item->status, [ExternalReceiveItem::STATUS_EXISTS, ExternalReceiveItem::STATUS_EXISTS_DIFF], true)) {
            return [
                'ok' => false,
                'status' => (string) $item->status,
                'message' => 'Hanya dokumen berstatus Sudah Ada yang bisa dibandingkan itemnya.',
                'compare' => [],
                'diff_count' => 0,
            ];
        }

        if (! $force && $item->compared_at !== null) {
            $cached = $this->decodeRaw($item->compare_data);

            return [
                'ok' => true,
                'status' => (string) $item->status,
                'message' => (string) ($item->message ?? ''),
                'compare' => $cached,
                'diff_count' => (int) ($cached['diff_count'] ?? 0),
            ];
        }

        $accurateId = $item->accurate_id !== null ? (int) $item->accurate_id : null;
        if ($accurateId === null) {
            $existing = $this->fetchExistingNumbers(true);
            if ($existing['ok']) {
                $found = $existing['numbers'][$this->key($item->vendor_no, $item->receive_number)] ?? null;
                if (is_array($found) && isset($found['id'])) {
                    $accurateId = (int) $found['id'];
                }
            }
        }

        if ($accurateId === null) {
            return [
                'ok' => false,
                'status' => (string) $item->status,
                'message' => 'ID dokumen Accurate belum tersimpan. Upload ulang file XML untuk menyegarkan data duplikat.',
                'compare' => [],
                'diff_count' => 0,
            ];
        }

        $result = $this->getWithRetry('/accurate/api/receive-item/detail.do', ['id' => $accurateId]);
        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'status' => (string) $item->status,
                'message' => 'Gagal mengambil detail dokumen dari Accurate: ' . ($result['message'] ?? 'tidak diketahui'),
                'compare' => [],
                'diff_count' => 0,
            ];
        }

        $detail = $result['body']['d'] ?? [];
        if (! is_array($detail)) {
            $detail = [];
        }

        $accurateLines = [];
        foreach (($detail['detailItem'] ?? []) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $unit = $row['itemUnit'] ?? $row['itemUnitName'] ?? null;
            if (is_array($unit)) {
                $unit = $unit['name'] ?? '';
            }

            $itemNo = $row['item']['no'] ?? $row['itemNo'] ?? '';
            $discRaw = $row['itemDiscPercent'] ?? null;
            $disc = is_numeric($discRaw) ? (float) $discRaw : 0.0;

            $accurateLines[] = [
                'line_no' => (int) ($row['seq'] ?? ($index + 1)),
                'item_no' => trim((string) $itemNo),
                'quantity' => (float) ($row['quantity'] ?? 0),
                'item_unit' => trim((string) $unit),
                'unit_price' => (float) ($row['unitPrice'] ?? 0),
                'disc_percent' => $disc,
            ];
        }

        $item->loadMissing('lines');
        $xmlLines = [];
        foreach ($item->lines as $line) {
            $xmlLines[] = [
                'line_no' => (int) $line->line_no,
                'item_no' => trim((string) $line->item_no),
                'quantity' => (float) $line->quantity,
                'item_unit' => trim((string) ($line->item_unit ?? '')),
                'unit_price' => (float) $line->unit_price,
                'disc_percent' => (float) ($line->disc_percent ?? 0),
            ];
        }

        $diffs = $this->diffLines($xmlLines, $accurateLines);
        $diffCount = count($diffs);
        $accurateNumber = trim((string) ($detail['number'] ?? $item->accurate_number ?? ''));
        $comparedAt = now();

        $compareData = [
            'compared_at' => $comparedAt->toDateTimeString(),
            'accurate_id' => $accurateId,
            'accurate_number' => $accurateNumber !== '' ? $accurateNumber : null,
            'xml_line_count' => count($xmlLines),
            'accurate_line_count' => count($accurateLines),
            'diff_count' => $diffCount,
            'diffs' => $diffs,
        ];

        if ($diffCount > 0) {
            $item->status = ExternalReceiveItem::STATUS_EXISTS_DIFF;
            $item->message = 'Dokumen sudah ada di Accurate Online (' . ($accurateNumber !== '' ? $accurateNumber : '-')
                . ') tetapi item berbeda (' . $diffCount . ' selisih).';
        } else {
            $item->status = ExternalReceiveItem::STATUS_EXISTS;
            $item->message = 'Dokumen sudah ada di Accurate Online (' . ($accurateNumber !== '' ? $accurateNumber : '-')
                . ') dan item sama.';
        }

        $item->accurate_id = $accurateId;
        if ($accurateNumber !== '') {
            $item->accurate_number = $accurateNumber;
        }
        $item->compare_data = $this->encodeJson($compareData);
        $item->compared_at = $comparedAt;
        $item->save();

        return [
            'ok' => true,
            'status' => (string) $item->status,
            'message' => (string) $item->message,
            'compare' => $compareData,
            'diff_count' => $diffCount,
        ];
    }

    /**
     * Cek item untuk beberapa dokumen berstatus Sudah Ada (diproses berurutan dengan jeda rate limit).
     *
     * @param  array<int,int>  $ids
     * @return array{ok:bool,results:array<int,array<string,mixed>>,compared:int,different:int,failed:int}
     */
    public function compareMany(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $items = ExternalReceiveItem::query()->whereIn('id', $ids)->get()->keyBy('id');

        $results = [];
        $compared = 0;
        $different = 0;
        $failed = 0;
        $called = 0;

        foreach ($ids as $id) {
            $item = $items->get($id);
            if (! $item) {
                $failed++;
                $results[] = [
                    'id' => $id,
                    'receive_number' => null,
                    'ok' => false,
                    'status' => null,
                    'diff_count' => 0,
                    'message' => 'Data tidak ditemukan.',
                ];
                continue;
            }

            if (! $item->canCompare()) {
                $failed++;
                $results[] = [
                    'id' => $id,
                    'receive_number' => $item->receive_number,
                    'ok' => false,
                    'status' => $item->status,
                    'diff_count' => 0,
                    'message' => 'Dokumen ini tidak bisa dibandingkan (bukan status Sudah Ada / ID Accurate belum ada).',
                ];
                continue;
            }

            if ($called > 0) {
                usleep(150000);
            }
            $called++;

            $res = $this->compareExisting($item, true);
            if ($res['ok']) {
                $compared++;
                if ($res['status'] === ExternalReceiveItem::STATUS_EXISTS_DIFF) {
                    $different++;
                }
            } else {
                $failed++;
            }

            $results[] = [
                'id' => $item->id,
                'receive_number' => $item->receive_number,
                'ok' => $res['ok'],
                'status' => $res['status'],
                'diff_count' => (int) $res['diff_count'],
                'message' => $res['message'],
            ];
        }

        return [
            'ok' => true,
            'results' => $results,
            'compared' => $compared,
            'different' => $different,
            'failed' => $failed,
        ];
    }

    /**
     * @param  array<int,array<string,mixed>>  $xmlLines
     * @param  array<int,array<string,mixed>>  $accurateLines
     * @return array<int,array<string,mixed>>
     */
    private function diffLines(array $xmlLines, array $accurateLines): array
    {
        $diffs = [];
        $matched = [];

        foreach ($xmlLines as $xmlLine) {
            $matchIndex = null;
            foreach ($accurateLines as $index => $accurateLine) {
                if (isset($matched[$index])) {
                    continue;
                }
                if (strcasecmp((string) $accurateLine['item_no'], (string) $xmlLine['item_no']) === 0) {
                    $matchIndex = $index;
                    break;
                }
            }

            if ($matchIndex === null) {
                $diffs[] = [
                    'type' => 'missing_in_accurate',
                    'item_no' => $xmlLine['item_no'],
                    'xml' => $xmlLine,
                    'accurate' => null,
                    'changes' => [],
                ];
                continue;
            }

            $matched[$matchIndex] = true;
            $accurateLine = $accurateLines[$matchIndex];
            $changes = [];

            if (abs((float) $xmlLine['quantity'] - (float) $accurateLine['quantity']) > 0.000001) {
                $changes['quantity'] = [
                    'label' => 'Qty',
                    'xml' => $this->formatNumber((float) $xmlLine['quantity']),
                    'accurate' => $this->formatNumber((float) $accurateLine['quantity']),
                ];
            }

            if (strcasecmp((string) $xmlLine['item_unit'], (string) $accurateLine['item_unit']) !== 0) {
                $changes['item_unit'] = [
                    'label' => 'Satuan',
                    'xml' => (string) $xmlLine['item_unit'],
                    'accurate' => (string) $accurateLine['item_unit'],
                ];
            }

            if (abs((float) $xmlLine['unit_price'] - (float) $accurateLine['unit_price']) > 0.0001) {
                $changes['unit_price'] = [
                    'label' => 'Harga',
                    'xml' => $this->formatNumber((float) $xmlLine['unit_price']),
                    'accurate' => $this->formatNumber((float) $accurateLine['unit_price']),
                ];
            }

            if (abs((float) $xmlLine['disc_percent'] - (float) $accurateLine['disc_percent']) > 0.0001) {
                $changes['disc_percent'] = [
                    'label' => 'Diskon %',
                    'xml' => $this->formatNumber((float) $xmlLine['disc_percent']),
                    'accurate' => $this->formatNumber((float) $accurateLine['disc_percent']),
                ];
            }

            if ($changes !== []) {
                $diffs[] = [
                    'type' => 'changed',
                    'item_no' => $xmlLine['item_no'],
                    'xml' => $xmlLine,
                    'accurate' => $accurateLine,
                    'changes' => $changes,
                ];
            }
        }

        foreach ($accurateLines as $index => $accurateLine) {
            if (! isset($matched[$index])) {
                $diffs[] = [
                    'type' => 'extra_in_accurate',
                    'item_no' => $accurateLine['item_no'],
                    'xml' => null,
                    'accurate' => $accurateLine,
                    'changes' => [],
                ];
            }
        }

        return $diffs;
    }

    /**
     * Kirim draft ke Accurate Online lewat bulk-save per 4 dokumen.
     *
     * @param  array<int,int>  $ids
     * @return array{ok:bool,message:?string,results:array<int,array>,skipped:array<int,array>}
     */
    public function submitDrafts(array $ids, bool $refreshExisting = true): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $items = ExternalReceiveItem::with('lines')->whereIn('id', $ids)->get()->keyBy('id');

        $skipped = [];
        $candidates = [];

        foreach ($ids as $id) {
            $item = $items->get($id);
            if (! $item) {
                continue;
            }

            if (! $item->canSubmit()) {
                $skipped[] = [
                    'id' => $item->id,
                    'receive_number' => $item->receive_number,
                    'message' => $item->isReadOnly()
                        ? 'Dokumen sudah ada/terkirim, tidak dikirim ulang.'
                        : 'Dokumen tidak siap dikirim.',
                ];
                continue;
            }

            if (trim((string) $item->vendor_no) === '' || trim((string) $item->receive_number) === '') {
                $item->status = ExternalReceiveItem::STATUS_INVALID;
                $item->message = 'Vendor atau nomor receive item kosong.';
                $item->save();
                $skipped[] = [
                    'id' => $item->id,
                    'receive_number' => $item->receive_number,
                    'message' => $item->message,
                ];
                continue;
            }

            if ($item->lines->isEmpty()) {
                $item->status = ExternalReceiveItem::STATUS_INVALID;
                $item->message = 'Tidak ada baris item yang bisa dikirim.';
                $item->save();
                $skipped[] = [
                    'id' => $item->id,
                    'receive_number' => $item->receive_number,
                    'message' => $item->message,
                ];
                continue;
            }

            $candidates[] = $item;
        }

        if ($candidates === []) {
            return ['ok' => true, 'message' => null, 'results' => [], 'skipped' => $skipped];
        }

        $existingResult = $this->fetchExistingNumbers($refreshExisting);
        if (! $existingResult['ok']) {
            return [
                'ok' => false,
                'message' => 'Gagal mengecek duplikat ke Accurate: ' . $existingResult['message'],
                'results' => [],
                'skipped' => $skipped,
            ];
        }

        $existing = $existingResult['numbers'];
        $payloads = [];
        $itemByIndex = [];

        foreach ($candidates as $item) {
            $key = $this->key($item->vendor_no, $item->receive_number);

            if (isset($existing[$key])) {
                $accurate = $existing[$key];
                $item->status = ExternalReceiveItem::STATUS_EXISTS;
                $item->accurate_id = $accurate['id'] ?? $item->accurate_id;
                $item->accurate_number = $accurate['number'] ?? $item->accurate_number;
                $item->message = 'Dokumen sudah ada di Accurate Online (' . ($accurate['number'] ?? '-') . ').';
                $item->save();

                $skipped[] = [
                    'id' => $item->id,
                    'receive_number' => $item->receive_number,
                    'message' => $item->message,
                ];
                continue;
            }

            $payload = $this->buildPayload($item);
            $item->payload = $this->encodeJson($payload);
            $item->save();

            $itemByIndex[count($payloads)] = $item;
            $payloads[] = $payload;
        }

        if ($payloads === []) {
            return ['ok' => true, 'message' => null, 'results' => [], 'skipped' => $skipped];
        }

        $groups = array_chunk($payloads, self::DOCS_PER_REQUEST);

        try {
            $responses = $this->client->bulkSaveMany('receive-item', $groups, self::CONCURRENCY);
        } catch (\Throwable $e) {
            Log::error('Accurate bulk-save receive-item gagal: ' . $e->getMessage());
            $responses = [];
        }

        $results = [];
        $offset = 0;

        foreach ($groups as $groupIndex => $groupPayloads) {
            $response = $responses[$groupIndex] ?? null;

            if ($response === null) {
                foreach ($groupPayloads as $localIndex => $payload) {
                    $item = $itemByIndex[$offset + $localIndex] ?? null;
                    if (! $item) {
                        continue;
                    }
                    $results[] = $this->finishItem(
                        $item,
                        false,
                        [],
                        'Tidak ada respons dari Accurate untuk kelompok dokumen ini.',
                        []
                    );
                }
                $offset += count($groupPayloads);
                continue;
            }

            if ($response['unsupported'] ?? false) {
                foreach ($groupPayloads as $localIndex => $payload) {
                    $item = $itemByIndex[$offset + $localIndex] ?? null;
                    if (! $item) {
                        continue;
                    }

                    $single = $this->client->post('/accurate/api/receive-item/save.do', $payload);
                    $ok = (bool) ($single['ok'] ?? false);
                    $doc = is_array($single['body']['d'] ?? null) ? $single['body']['d'] : [];

                    $results[] = $this->finishItem(
                        $item,
                        $ok,
                        $doc,
                        $ok ? null : ($single['message'] ?? 'Accurate menolak dokumen.'),
                        $single['body'] ?? []
                    );
                }

                $offset += count($groupPayloads);
                continue;
            }

            $groupResults = $response['results'] ?? [];

            foreach ($groupPayloads as $localIndex => $payload) {
                $item = $itemByIndex[$offset + $localIndex] ?? null;
                if (! $item) {
                    continue;
                }

                $row = $groupResults[$localIndex] ?? null;
                if ($row === null) {
                    $results[] = $this->finishItem(
                        $item,
                        false,
                        [],
                        $response['message'] ?? 'Respons bulk Accurate tidak lengkap.',
                        $response
                    );
                    continue;
                }

                $results[] = $this->finishItem(
                    $item,
                    (bool) ($row['ok'] ?? false),
                    is_array($row['doc'] ?? null) ? $row['doc'] : [],
                    $row['message'] ?? null,
                    $row['body'] ?? []
                );
            }

            $offset += count($groupPayloads);
        }

        return ['ok' => true, 'message' => null, 'results' => $results, 'skipped' => $skipped];
    }

    /**
     * Hapus dokumen: kalau punya accurate_id, hapus dulu di Accurate Online
     * (DELETE /accurate/api/receive-item/delete.do?id=...), baru hapus lokal.
     *
     * @return array{ok:bool,message:string}
     */
    public function deleteItem(ExternalReceiveItem $item): array
    {
        if ($item->accurate_id !== null) {
            $result = $this->deleteAccurateDocument((int) $item->accurate_id);
            if (! ($result['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'message' => 'Gagal menghapus di Accurate Online: ' . ($result['message'] ?? 'Accurate menolak penghapusan.'),
                ];
            }
        } elseif ($item->hasAccurateDocument()) {
            return [
                'ok' => false,
                'message' => 'ID dokumen Accurate belum tersimpan. Upload ulang file untuk menyegarkan data duplikat sebelum menghapus.',
            ];
        }

        $key = $this->key($item->vendor_no, $item->receive_number);
        $item->lines()->delete();
        $item->delete();
        $this->forgetCachedExisting($key);

        return ['ok' => true, 'message' => 'Dokumen berhasil dihapus.'];
    }

    /**
     * @param  array<int,int>  $ids
     * @return array{ok:bool,results:array<int,array>,deleted:int,failed:int}
     */
    public function deleteMany(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $items = ExternalReceiveItem::query()->whereIn('id', $ids)->get()->keyBy('id');

        $results = [];
        $deleted = 0;
        $failed = 0;

        foreach ($ids as $id) {
            $item = $items->get($id);
            if (! $item) {
                $failed++;
                $results[] = ['id' => $id, 'receive_number' => null, 'ok' => false, 'message' => 'Data tidak ditemukan.'];
                continue;
            }

            $result = $this->deleteItem($item);
            if ($result['ok']) {
                $deleted++;
            } else {
                $failed++;
            }

            $results[] = [
                'id' => $id,
                'receive_number' => $item->receive_number,
                'vendor_no' => $item->vendor_no,
                'ok' => $result['ok'],
                'message' => $result['message'],
            ];
        }

        return ['ok' => true, 'results' => $results, 'deleted' => $deleted, 'failed' => $failed];
    }

    /**
     * @param  array<string,mixed>  $doc
     * @param  array<string,mixed>  $item
     * @return array{ok:bool,items:array<string,array<string,mixed>>,message:?string}
     */
    public function fetchItemMaster(array $itemNos): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            fn ($code) => trim((string) $code),
            $itemNos
        ))));

        if ($codes === []) {
            return ['ok' => true, 'items' => [], 'message' => null];
        }

        $items = [];
        $chunks = array_chunk($codes, self::ITEM_CHUNK);

        foreach ($chunks as $chunkIndex => $chunk) {
            if ($chunkIndex > 0) {
                usleep(180000);
            }

            $query = [
                'sp.pageSize' => 100,
                'fields' => 'id,no,name,unit1,unit2,ratio2',
                'filter.no.op' => 'EQUAL',
            ];

            foreach (array_values($chunk) as $index => $code) {
                $query['filter.no.val[' . $index . ']'] = $code;
            }

            $result = $this->getWithRetry('/accurate/api/item/list.do', $query);
            if (! ($result['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'items' => [],
                    'message' => $result['message'] ?? 'Gagal mengambil master item dari Accurate.',
                ];
            }

            foreach (($result['body']['d'] ?? []) as $row) {
                $no = trim((string) ($row['no'] ?? ''));
                if ($no === '') {
                    continue;
                }

                $items[$this->normalize($no)] = [
                    'id' => $row['id'] ?? null,
                    'no' => $no,
                    'name' => $row['name'] ?? null,
                    'unit1' => $this->unitName($row['unit1'] ?? null),
                    'unit2' => $this->unitName($row['unit2'] ?? null),
                    'ratio2' => isset($row['ratio2']) && $row['ratio2'] !== '' ? (float) $row['ratio2'] : null,
                ];
            }
        }

        return ['ok' => true, 'items' => $items, 'message' => null];
    }

    /**
     * Ambil seluruh receive item yang sudah ada di Accurate Online.
     * Key = VENDORNO|RECEIVENUMBER (keduanya).
     *
     * @return array{ok:bool,numbers:array<string,array<string,mixed>>,message:?string}
     */
    public function fetchExistingNumbers(bool $force = false): array
    {
        if (! $force) {
            $cached = Cache::get(self::CACHE_EXISTING);
            if (is_array($cached)) {
                return ['ok' => true, 'numbers' => $cached, 'message' => null];
            }
        }

        $numbers = [];
        $page = 1;
        $pageCount = 1;

        do {
            $result = $this->getWithRetry('/accurate/api/receive-item/list.do', [
                'sp.pageSize' => 100,
                'sp.page' => $page,
                'fields' => 'id,number,receiveNumber,transDate,vendor',
            ]);

            if (! ($result['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'numbers' => [],
                    'message' => $result['message'] ?? 'Gagal mengambil daftar receive item dari Accurate.',
                ];
            }

            foreach (($result['body']['d'] ?? []) as $row) {
                $receiveNumber = trim((string) ($row['receiveNumber'] ?? ''));
                if ($receiveNumber === '') {
                    continue;
                }

                $vendorNo = trim((string) (
                    $row['vendor']['vendorNo']
                    ?? $row['vendorNo']
                    ?? $row['vendor']['no']
                    ?? ''
                ));

                $numbers[$this->key($vendorNo, $receiveNumber)] = [
                    'id' => $row['id'] ?? null,
                    'number' => $row['number'] ?? null,
                    'receiveNumber' => $receiveNumber,
                    'vendorNo' => $vendorNo,
                    'transDate' => $row['transDate'] ?? null,
                ];
            }

            $pageCount = (int) ($result['body']['sp']['pageCount'] ?? 1);
            $page++;
            if ($page <= $pageCount) {
                usleep(180000);
            }
        } while ($page <= $pageCount);

        Cache::put(self::CACHE_EXISTING, $numbers, 600);

        return ['ok' => true, 'numbers' => $numbers, 'message' => null];
    }

    /**
     * @param  array<string,mixed>  $line
     * @param  array<string,mixed>|null  $item
     * @return array{warning:?string,info:?string}
     */
    private function validateLineUnit(array $line, ?array $item, ?string $itemError): array
    {
        if ($itemError !== null) {
            return [
                'warning' => 'Gagal verifikasi master item ke Accurate: ' . $itemError,
                'info' => null,
            ];
        }

        if ($item === null) {
            return [
                'warning' => "Item '" . ($line['item_no'] ?? '-') . "' tidak ditemukan di master item Accurate Online.",
                'info' => null,
            ];
        }

        $unit1 = (string) ($item['unit1'] ?? '');
        $unit2 = (string) ($item['unit2'] ?? '');
        $ratio2 = $item['ratio2'] ?? null;
        $xmlUnit = trim((string) ($line['item_unit'] ?? ''));
        $xmlRatio = (float) ($line['unit_ratio'] ?? 1);

        $info = 'Accurate: unit1=' . ($unit1 !== '' ? $unit1 : '-')
            . ', unit2=' . ($unit2 !== '' ? $unit2 : '-')
            . ', ratio2=' . ($ratio2 !== null ? $this->formatNumber((float) $ratio2) : '-');

        $match1 = $xmlUnit !== '' && $unit1 !== '' && strcasecmp($xmlUnit, $unit1) === 0;
        $match2 = $xmlUnit !== '' && $unit2 !== '' && strcasecmp($xmlUnit, $unit2) === 0;

        if (! $match1 && ! $match2) {
            return [
                'warning' => "Satuan XML '" . ($xmlUnit !== '' ? $xmlUnit : '-')
                    . "' tidak ada di master item Accurate (" . $info . ').',
                'info' => $info,
            ];
        }

        $expected = null;
        if ($match1) {
            $expected = 1.0;
        }
        if ($match2) {
            $expected = $ratio2 !== null ? (float) $ratio2 : 1.0;
        }

        if ($expected !== null && abs($xmlRatio - $expected) > 0.000001) {
            return [
                'warning' => 'UNITRATIO XML ' . $this->formatNumber($xmlRatio)
                    . ' berbeda dengan rasio master Accurate (' . $this->formatNumber($expected)
                    . ') untuk satuan ' . $xmlUnit
                    . ' (unit1 ' . ($unit1 !== '' ? $unit1 : '-')
                    . ', unit2 ' . ($unit2 !== '' ? $unit2 : '-') . ').',
                'info' => $info,
            ];
        }

        return ['warning' => null, 'info' => $info];
    }

    /**
     * @param  array<string,mixed>  $doc
     * @param  array<string,mixed>  $response
     * @return array<string,mixed>
     */
    private function finishItem(
        ExternalReceiveItem $item,
        bool $ok,
        array $doc,
        ?string $message,
        array $response
    ): array {
        if ($ok) {
            $item->status = ExternalReceiveItem::STATUS_SUBMITTED;
            $item->accurate_id = isset($doc['id']) ? (int) $doc['id'] : $item->accurate_id;
            $item->accurate_number = $doc['number'] ?? $item->accurate_number;
            $item->accurate_status = $doc['statusName'] ?? $doc['status'] ?? null;
            $item->message = null;
            $item->submitted_at = now();
            $item->response = $this->encodeJson($response);
            $item->save();
            $this->rememberSubmitted($item);
        } else {
            $item->status = ExternalReceiveItem::STATUS_FAILED;
            $item->message = $message ?: 'Accurate menolak dokumen.';
            $item->response = $this->encodeJson($response);
            $item->save();
        }

        return [
            'id' => $item->id,
            'receive_number' => $item->receive_number,
            'ok' => $ok,
            'status' => $item->status,
            'accurate_number' => $item->accurate_number,
            'message' => $item->message,
        ];
    }

    /**
     * @return array{ok:bool,status:int,message:?string}
     */
    private function deleteAccurateDocument(int $id): array
    {
        $token = trim((string) Setting::get('accurate_api_token', ''));
        $secret = trim((string) Setting::get('accurate_signature_secret', ''));

        if ($token === '' || $secret === '' || ! $this->client->configured()) {
            return ['ok' => false, 'status' => 0, 'message' => 'API Token dan Signature Secret Accurate belum diisi di Settings.'];
        }

        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp, $secret, true));
        $url = $this->client->host() . '/accurate/api/receive-item/delete.do?id=' . $id;

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $token,
                'X-Api-Timestamp' => $timestamp,
                'X-Api-Signature' => $signature,
                'Accept' => 'application/json',
            ])->timeout(60)->delete($url);
        } catch (\Throwable $e) {
            return ['ok' => false, 'status' => 0, 'message' => 'Gagal menghubungi Accurate: ' . $e->getMessage()];
        }

        $body = $response->json();
        if (! is_array($body)) {
            $body = [];
        }

        $ok = $response->successful() && ($body['s'] ?? false) === true;
        $message = null;

        if (! $ok) {
            $detail = $body['d'] ?? $body['message'] ?? null;
            if (is_array($detail)) {
                $first = reset($detail);
                $detail = is_string($first) ? $first : json_encode($detail, JSON_UNESCAPED_UNICODE);
            }
            $message = is_string($detail) && $detail !== ''
                ? $detail
                : 'HTTP ' . $response->status();
        }

        return ['ok' => $ok, 'status' => $response->status(), 'message' => $message];
    }

    /**
     * @param  array<int,string>  $vendorCodes
     * @return array<string,string>
     */
    private function vendorNameMap(array $vendorCodes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $vendorCodes))));
        if ($codes === []) {
            return [];
        }

        $map = [];
        foreach (array_chunk($codes, 500) as $chunk) {
            $rows = Supplier::query()
                ->where('source_type', 'external')
                ->whereIn('supplier_code', $chunk)
                ->orderBy('id')
                ->get(['supplier_code', 'supplier_name']);

            $grouped = [];
            foreach ($rows as $row) {
                $normalized = $this->normalize($row->supplier_code);
                $name = trim((string) $row->supplier_name);
                if ($normalized !== '' && $name !== '') {
                    $grouped[$normalized][$name] = true;
                }
            }

            foreach ($grouped as $normalized => $names) {
                if (count($names) === 1) {
                    $map[$normalized] = (string) array_key_first($names);
                }
            }
        }

        return $map;
    }

    private function rememberSubmitted(ExternalReceiveItem $item): void
    {
        $cached = Cache::get(self::CACHE_EXISTING);
        if (! is_array($cached)) {
            return;
        }

        $cached[$this->key($item->vendor_no, $item->receive_number)] = [
            'id' => $item->accurate_id,
            'number' => $item->accurate_number,
            'receiveNumber' => $item->receive_number,
            'vendorNo' => $item->vendor_no,
        ];
        Cache::put(self::CACHE_EXISTING, $cached, 600);
    }

    private function forgetCachedExisting(string $key): void
    {
        $cached = Cache::get(self::CACHE_EXISTING);
        if (! is_array($cached)) {
            return;
        }

        unset($cached[$key]);
        Cache::put(self::CACHE_EXISTING, $cached, 600);
    }

    /**
     * @param  array<string,mixed>  $query
     * @return array{ok:bool,status:int,body:array,message:?string}
     */
    private function getWithRetry(string $path, array $query, int $tries = 6): array
    {
        $result = [];

        for ($attempt = 1; $attempt <= $tries; $attempt++) {
            $result = $this->client->get($path, $query);

            if ($result['ok'] ?? false) {
                return $result;
            }

            $status = (int) ($result['status'] ?? 0);
            $message = (string) ($result['message'] ?? '');
            $rateLimited = $status === 429 || stripos($message, 'melebihi toleransi') !== false;

            if (! $rateLimited) {
                return $result;
            }

            Log::warning('Accurate rate limit, retry ' . $attempt . '/' . $tries . ' untuk ' . $path);
            usleep(1500000 * $attempt);
        }

        return $result;
    }

    private function unitName(mixed $unit): string
    {
        if (is_array($unit)) {
            return trim((string) ($unit['name'] ?? ''));
        }

        return trim((string) $unit);
    }

    /**
     * @return array<string,mixed>
     */
    private function decodeRaw(?string $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string,mixed>  $data
     */
    private function encodeJson(array $data): string
    {
        return (string) json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    private function formatNumber(float $value): string
    {
        $formatted = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }

    private function key(?string $vendorNo, ?string $receiveNumber): string
    {
        return $this->normalize($vendorNo) . '|' . $this->normalize($receiveNumber);
    }

    private function normalize(?string $value): string
    {
        return strtoupper(trim((string) $value));
    }

    private function notEmpty(?string $value): bool
    {
        return trim((string) $value) !== '';
    }
}
