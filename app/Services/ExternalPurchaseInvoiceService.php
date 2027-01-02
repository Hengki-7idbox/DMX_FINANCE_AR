<?php

namespace App\Services;

use App\Models\ExternalPurchaseInvoice;
use App\Models\ExternalPurchaseInvoiceExpense;
use App\Models\ExternalPurchaseInvoiceLine;
use App\Models\MappingJournalAccount;
use App\Models\MappingProduct;
use App\Models\MappingSupplier;
use App\Models\Setting;
use App\Models\Supplier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ExternalPurchaseInvoiceService
{
    private const CACHE_EXISTING = 'accurate.external-purchase-invoices.existing';

    private const CACHE_RECEIVE_ITEMS = 'accurate.external-receive-items.by-number';

    private const CACHE_GL = 'accurate.glaccounts.map';

    private const CACHE_VENDORS = 'accurate.vendors.map';

    /** Batas aman Accurate: 8 request/detik & 8 paralel. */
    private const CONCURRENCY = 6;

    /** Jumlah dokumen per request bulk-save. */
    private const DOCS_PER_REQUEST = 4;

    private const ITEM_CHUNK = 40;

    public const PPN_ACCOUNT = '110610';

    /** Tarif PPN efektif per kode pajak baris XML Desktop. */
    private const LINE_TAX_RATES = [
        'L' => 0.11,
        'O' => 0.011,
        'P' => 0.0,
        '' => 0.0,
    ];

    public function __construct(
        private readonly AccurateApiClient $client,
        private readonly ExternalPurchaseInvoiceXmlParser $parser,
    ) {
    }

    /**
     * Baca XML Purchase Invoice, simpan/upsert dokumen + baris + APINVDET ke lokal,
     * cek duplikat ke Accurate (nomor invoice), cek master item/vendor/Receive Item.
     *
     * Metode ini TIDAK mengirim dokumen ke Accurate Online.
     *
     * @return array<string,mixed>
     */
    public function import(string $path, ?string $originalFilename = null, ?int $userId = null): array
    {
        $parsed = $this->parser->parseFile($path);
        $documents = $parsed['documents'];

        $rawItemNos = [];
        $vendorCodes = [];
        $hasRiid = false;
        foreach ($documents as $doc) {
            $vendorCodes[] = (string) ($doc['vendor_no'] ?? '');
            foreach ($doc['lines'] as $line) {
                $no = trim((string) ($line['item_no'] ?? ''));
                if ($no !== '') {
                    $rawItemNos[] = $no;
                }
                if (trim((string) ($line['receive_item_number'] ?? '')) !== '') {
                    $hasRiid = true;
                }
            }
        }

        $supplierMap = $this->supplierMap(array_values(array_unique($vendorCodes)));
        $productMap = $this->productMap(array_values(array_unique($rawItemNos)));

        $resolvedItemNos = [];
        foreach (array_values(array_unique($rawItemNos)) as $rawNo) {
            $resolvedItemNos[] = $productMap[$this->normalize($rawNo)] ?? $rawNo;
        }

        $itemResult = $this->fetchItemMaster($resolvedItemNos);
        $existingResult = $this->fetchExistingNumbers(true);
        $existingMap = $existingResult['ok'] ? $existingResult['numbers'] : [];
        $receiveResult = $hasRiid ? $this->fetchExistingReceiveItems(true) : ['ok' => true, 'items' => [], 'message' => null];
        $vendorResult = $this->fetchVendors(true);
        $vendorMaster = $vendorResult['ok'] ? $vendorResult['vendors'] : [];
        $vendorNames = $this->vendorNameMap(array_values(array_unique($vendorCodes)));

        $now = now();
        $newCount = 0;
        $existsCount = 0;
        $submittedCount = 0;
        $warningLines = 0;
        $processedIds = [];
        $lineRows = [];
        $expenseRows = [];

        // Proses fetch API di atas bisa memakan waktu lama; sambungkan ulang DB
        // supaya koneksi tidak kedaluwarsa sebelum menyimpan hasil.
        $this->ensureDbConnection();

        DB::transaction(function () use (
            $documents,
            $existingResult,
            $existingMap,
            $itemResult,
            $vendorResult,
            $vendorMaster,
            $vendorNames,
            $supplierMap,
            $productMap,
            $receiveResult,
            $now,
            $originalFilename,
            &$newCount,
            &$existsCount,
            &$submittedCount,
            &$warningLines,
            &$processedIds,
            &$lineRows,
            &$expenseRows
        ) {
            $invoiceNumbers = array_values(array_unique(array_map(
                fn (array $doc) => (string) ($doc['invoice_number'] ?? ''),
                $documents
            )));

            $localMap = [];
            foreach (array_chunk($invoiceNumbers, 500) as $chunk) {
                foreach (ExternalPurchaseInvoice::query()->whereIn('invoice_number', $chunk)->get() as $local) {
                    $localMap[$this->localKey($local->vendor_no, $local->invoice_number)] = $local;
                }
            }

            foreach ($documents as $doc) {
                $vendorNo = trim((string) ($doc['vendor_no'] ?? ''));
                $vendorMapped = $supplierMap[$this->normalize($vendorNo)] ?? $vendorNo;
                $invoiceNumber = trim((string) ($doc['invoice_number'] ?? ''));
                $key = $this->localKey($vendorNo, $invoiceNumber);
                $numberKey = $this->normalize($invoiceNumber);
                $local = $localMap[$key] ?? null;
                $accurate = $this->findExisting($existingMap, $invoiceNumber, $vendorMapped);

                $status = ExternalPurchaseInvoice::STATUS_NEW;
                $message = null;
                $accurateId = null;
                $accurateNumber = null;

                if ($existingResult['ok']) {
                    if ($local && $local->status === ExternalPurchaseInvoice::STATUS_SUBMITTED) {
                        $status = ExternalPurchaseInvoice::STATUS_SUBMITTED;
                        $accurateId = $accurate['id'] ?? $local->accurate_id;
                        $accurateNumber = $accurate['number'] ?? $local->accurate_number;
                    } elseif ($accurate !== null) {
                        $status = ExternalPurchaseInvoice::STATUS_EXISTS;
                        $accurateId = $accurate['id'] ?? null;
                        $accurateNumber = $accurate['number'] ?? null;
                        $message = 'Dokumen sudah ada di Accurate Online (' . ($accurate['number'] ?? '-') . ').';
                    }
                } elseif ($local && $local->status === ExternalPurchaseInvoice::STATUS_SUBMITTED) {
                    $status = ExternalPurchaseInvoice::STATUS_SUBMITTED;
                    $accurateId = $local->accurate_id;
                    $accurateNumber = $local->accurate_number;
                } elseif ($local && in_array($local->status, [ExternalPurchaseInvoice::STATUS_EXISTS, ExternalPurchaseInvoice::STATUS_EXISTS_DIFF], true)) {
                    $status = $local->status;
                    $accurateId = $local->accurate_id;
                    $accurateNumber = $local->accurate_number;
                    $message = $local->message;
                }

                $linePayloadRows = [];
                $expensePayloadRows = [];
                $warningCount = 0;

                $vendorWarning = null;
                if ($vendorResult['ok'] && ! isset($vendorMaster[$this->normalize($vendorMapped)])) {
                    $vendorWarning = "Vendor '{$vendorMapped}' belum ada di master vendor Accurate Online.";
                }

                if ($vendorWarning !== null) {
                    $warningCount++;
                    $warningLines++;
                }

                foreach ($doc['lines'] as $line) {
                    $rawItem = trim((string) ($line['item_no'] ?? ''));
                    $mappedItem = $productMap[$this->normalize($rawItem)] ?? $rawItem;
                    $item = $itemResult['items'][$this->normalize($mappedItem)] ?? null;
                    $validation = $this->validateLineItem(
                        $line,
                        $rawItem,
                        $mappedItem,
                        $item,
                        $itemResult['ok'] ? null : $itemResult['message']
                    );

                    $warnings = [];
                    if ($validation['warning'] !== null) {
                        $warnings[] = $validation['warning'];
                    }

                    $riWarning = $this->validateReceiveLineWarning(
                        $line,
                        $vendorMapped,
                        $receiveResult,
                        $vendorResult['ok']
                    );
                    if ($riWarning !== null) {
                        $warnings[] = $riWarning;
                    }

                    if ($warnings !== []) {
                        $warningCount++;
                        $warningLines++;
                    }

                    $linePayloadRows[] = [
                        'line_no' => $line['line_no'],
                        'key_id' => $line['key_id'],
                        'item_no' => $line['item_no'],
                        'mapped_item_no' => $mappedItem,
                        'description' => $line['description'],
                        'quantity' => $line['quantity'],
                        'item_unit' => $line['item_unit'],
                        'unit_ratio' => $line['unit_ratio'],
                        'bruto_unit_price' => $line['bruto_unit_price'],
                        'unit_price' => $line['unit_price'],
                        'disc_percent' => $line['disc_percent'],
                        'tax_code' => $line['tax_code'],
                        'warehouse_id' => $line['warehouse_id'],
                        'receive_item_number' => $line['receive_item_number'],
                        'receive_seq' => $line['receive_seq'],
                        'accurate_unit_info' => $validation['info'],
                        'validation_warning' => $warnings !== [] ? implode(' ', $warnings) : null,
                        'raw_data' => $this->encodeJson($line['raw_data']),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                $accountMap = $this->journalAccountMap(array_values(array_unique(array_map(
                    fn (array $expense) => (string) ($expense['gl_account'] ?? ''),
                    $doc['expenses']
                ))));

                foreach ($doc['expenses'] as $expense) {
                    $expensePayloadRows[] = [
                        'line_no' => $expense['line_no'],
                        'key_id' => $expense['key_id'],
                        'gl_account' => $expense['gl_account'],
                        'mapped_account' => $accountMap[$this->normalize($expense['gl_account'])] ?? $expense['gl_account'],
                        'gl_amount' => $expense['gl_amount'],
                        'description' => $expense['description'],
                        'apply_to_item' => $expense['apply_to_item'],
                        'charge_to_vendor' => $expense['charge_to_vendor'],
                        'raw_data' => $this->encodeJson($expense['raw_data']),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                $attributes = [
                    'vendor_no' => $vendorNo,
                    'vendor_no_mapped' => $vendorMapped,
                    'vendor_name' => $vendorNames[$this->normalize($vendorNo)] ?? null,
                    'invoice_number' => $invoiceNumber,
                    'transaction_id' => $doc['transaction_id'],
                    'sequence_no' => $doc['sequence_no'],
                    'trans_date' => $doc['trans_date'],
                    'ship_date' => $doc['ship_date'],
                    'tax_date' => $doc['tax_date'],
                    'currency_code' => $doc['currency_code'],
                    'rate' => $doc['rate'],
                    'fiscal_rate' => $doc['fiscal_rate'],
                    'taxable' => $doc['taxable'],
                    'inclusive_tax' => $doc['inclusive_tax'],
                    'tax1_code' => $doc['tax1_code'],
                    'tax2_code' => $doc['tax2_code'],
                    'tax1_rate' => $doc['tax1_rate'],
                    'tax2_rate' => $doc['tax2_rate'],
                    'inv_tax_no1' => $doc['inv_tax_no1'],
                    'inv_tax_no2' => $doc['inv_tax_no2'],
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
                    'accurate_status' => $status === ExternalPurchaseInvoice::STATUS_SUBMITTED
                        ? ($local?->accurate_status)
                        : null,
                    'message' => $message,
                    'payload' => $status === ExternalPurchaseInvoice::STATUS_SUBMITTED ? $local?->payload : null,
                    'response' => $status === ExternalPurchaseInvoice::STATUS_SUBMITTED ? $local?->response : null,
                    'compare_data' => $status === ExternalPurchaseInvoice::STATUS_SUBMITTED
                        ? $local?->compare_data
                        : ($existingResult['ok'] ? null : $local?->compare_data),
                    'compared_at' => $status === ExternalPurchaseInvoice::STATUS_SUBMITTED
                        ? $local?->compared_at
                        : ($existingResult['ok'] ? null : $local?->compared_at),
                    'raw_data' => $this->encodeJson($doc['raw_data']),
                    'source_file' => $originalFilename,
                    'uploaded_at' => $now,
                    'submitted_at' => $status === ExternalPurchaseInvoice::STATUS_SUBMITTED ? $local?->submitted_at : null,
                ];

                if ($local) {
                    $local->fill($attributes);
                    $local->save();
                    $model = $local;
                } else {
                    $model = ExternalPurchaseInvoice::create($attributes);
                }

                $processedIds[] = $model->id;

                foreach ($linePayloadRows as $row) {
                    $row['external_purchase_invoice_id'] = $model->id;
                    $lineRows[] = $row;
                }
                foreach ($expensePayloadRows as $row) {
                    $row['external_purchase_invoice_id'] = $model->id;
                    $expenseRows[] = $row;
                }

                if ($status === ExternalPurchaseInvoice::STATUS_EXISTS) {
                    $existsCount++;
                } elseif ($status === ExternalPurchaseInvoice::STATUS_SUBMITTED) {
                    $submittedCount++;
                } else {
                    $newCount++;
                }
            }

            foreach (array_chunk($processedIds, 500) as $chunk) {
                ExternalPurchaseInvoiceLine::query()->whereIn('external_purchase_invoice_id', $chunk)->delete();
                ExternalPurchaseInvoiceExpense::query()->whereIn('external_purchase_invoice_id', $chunk)->delete();
            }

            foreach (array_chunk($lineRows, 500) as $chunk) {
                if ($chunk !== []) {
                    DB::table('external_purchase_invoice_lines')->insert($chunk);
                }
            }
            foreach (array_chunk($expenseRows, 500) as $chunk) {
                if ($chunk !== []) {
                    DB::table('external_purchase_invoice_expenses')->insert($chunk);
                }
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
            'vendor_check_ok' => $vendorResult['ok'],
            'vendor_check_message' => $vendorResult['message'],
            'receive_check_ok' => $receiveResult['ok'],
            'receive_check_message' => $receiveResult['message'],
        ];
    }

    /**
     * Susun payload purchase-invoice/save.do.
     *
     * - vendor, item, dan akun APINVDET dipetakan lewat tabel mapping
     * - APINVDET dikirim sebagai detailExpense
     * - PPN dihitung dari TAXCODES baris (L=11%, O=1,1%) lalu dicatat sebagai
     *   detailExpense akun 110610 PPN Masukan; header taxable=false mengikuti
     *   pola dokumen lama di Accurate Online
     * - taxNumber TIDAK dikirim (disimpan & ditampilkan di detail saja)
     * - baris dengan RIID mengirim receiveItemNumber agar tertaut ke Receive Item
     *
     * @return array<string,mixed>
     */
    public function buildPayload(ExternalPurchaseInvoice $invoice): array
    {
        $invoice->loadMissing(['lines', 'expenses']);
        $headerRaw = $this->decodeRaw($invoice->raw_data);

        $vendorMap = $this->supplierMap([(string) $invoice->vendor_no]);
        $vendorNo = $vendorMap[$this->normalize($invoice->vendor_no)] ?? (string) $invoice->vendor_no;

        $itemCodes = $invoice->lines->pluck('item_no')->map(fn ($code) => (string) $code)->all();
        $productMap = $this->productMap($itemCodes);

        $accountCodes = $invoice->expenses->pluck('gl_account')->map(fn ($code) => (string) $code)->all();
        $accountMap = $this->journalAccountMap($accountCodes);

        $warehouseName = trim((string) Setting::get('accurate_warehouse_name', 'Utama'));
        if ($warehouseName === '') {
            $warehouseName = 'Utama';
        }

        $detailItems = [];
        foreach ($invoice->lines as $line) {
            $lineRaw = $this->decodeRaw($line->raw_data);
            $mappedItem = $productMap[$this->normalize($line->item_no)]
                ?? (trim((string) ($line->mapped_item_no ?? '')) ?: (string) $line->item_no);

            $row = [
                'itemNo' => $mappedItem,
                'quantity' => (float) $line->quantity,
                'unitPrice' => (float) $line->unit_price,
                'useTax1' => false,
                'useTax2' => false,
                'useTax3' => false,
                'warehouseName' => $warehouseName,
            ];

            if ($this->notEmpty($line->item_unit)) {
                $row['itemUnitName'] = $line->item_unit;
            }
            if ($this->notEmpty($line->description)) {
                $row['detailName'] = $line->description;
            }

            $discRaw = trim((string) ($lineRaw['ITEMDISCPC'] ?? ''));
            if ($discRaw !== '') {
                $row['itemDiscPercent'] = $discRaw;
            } elseif ($line->disc_percent !== null && (float) $line->disc_percent != 0.0) {
                $row['itemDiscPercent'] = $this->formatNumber((float) $line->disc_percent);
            }

            if ($this->notEmpty($line->receive_item_number)) {
                $row['receiveItemNumber'] = $line->receive_item_number;
            }

            $detailItems[] = $row;
        }

        $detailExpenses = [];
        $hasExplicitPpn = false;

        foreach ($invoice->expenses as $expense) {
            $accountNo = $accountMap[$this->normalize($expense->gl_account)]
                ?? (trim((string) ($expense->mapped_account ?? '')) ?: (string) $expense->gl_account);

            if ($this->normalize($accountNo) === self::PPN_ACCOUNT) {
                $hasExplicitPpn = true;
            }

            $row = [
                'accountNo' => $accountNo,
                'expenseAmount' => (float) $expense->gl_amount,
            ];
            if ($this->notEmpty($expense->description)) {
                $row['expenseName'] = $expense->description;
            }
            if ($expense->apply_to_item) {
                $row['allocateToItemCost'] = true;
            }

            $detailExpenses[] = $row;
        }

        if (! $hasExplicitPpn) {
            $ppn = $this->computePpn($invoice->lines->all());
            if ($ppn > 0) {
                $detailExpenses[] = [
                    'accountNo' => self::PPN_ACCOUNT,
                    'expenseAmount' => $ppn,
                ];
            }
        }

        $payload = [
            'number' => $invoice->invoice_number,
            'billNumber' => $invoice->invoice_number,
            'transDate' => $invoice->trans_date?->format('d/m/Y') ?? '',
            'vendorNo' => $vendorNo,
            'currencyCode' => $invoice->currency_code ?: 'IDR',
            'rate' => (float) ($invoice->rate ?: 1),
            'fiscalRate' => (float) ($invoice->fiscal_rate ?: 1),
            'taxable' => false,
            'inclusiveTax' => false,
            'detailItem' => $detailItems,
            'detailExpense' => $detailExpenses,
        ];

        if ($invoice->ship_date) {
            $payload['shipDate'] = $invoice->ship_date->format('d/m/Y');
        }
        if ($invoice->tax_date) {
            $payload['taxDate'] = $invoice->tax_date->format('d/m/Y');
        }
        if ($this->notEmpty($invoice->payment_term_name)) {
            $payload['paymentTermName'] = $invoice->payment_term_name;
        }
        if ($this->notEmpty($invoice->description)) {
            $payload['description'] = $invoice->description;
        }

        $cashPercent = trim((string) ($headerRaw['CASHDISCPC'] ?? ''));
        if ($cashPercent !== '') {
            $payload['cashDiscPercent'] = $cashPercent;
        } elseif ($invoice->cash_disc_percent !== null && (float) $invoice->cash_disc_percent != 0.0) {
            $payload['cashDiscPercent'] = $this->formatNumber((float) $invoice->cash_disc_percent);
        }

        if ((float) $invoice->cash_discount != 0.0) {
            $payload['cashDiscount'] = (float) $invoice->cash_discount;
        }
        if ($this->notEmpty($invoice->fob)) {
            $payload['fobName'] = $invoice->fob;
        }

        return $payload;
    }

    /**
     * Ringkasan nilai XML: subtotal baris, PPN terhitung, netto APINVDET, total hitung.
     *
     * @return array<string,mixed>
     */
    public function summarize(ExternalPurchaseInvoice $invoice): array
    {
        $invoice->loadMissing(['lines', 'expenses']);

        $lines = $invoice->lines->all();
        $lineSubtotal = 0.0;
        foreach ($lines as $line) {
            $lineSubtotal += $this->lineNetAmount($line);
        }
        $lineSubtotal = round($lineSubtotal, 2);

        $expenses = $invoice->expenses->all();
        $expenseNet = 0.0;
        $hasExplicitPpn = false;
        foreach ($expenses as $expense) {
            $expenseNet += (float) $expense->gl_amount;
            $account = $this->normalize($expense->mapped_account ?: $expense->gl_account);
            if ($account === self::PPN_ACCOUNT) {
                $hasExplicitPpn = true;
            }
        }
        $expenseNet = round($expenseNet, 2);

        $computedPpn = $hasExplicitPpn ? 0.0 : $this->computePpn($lines);
        $calculatedTotal = round($lineSubtotal + $computedPpn + $expenseNet, 2);
        $total = round((float) $invoice->total_amount, 2);

        return [
            'line_count' => count($lines),
            'expense_count' => count($expenses),
            'line_subtotal' => $lineSubtotal,
            'computed_ppn' => $computedPpn,
            'has_explicit_ppn_expense' => $hasExplicitPpn,
            'expense_net' => $expenseNet,
            'calculated_total' => $calculatedTotal,
            'total_amount' => $total,
            'total_diff' => round($total - $calculatedTotal, 2),
        ];
    }

    /**
     * Bandingkan item dokumen lokal (XML) dengan dokumen yang sudah ada di Accurate Online.
     *
     * @return array{ok:bool,status:string,message:string,compare:array<string,mixed>,diff_count:int}
     */
    public function compareExisting(ExternalPurchaseInvoice $invoice, bool $force = false): array
    {
        if (! in_array($invoice->status, [ExternalPurchaseInvoice::STATUS_EXISTS, ExternalPurchaseInvoice::STATUS_EXISTS_DIFF], true)) {
            return [
                'ok' => false,
                'status' => (string) $invoice->status,
                'message' => 'Hanya dokumen berstatus Sudah Ada yang bisa dibandingkan itemnya.',
                'compare' => [],
                'diff_count' => 0,
            ];
        }

        if (! $force && $invoice->compared_at !== null) {
            $cached = $this->decodeRaw($invoice->compare_data);

            return [
                'ok' => true,
                'status' => (string) $invoice->status,
                'message' => (string) ($invoice->message ?? ''),
                'compare' => $cached,
                'diff_count' => (int) ($cached['diff_count'] ?? 0),
            ];
        }

        $accurateId = $invoice->accurate_id !== null ? (int) $invoice->accurate_id : null;
        if ($accurateId === null) {
            $existing = $this->fetchExistingNumbers(true);
            if ($existing['ok']) {
                $found = $existing['numbers'][$this->normalize($invoice->invoice_number)] ?? null;
                if (is_array($found) && isset($found['id'])) {
                    $accurateId = (int) $found['id'];
                }
            }
        }

        if ($accurateId === null) {
            return [
                'ok' => false,
                'status' => (string) $invoice->status,
                'message' => 'ID dokumen Accurate belum tersimpan. Upload ulang file XML untuk menyegarkan data duplikat.',
                'compare' => [],
                'diff_count' => 0,
            ];
        }

        $result = $this->getWithRetry('/accurate/api/purchase-invoice/detail.do', ['id' => $accurateId]);
        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'status' => (string) $invoice->status,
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

        $invoice->loadMissing('lines');
        $xmlLines = [];
        foreach ($invoice->lines as $line) {
            $xmlLines[] = [
                'line_no' => (int) $line->line_no,
                'item_no' => trim((string) ($line->mapped_item_no ?: $line->item_no)),
                'quantity' => (float) $line->quantity,
                'item_unit' => trim((string) ($line->item_unit ?? '')),
                'unit_price' => (float) $line->unit_price,
                'disc_percent' => (float) ($line->disc_percent ?? 0),
            ];
        }

        $diffs = $this->diffLines($xmlLines, $accurateLines);
        $diffCount = count($diffs);
        $accurateNumber = trim((string) ($detail['number'] ?? $invoice->accurate_number ?? ''));
        $comparedAt = now();

        // Akun AP aktual di Accurate Online (bisa berbeda dari APACCOUNT XML
        // karena mengikuti default akun hutang vendor).
        $accurateAp = $detail['apAccount'] ?? null;
        $accurateApNo = is_array($accurateAp) ? trim((string) ($accurateAp['no'] ?? '')) : '';
        $accurateApName = is_array($accurateAp) ? trim((string) ($accurateAp['name'] ?? '')) : '';

        $compareData = [
            'compared_at' => $comparedAt->toDateTimeString(),
            'accurate_id' => $accurateId,
            'accurate_number' => $accurateNumber !== '' ? $accurateNumber : null,
            'ap_account_no' => $accurateApNo !== '' ? $accurateApNo : null,
            'ap_account_name' => $accurateApName !== '' ? $accurateApName : null,
            'xml_line_count' => count($xmlLines),
            'accurate_line_count' => count($accurateLines),
            'diff_count' => $diffCount,
            'diffs' => $diffs,
        ];

        if ($diffCount > 0) {
            $invoice->status = ExternalPurchaseInvoice::STATUS_EXISTS_DIFF;
            $invoice->message = 'Dokumen sudah ada di Accurate Online (' . ($accurateNumber !== '' ? $accurateNumber : '-')
                . ') tetapi item berbeda (' . $diffCount . ' selisih).';
        } else {
            $invoice->status = ExternalPurchaseInvoice::STATUS_EXISTS;
            $invoice->message = 'Dokumen sudah ada di Accurate Online (' . ($accurateNumber !== '' ? $accurateNumber : '-')
                . ') dan item sama.';
        }

        $invoice->accurate_id = $accurateId;
        if ($accurateNumber !== '') {
            $invoice->accurate_number = $accurateNumber;
        }
        $invoice->compare_data = $this->encodeJson($compareData);
        $invoice->compared_at = $comparedAt;
        $invoice->save();

        return [
            'ok' => true,
            'status' => (string) $invoice->status,
            'message' => (string) $invoice->message,
            'compare' => $compareData,
            'diff_count' => $diffCount,
        ];
    }

    /**
     * @param  array<int,int>  $ids
     * @return array{ok:bool,results:array<int,array<string,mixed>>,compared:int,different:int,failed:int}
     */
    public function compareMany(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $invoices = ExternalPurchaseInvoice::query()->whereIn('id', $ids)->get()->keyBy('id');

        $results = [];
        $compared = 0;
        $different = 0;
        $failed = 0;
        $called = 0;

        foreach ($ids as $id) {
            $invoice = $invoices->get($id);
            if (! $invoice) {
                $failed++;
                $results[] = [
                    'id' => $id,
                    'invoice_number' => null,
                    'ok' => false,
                    'status' => null,
                    'diff_count' => 0,
                    'message' => 'Data tidak ditemukan.',
                ];
                continue;
            }

            if (! $invoice->canCompare()) {
                $failed++;
                $results[] = [
                    'id' => $id,
                    'invoice_number' => $invoice->invoice_number,
                    'ok' => false,
                    'status' => $invoice->status,
                    'diff_count' => 0,
                    'message' => 'Dokumen ini tidak bisa dibandingkan (bukan status Sudah Ada / ID Accurate belum ada).',
                ];
                continue;
            }

            if ($called > 0) {
                usleep(150000);
            }
            $called++;

            $res = $this->compareExisting($invoice, true);
            if ($res['ok']) {
                $compared++;
                if ($res['status'] === ExternalPurchaseInvoice::STATUS_EXISTS_DIFF) {
                    $different++;
                }
            } else {
                $failed++;
            }

            $results[] = [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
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
        $invoices = ExternalPurchaseInvoice::with(['lines', 'expenses'])->whereIn('id', $ids)->get()->keyBy('id');

        $skipped = [];
        $candidates = [];

        foreach ($ids as $id) {
            $invoice = $invoices->get($id);
            if (! $invoice) {
                continue;
            }

            if (! $invoice->canSubmit()) {
                $skipped[] = [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'message' => $invoice->isReadOnly()
                        ? 'Dokumen sudah ada/terkirim, tidak dikirim ulang.'
                        : 'Dokumen tidak siap dikirim.',
                ];
                continue;
            }

            if (trim((string) $invoice->vendor_no) === '' || trim((string) $invoice->invoice_number) === '') {
                $invoice->status = ExternalPurchaseInvoice::STATUS_INVALID;
                $invoice->message = 'Vendor atau nomor invoice kosong.';
                $invoice->save();
                $skipped[] = [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'message' => $invoice->message,
                ];
                continue;
            }

            if ($invoice->lines->isEmpty() && $invoice->expenses->isEmpty()) {
                $invoice->status = ExternalPurchaseInvoice::STATUS_INVALID;
                $invoice->message = 'Tidak ada baris item atau APINVDET yang bisa dikirim.';
                $invoice->save();
                $skipped[] = [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'message' => $invoice->message,
                ];
                continue;
            }

            $candidates[] = $invoice;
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
        $filtered = [];

        $this->ensureDbConnection();

        foreach ($candidates as $invoice) {
            $mappedVendor = $invoice->vendor_no_mapped ?: (string) $invoice->vendor_no;
            $vendorMap = $this->supplierMap([(string) $invoice->vendor_no]);
            $mappedVendor = $vendorMap[$this->normalize($invoice->vendor_no)] ?? $mappedVendor;
            $accurate = $this->findExisting($existing, (string) $invoice->invoice_number, $mappedVendor);

            if ($accurate !== null) {
                $invoice->status = ExternalPurchaseInvoice::STATUS_EXISTS;
                $invoice->accurate_id = $accurate['id'] ?? $invoice->accurate_id;
                $invoice->accurate_number = $accurate['number'] ?? $invoice->accurate_number;
                $invoice->message = 'Dokumen sudah ada di Accurate Online (' . ($accurate['number'] ?? '-') . ').';
                $invoice->save();

                $skipped[] = [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'message' => $invoice->message,
                ];
                continue;
            }

            $filtered[] = $invoice;
        }

        if ($filtered === []) {
            return ['ok' => true, 'message' => null, 'results' => [], 'skipped' => $skipped];
        }

        $hasRiid = false;
        foreach ($filtered as $invoice) {
            foreach ($invoice->lines as $line) {
                if ($this->notEmpty($line->receive_item_number)) {
                    $hasRiid = true;
                    break 2;
                }
            }
        }

        $receiveResult = $hasRiid
            ? $this->fetchExistingReceiveItems($refreshExisting)
            : ['ok' => true, 'items' => [], 'message' => null];
        $receiveMap = $receiveResult['items'] ?? [];

        $vendorResult = $this->fetchVendors($refreshExisting);
        $vendorMaster = $vendorResult['ok'] ? $vendorResult['vendors'] : [];

        $allItemCodes = [];
        foreach ($filtered as $invoice) {
            $rawCodes = $invoice->lines->pluck('item_no')->map(fn ($c) => (string) $c)->all();
            $map = $this->productMap($rawCodes);
            foreach ($rawCodes as $raw) {
                $allItemCodes[] = $map[$this->normalize($raw)] ?? $raw;
            }
        }
        $itemResult = $this->fetchItemMaster(array_values(array_unique($allItemCodes)));
        $itemMaster = $itemResult['ok'] ? $itemResult['items'] : [];

        $receiveDetailCache = [];
        $accepted = [];

        foreach ($filtered as $invoice) {
            $reasons = [];
            $vendorMap = $this->supplierMap([(string) $invoice->vendor_no]);
            $vendorNo = $vendorMap[$this->normalize($invoice->vendor_no)] ?? (string) $invoice->vendor_no;

            if ($vendorResult['ok'] && ! isset($vendorMaster[$this->normalize($vendorNo)])) {
                $reasons[] = "Vendor '{$vendorNo}' belum ada di master vendor Accurate Online.";
            }

            $productMap = $this->productMap(
                $invoice->lines->pluck('item_no')->map(fn ($c) => (string) $c)->all()
            );

            if ($itemResult['ok']) {
                foreach ($invoice->lines as $line) {
                    $mapped = $productMap[$this->normalize($line->item_no)]
                        ?? (trim((string) ($line->mapped_item_no ?? '')) ?: (string) $line->item_no);
                    if (! isset($itemMaster[$this->normalize($mapped)])) {
                        $reasons[] = "Item '{$mapped}' belum ada di master item Accurate Online.";
                    }
                }
            }

            $reasons = array_merge(
                $reasons,
                $this->validateReceiveItemStrict(
                    $invoice,
                    $vendorNo,
                    $receiveResult,
                    $receiveMap,
                    $productMap,
                    $receiveDetailCache
                )
            );

            $reasons = array_values(array_unique(array_filter($reasons)));
            if ($reasons !== []) {
                $invoice->status = ExternalPurchaseInvoice::STATUS_INVALID;
                $invoice->message = implode(' ', $reasons);
                $invoice->save();
                $skipped[] = [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'message' => $invoice->message,
                ];
                continue;
            }

            $accepted[] = $invoice;
        }

        if ($accepted === []) {
            return ['ok' => true, 'message' => null, 'results' => [], 'skipped' => $skipped];
        }

        $payloads = [];
        $invoiceByIndex = [];
        $accountMeta = [];
        $accountMetaByInvoice = [];

        $this->ensureDbConnection();

        foreach ($accepted as $invoice) {
            $payload = $this->buildPayload($invoice);
            $invoice->payload = $this->encodeJson($payload);
            $invoice->save();

            $accounts = [];
            foreach (($payload['detailExpense'] ?? []) as $expense) {
                $code = trim((string) ($expense['accountNo'] ?? ''));
                if ($code === '') {
                    continue;
                }
                $accounts[] = $code;
                if (! isset($accountMeta[$code])) {
                    $name = trim((string) ($expense['expenseName'] ?? ''));
                    $accountMeta[$code] = [
                        'name' => $name !== '' ? $name : 'Akun ' . $code . ' (Auto)',
                        'date' => $invoice->trans_date?->format('d/m/Y') ?: now()->format('d/m/Y'),
                        'memo' => 'Dibuat otomatis dari import XML Purchase Invoice',
                    ];
                }
            }
            $accountMetaByInvoice[$invoice->id] = array_values(array_unique($accounts));

            $invoiceByIndex[count($payloads)] = $invoice;
            $payloads[] = $payload;
        }

        $neededAccounts = array_values(array_unique(array_merge([], ...array_values($accountMetaByInvoice))));
        $glResult = $this->ensureGlAccounts($neededAccounts, $accountMeta);

        if (! $glResult['ok']) {
            $failedCodes = $glResult['failed_codes'] ?? [];
            $keptPayloads = [];
            $keptInvoiceByIndex = [];
            $index = 0;
            foreach ($payloads as $payload) {
                $invoice = $invoiceByIndex[$index] ?? null;
                $index++;
                if (! $invoice) {
                    continue;
                }
                $used = $accountMetaByInvoice[$invoice->id] ?? [];
                $failed = array_values(array_intersect($used, $failedCodes));
                if ($failed !== [] || ($glResult['list_ok'] ?? true) === false) {
                    $invoice->status = ExternalPurchaseInvoice::STATUS_INVALID;
                    $invoice->message = 'Gagal menyiapkan akun GL di Accurate: ' . $glResult['message'];
                    $invoice->save();
                    $skipped[] = [
                        'id' => $invoice->id,
                        'invoice_number' => $invoice->invoice_number,
                        'message' => $invoice->message,
                    ];
                    continue;
                }
                $keptInvoiceByIndex[count($keptPayloads)] = $invoice;
                $keptPayloads[] = $payload;
            }
            $payloads = $keptPayloads;
            $invoiceByIndex = $keptInvoiceByIndex;
        }

        if ($payloads === []) {
            return ['ok' => true, 'message' => null, 'results' => [], 'skipped' => $skipped];
        }

        $groups = array_chunk($payloads, self::DOCS_PER_REQUEST);

        try {
            $responses = $this->client->bulkSaveMany('purchase-invoice', $groups, self::CONCURRENCY);
        } catch (\Throwable $e) {
            Log::error('Accurate bulk-save purchase-invoice gagal: ' . $e->getMessage());
            $responses = [];
        }

        $this->ensureDbConnection();

        $results = [];
        $offset = 0;

        foreach ($groups as $groupIndex => $groupPayloads) {
            $response = $responses[$groupIndex] ?? null;

            if ($response === null) {
                foreach ($groupPayloads as $localIndex => $payload) {
                    $invoice = $invoiceByIndex[$offset + $localIndex] ?? null;
                    if (! $invoice) {
                        continue;
                    }
                    $results[] = $this->finishInvoice(
                        $invoice,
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
                    $invoice = $invoiceByIndex[$offset + $localIndex] ?? null;
                    if (! $invoice) {
                        continue;
                    }

                    $single = $this->client->post('/accurate/api/purchase-invoice/save.do', $payload);
                    $ok = (bool) ($single['ok'] ?? false);
                    $doc = is_array($single['body']['d'] ?? null) ? $single['body']['d'] : [];

                    $results[] = $this->finishInvoice(
                        $invoice,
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
                $invoice = $invoiceByIndex[$offset + $localIndex] ?? null;
                if (! $invoice) {
                    continue;
                }

                $row = $groupResults[$localIndex] ?? null;
                if ($row === null) {
                    $results[] = $this->finishInvoice(
                        $invoice,
                        false,
                        [],
                        $response['message'] ?? 'Respons bulk Accurate tidak lengkap.',
                        $response
                    );
                    continue;
                }

                $results[] = $this->finishInvoice(
                    $invoice,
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
     * (DELETE /accurate/api/purchase-invoice/delete.do?id=...), baru hapus lokal.
     *
     * @return array{ok:bool,message:string}
     */
    public function deleteItem(ExternalPurchaseInvoice $invoice): array
    {
        if ($invoice->accurate_id !== null) {
            $result = $this->deleteAccurateDocument((int) $invoice->accurate_id);
            if (! ($result['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'message' => 'Gagal menghapus di Accurate Online: ' . ($result['message'] ?? 'Accurate menolak penghapusan.'),
                ];
            }
        } elseif ($invoice->hasAccurateDocument()) {
            return [
                'ok' => false,
                'message' => 'ID dokumen Accurate belum tersimpan. Upload ulang file untuk menyegarkan data duplikat sebelum menghapus.',
            ];
        }

        $this->ensureDbConnection();

        $key = $this->normalize($invoice->invoice_number);
        $invoice->lines()->delete();
        $invoice->expenses()->delete();
        $invoice->delete();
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
        $invoices = ExternalPurchaseInvoice::query()->whereIn('id', $ids)->get()->keyBy('id');

        $results = [];
        $deleted = 0;
        $failed = 0;

        foreach ($ids as $id) {
            $invoice = $invoices->get($id);
            if (! $invoice) {
                $failed++;
                $results[] = ['id' => $id, 'invoice_number' => null, 'ok' => false, 'message' => 'Data tidak ditemukan.'];
                continue;
            }

            $result = $this->deleteItem($invoice);
            if ($result['ok']) {
                $deleted++;
            } else {
                $failed++;
            }

            $results[] = [
                'id' => $id,
                'invoice_number' => $invoice->invoice_number,
                'vendor_no' => $invoice->vendor_no,
                'ok' => $result['ok'],
                'message' => $result['message'],
            ];
        }

        return ['ok' => true, 'results' => $results, 'deleted' => $deleted, 'failed' => $failed];
    }

    /**
     * @param  array<int,string>  $itemNos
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
     * Ambil seluruh Purchase Invoice yang sudah ada di Accurate Online.
     * Key = nomor invoice (nomor PI unik di Accurate).
     *
     * @return array{ok:bool,numbers:array<string,array<string,mixed>>,message:?string}
     */
    public function fetchExistingNumbers(bool $force = false): array
    {
        if (! $force) {
            $this->ensureDbConnection();
            $cached = Cache::get(self::CACHE_EXISTING);
            if (is_array($cached)) {
                return ['ok' => true, 'numbers' => $cached, 'message' => null];
            }
        }

        $numbers = [];
        $page = 1;
        $pageCount = 1;

        do {
            $result = $this->getWithRetry('/accurate/api/purchase-invoice/list.do', [
                'sp.pageSize' => 100,
                'sp.page' => $page,
                'fields' => 'id,number,billNumber,transDate,vendor',
            ]);

            if (! ($result['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'numbers' => [],
                    'message' => $result['message'] ?? 'Gagal mengambil daftar purchase invoice dari Accurate.',
                ];
            }

            foreach (($result['body']['d'] ?? []) as $row) {
                $number = trim((string) ($row['number'] ?? ''));
                if ($number === '') {
                    continue;
                }

                $vendorNo = trim((string) (
                    $row['vendor']['vendorNo']
                    ?? $row['vendorNo']
                    ?? $row['vendor']['no']
                    ?? ''
                ));
                $billNumber = trim((string) ($row['billNumber'] ?? ''));

                $entry = [
                    'id' => $row['id'] ?? null,
                    'number' => $row['number'] ?? null,
                ];

                $numbers[$this->normalize($number)] = $entry;

                if ($billNumber !== '' && $vendorNo !== '' && strcasecmp($billNumber, $number) !== 0) {
                    $numbers[$this->billLookupKey($vendorNo, $billNumber)] = $entry;
                }
            }

            $pageCount = (int) ($result['body']['sp']['pageCount'] ?? 1);
            $page++;
            if ($page <= $pageCount) {
                usleep(120000);
            }
        } while ($page <= $pageCount);

        $this->ensureDbConnection();
        Cache::put(self::CACHE_EXISTING, $numbers, 600);

        return ['ok' => true, 'numbers' => $numbers, 'message' => null];
    }

    /**
     * Ambil seluruh Receive Item di Accurate Online, key = nomor receive (RIID).
     *
     * @return array{ok:bool,items:array<string,array<string,mixed>>,message:?string}
     */
    public function fetchExistingReceiveItems(bool $force = false): array
    {
        if (! $force) {
            $this->ensureDbConnection();
            $cached = Cache::get(self::CACHE_RECEIVE_ITEMS);
            if (is_array($cached)) {
                return ['ok' => true, 'items' => $cached, 'message' => null];
            }
        }

        $items = [];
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
                    'items' => [],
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

                $items[$this->normalize($receiveNumber)] = [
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
                usleep(120000);
            }
        } while ($page <= $pageCount);

        $this->ensureDbConnection();
        Cache::put(self::CACHE_RECEIVE_ITEMS, $items, 600);

        return ['ok' => true, 'items' => $items, 'message' => null];
    }

    /**
     * @return array{ok:bool,vendors:array<string,array<string,mixed>>,message:?string}
     */
    public function fetchVendors(bool $force = false): array
    {
        if (! $force) {
            $this->ensureDbConnection();
            $cached = Cache::get(self::CACHE_VENDORS);
            if (is_array($cached)) {
                return ['ok' => true, 'vendors' => $cached, 'message' => null];
            }
        }

        $vendors = [];
        $page = 1;
        $pageCount = 1;

        do {
            $result = $this->getWithRetry('/accurate/api/vendor/list.do', [
                'sp.pageSize' => 100,
                'sp.page' => $page,
                'fields' => 'id,vendorNo,name',
            ]);

            if (! ($result['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'vendors' => [],
                    'message' => $result['message'] ?? 'Gagal mengambil daftar vendor dari Accurate.',
                ];
            }

            foreach (($result['body']['d'] ?? []) as $row) {
                $vendorNo = trim((string) ($row['vendorNo'] ?? ''));
                if ($vendorNo === '') {
                    continue;
                }
                $vendors[$this->normalize($vendorNo)] = [
                    'id' => $row['id'] ?? null,
                    'vendorNo' => $vendorNo,
                    'name' => $row['name'] ?? null,
                ];
            }

            $pageCount = (int) ($result['body']['sp']['pageCount'] ?? 1);
            $page++;
            if ($page <= $pageCount) {
                usleep(120000);
            }
        } while ($page <= $pageCount);

        $this->ensureDbConnection();
        Cache::put(self::CACHE_VENDORS, $vendors, 600);

        return ['ok' => true, 'vendors' => $vendors, 'message' => null];
    }

    /**
     * @return array{ok:bool,accounts:array<string,array<string,mixed>>,message:?string}
     */
    public function fetchGlAccounts(bool $force = false): array
    {
        if (! $force) {
            $this->ensureDbConnection();
            $cached = Cache::get(self::CACHE_GL);
            if (is_array($cached)) {
                return ['ok' => true, 'accounts' => $cached, 'message' => null];
            }
        }

        $accounts = [];
        $page = 1;
        $pageCount = 1;

        do {
            $result = $this->getWithRetry('/accurate/api/glaccount/list.do', [
                'sp.pageSize' => 100,
                'sp.page' => $page,
                'fields' => 'id,no,name,accountType',
            ]);

            if (! ($result['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'accounts' => [],
                    'message' => $result['message'] ?? 'Gagal mengambil daftar akun GL dari Accurate.',
                ];
            }

            foreach (($result['body']['d'] ?? []) as $row) {
                $no = trim((string) ($row['no'] ?? ''));
                if ($no === '') {
                    continue;
                }
                $accounts[$this->normalize($no)] = [
                    'id' => $row['id'] ?? null,
                    'no' => $no,
                    'name' => $row['name'] ?? null,
                    'accountType' => $row['accountType'] ?? null,
                ];
            }

            $pageCount = (int) ($result['body']['sp']['pageCount'] ?? 1);
            $page++;
            if ($page <= $pageCount) {
                usleep(120000);
            }
        } while ($page <= $pageCount);

        $this->ensureDbConnection();
        Cache::put(self::CACHE_GL, $accounts, 600);

        return ['ok' => true, 'accounts' => $accounts, 'message' => null];
    }

    /**
     * Pastikan semua akun GL yang dipakai detailExpense ada di Accurate Online;
     * akun yang belum ada dibuat otomatis lewat glaccount/save.do.
     *
     * @param  array<int,string>  $codes
     * @param  array<string,array{name:string,date:string,memo:string}>  $meta
     * @return array{ok:bool,list_ok:bool,failed_codes:array<int,string>,created:array<int,string>,message:?string}
     */
    public function ensureGlAccounts(array $codes, array $meta = []): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $codes))));
        if ($codes === []) {
            return ['ok' => true, 'list_ok' => true, 'failed_codes' => [], 'created' => [], 'message' => null];
        }

        $glResult = $this->fetchGlAccounts(true);
        if (! $glResult['ok']) {
            return [
                'ok' => false,
                'list_ok' => false,
                'failed_codes' => $codes,
                'created' => [],
                'message' => $glResult['message'] ?? 'Gagal mengambil daftar akun GL.',
            ];
        }

        $accounts = $glResult['accounts'];
        $created = [];
        $failed = [];
        $messages = [];

        foreach ($codes as $code) {
            $key = $this->normalize($code);
            if (isset($accounts[$key])) {
                continue;
            }

            $info = $meta[$code] ?? [
                'name' => 'Akun ' . $code . ' (Auto)',
                'date' => now()->format('d/m/Y'),
                'memo' => 'Dibuat otomatis dari import XML Purchase Invoice',
            ];

            $result = $this->createGlAccount($code, $info);
            if ($result['ok']) {
                $accounts[$key] = [
                    'id' => $result['id'],
                    'no' => $code,
                    'name' => $info['name'],
                    'accountType' => $this->guessAccountType($code),
                ];
                $created[] = $code;
            } else {
                $failed[] = $code;
                $messages[] = $code . ': ' . ($result['message'] ?? 'gagal dibuat');
            }
        }

        if ($created !== []) {
            $this->ensureDbConnection();
            Cache::put(self::CACHE_GL, $accounts, 600);
        }

        return [
            'ok' => $failed === [],
            'list_ok' => true,
            'failed_codes' => $failed,
            'created' => $created,
            'message' => $failed === [] ? null : implode('; ', $messages),
        ];
    }

    /**
     * @param  array{name:string,date:string,memo:string}  $info
     * @return array{ok:bool,id:?int,message:?string}
     */
    private function createGlAccount(string $code, array $info): array
    {
        $accountType = $this->guessAccountType($code);
        $payload = [
            'no' => $code,
            'name' => $info['name'] ?? ('Akun ' . $code . ' (Auto)'),
            'accountType' => $accountType,
            'currencyCode' => 'IDR',
            'asOf' => $info['date'] ?? now()->format('d/m/Y'),
            'openBalance' => 0,
            'memo' => $info['memo'] ?? 'Dibuat otomatis dari import XML Purchase Invoice',
        ];
        if (in_array($accountType, ['COGS', 'EXPENSE', 'REVENUE', 'OTHER_INCOME', 'OTHER_EXPENSE'], true)) {
            $payload['accountGroup'] = 'OPERATING';
        }

        $result = $this->client->post('/accurate/api/glaccount/save.do', $payload);
        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'id' => null,
                'message' => $result['message'] ?? 'Accurate menolak pembuatan akun GL.',
            ];
        }

        $doc = is_array($result['body']['d'] ?? null) ? $result['body']['d'] : [];

        return [
            'ok' => true,
            'id' => isset($doc['id']) ? (int) $doc['id'] : null,
            'message' => null,
        ];
    }

    private function guessAccountType(string $code): string
    {
        $code = trim($code);
        if (str_starts_with($code, '1106') || str_starts_with($code, '1105') || str_starts_with($code, '1107')) {
            return 'OTHER_CURRENT_ASSET';
        }
        if (str_starts_with($code, '2104') || str_starts_with($code, '2105') || str_starts_with($code, '2106')) {
            return 'OTHER_CURRENT_LIABILITY';
        }
        if (str_starts_with($code, '58') || str_starts_with($code, '5')) {
            return 'COGS';
        }
        if (str_starts_with($code, '6')) {
            return 'EXPENSE';
        }
        if (str_starts_with($code, '4')) {
            return 'REVENUE';
        }
        if (str_starts_with($code, '2')) {
            return 'OTHER_CURRENT_LIABILITY';
        }
        if (str_starts_with($code, '1')) {
            return 'OTHER_ASSET';
        }

        return 'EXPENSE';
    }

    /**
     * @param  array<string,mixed>  $line
     * @return array{warning:?string,info:?string}
     */
    private function validateLineItem(array $line, string $rawItem, string $mappedItem, ?array $item, ?string $itemError): array
    {
        if ($itemError !== null) {
            return [
                'warning' => 'Gagal verifikasi master item ke Accurate: ' . $itemError,
                'info' => null,
            ];
        }

        if ($item === null) {
            $label = $rawItem !== '' && $rawItem !== $mappedItem ? "{$rawItem} → {$mappedItem}" : ($rawItem !== '' ? $rawItem : '-');

            return [
                'warning' => "Item '{$label}' tidak ditemukan di master item Accurate Online.",
                'info' => null,
            ];
        }

        $unit1 = (string) ($item['unit1'] ?? '');
        $unit2 = (string) ($item['unit2'] ?? '');
        $ratio2 = $item['ratio2'] ?? null;
        $xmlUnit = trim((string) ($line['item_unit'] ?? ''));
        $xmlRatio = (float) ($line['unit_ratio'] ?? 1);

        $info = 'Accurate: ' . $mappedItem
            . ' · unit1=' . ($unit1 !== '' ? $unit1 : '-')
            . ', unit2=' . ($unit2 !== '' ? $unit2 : '-')
            . ', ratio2=' . ($ratio2 !== null ? $this->formatNumber((float) $ratio2) : '-');

        if ($xmlUnit === '') {
            return ['warning' => null, 'info' => $info];
        }

        $match1 = $unit1 !== '' && strcasecmp($xmlUnit, $unit1) === 0;
        $match2 = $unit2 !== '' && strcasecmp($xmlUnit, $unit2) === 0;

        if (! $match1 && ! $match2) {
            return [
                'warning' => "Satuan XML '" . $xmlUnit . "' tidak ada di master item Accurate (" . $info . ').',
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
     * @param  array<string,mixed>  $line
     * @param  array{ok:bool,items?:array<string,array<string,mixed>>,message:?string}  $receiveResult
     */
    private function validateReceiveLineWarning(array $line, string $vendorMapped, array $receiveResult, bool $vendorCheckOk): ?string
    {
        $riid = trim((string) ($line['receive_item_number'] ?? ''));
        if ($riid === '') {
            return null;
        }

        if (! ($receiveResult['ok'] ?? false)) {
            return 'Gagal verifikasi Receive Item \'' . $riid . '\' ke Accurate: ' . ($receiveResult['message'] ?? 'tidak diketahui');
        }

        $map = $receiveResult['items'] ?? [];
        $found = $map[$this->normalize($riid)] ?? null;
        if ($found === null) {
            return "Receive Item '{$riid}' belum ada di Accurate Online.";
        }

        if ($vendorCheckOk) {
            $riVendor = trim((string) ($found['vendorNo'] ?? ''));
            if ($riVendor !== '' && $this->normalize($riVendor) !== $this->normalize($vendorMapped)) {
                return "Receive Item '{$riid}' milik vendor {$riVendor}, berbeda dengan vendor invoice {$vendorMapped}.";
            }
        }

        return null;
    }

    /**
     * Validasi ketat tautan Receive Item (RIID) sebelum kirim:
     * - Receive Item harus ada di Accurate Online
     * - vendor harus cocok
     * - item harus ada di Receive Item dan qty PI tidak melebihi qty Receive Item
     *
     * @param  array<string,array<string,mixed>>  $receiveMap
     * @param  array<string,string>  $productMap
     * @param  array<string,array{ok:bool,items:array<string,float>,message:?string}>  $detailCache
     * @return array<int,string>
     */
    private function validateReceiveItemStrict(
        ExternalPurchaseInvoice $invoice,
        string $vendorNo,
        array $receiveResult,
        array $receiveMap,
        array $productMap,
        array &$detailCache
    ): array {
        $reasons = [];
        $riLines = [];
        foreach ($invoice->lines as $line) {
            $riid = trim((string) ($line->receive_item_number ?? ''));
            if ($riid !== '') {
                $riLines[$riid][] = $line;
            }
        }
        if ($riLines === []) {
            return [];
        }

        if (! ($receiveResult['ok'] ?? false)) {
            return ['Gagal mengecek Receive Item ke Accurate: ' . ($receiveResult['message'] ?? 'tidak diketahui')];
        }

        foreach ($riLines as $riid => $lines) {
            $key = $this->normalize($riid);
            $found = $receiveMap[$key] ?? null;
            if ($found === null) {
                $reasons[] = "Receive Item '{$riid}' belum ada di Accurate Online.";
                continue;
            }

            $riVendor = trim((string) ($found['vendorNo'] ?? ''));
            if ($riVendor !== '' && $this->normalize($riVendor) !== $this->normalize($vendorNo)) {
                $reasons[] = "Receive Item '{$riid}' milik vendor {$riVendor}, berbeda dengan vendor invoice {$vendorNo}.";
                continue;
            }

            $detail = $this->fetchReceiveItemDetailCached($riid, $found, $detailCache);
            if (! $detail['ok']) {
                $reasons[] = "Gagal mengecek isi Receive Item '{$riid}': " . ($detail['message'] ?? 'tidak diketahui');
                continue;
            }

            $riQtyByItem = $detail['items'];
            $piQtyByItem = [];
            foreach ($lines as $line) {
                $mapped = $productMap[$this->normalize($line->item_no)]
                    ?? (trim((string) ($line->mapped_item_no ?? '')) ?: (string) $line->item_no);
                $itemKey = $this->normalize($mapped);
                if (! array_key_exists($itemKey, $riQtyByItem)) {
                    $reasons[] = "Item '{$mapped}' tidak ada di Receive Item '{$riid}'.";
                    continue;
                }
                $piQtyByItem[$itemKey] = ($piQtyByItem[$itemKey] ?? 0.0) + (float) $line->quantity;
            }

            foreach ($piQtyByItem as $itemKey => $qty) {
                $riQty = (float) $riQtyByItem[$itemKey];
                if ($qty > $riQty + 0.000001) {
                    $reasons[] = "Qty item '{$itemKey}' di Purchase Invoice (" . $this->formatNumber($qty)
                        . ') melebihi qty Receive Item ' . $riid . ' (' . $this->formatNumber($riQty) . ').';
                }
            }
        }

        return $reasons;
    }

    /**
     * @param  array<string,mixed>  $receiveRow
     * @param  array<string,array{ok:bool,items:array<string,float>,message:?string}>  $cache
     * @return array{ok:bool,items:array<string,float>,message:?string}
     */
    private function fetchReceiveItemDetailCached(string $riid, array $receiveRow, array &$cache): array
    {
        $key = $this->normalize($riid);
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $id = isset($receiveRow['id']) ? (int) $receiveRow['id'] : null;
        if ($id === null) {
            return $cache[$key] = [
                'ok' => false,
                'items' => [],
                'message' => 'ID Receive Item belum tersedia (upload ulang XML untuk menyegarkan data).',
            ];
        }

        $result = $this->getWithRetry('/accurate/api/receive-item/detail.do', ['id' => $id]);
        if (! ($result['ok'] ?? false)) {
            return $cache[$key] = [
                'ok' => false,
                'items' => [],
                'message' => $result['message'] ?? 'Accurate menolak permintaan detail.',
            ];
        }

        $detail = $result['body']['d'] ?? [];
        $items = [];
        foreach (($detail['detailItem'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $itemNo = trim((string) ($row['item']['no'] ?? $row['itemNo'] ?? ''));
            if ($itemNo === '') {
                continue;
            }
            $normalized = $this->normalize($itemNo);
            $items[$normalized] = ($items[$normalized] ?? 0.0) + (float) ($row['quantity'] ?? 0);
        }

        usleep(120000);

        return $cache[$key] = ['ok' => true, 'items' => $items, 'message' => null];
    }

    /**
     * @return array<string,string>
     */
    private function supplierMap(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $codes))));
        if ($codes === []) {
            return [];
        }

        $map = [];
        $rows = MappingSupplier::query()
            ->whereIn('kode_internal', $codes)
            ->orderBy('id')
            ->get(['kode_internal', 'kode_external']);

        foreach ($rows as $row) {
            $internal = $this->normalize($row->kode_internal);
            $external = trim((string) $row->kode_external);
            if ($internal !== '' && $external !== '') {
                $map[$internal] = $external;
            }
        }

        return $map;
    }

    /**
     * @return array<string,string>
     */
    private function productMap(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $codes))));
        if ($codes === []) {
            return [];
        }

        $map = [];
        $rows = MappingProduct::query()
            ->whereIn('kode_item_internal', $codes)
            ->orderBy('id')
            ->get(['kode_item_internal', 'kode_item_external']);

        foreach ($rows as $row) {
            $internal = $this->normalize($row->kode_item_internal);
            $external = trim((string) $row->kode_item_external);
            if ($internal !== '' && $external !== '') {
                $map[$internal] = $external;
            }
        }

        return $map;
    }

    /**
     * Peta kode akun GL (yang dipakai di payload/jurnal) => nama akun
     * dari master Accurate Online, dengan fallback ke mapping_journal_accounts.
     *
     * @param  array<int,string|null>  $codes
     * @return array<string,string>
     */
    public function glAccountNameMap(array $codes): array
    {
        $wanted = [];
        foreach ($codes as $code) {
            $normalized = $this->normalize((string) $code);
            if ($normalized !== '') {
                $wanted[$normalized] = true;
            }
        }

        if ($wanted === []) {
            return [];
        }

        $this->ensureDbConnection();
        $cached = Cache::get(self::CACHE_GL);

        if (! is_array($cached)) {
            $result = $this->fetchGlAccounts();
            $cached = ($result['ok'] ?? false) && is_array($result['accounts'] ?? null)
                ? $result['accounts']
                : [];
        }

        $names = [];
        foreach (array_keys($wanted) as $code) {
            $entry = $cached[$code] ?? null;
            if (is_array($entry)) {
                $name = trim((string) ($entry['name'] ?? ''));
                if ($name !== '') {
                    $names[$code] = $name;
                }
            }
        }

        $missing = array_values(array_diff(array_keys($wanted), array_keys($names)));
        if ($missing !== []) {
            $rows = MappingJournalAccount::query()
                ->where('is_active', true)
                ->where(function ($query) use ($missing) {
                    $query->whereIn('kode_external', $missing)
                        ->orWhereIn('kode_internal', $missing);
                })
                ->get(['kode_internal', 'kode_external', 'nama_internal', 'nama_external']);

            foreach ($rows as $row) {
                $external = $this->normalize($row->kode_external);
                $internal = $this->normalize($row->kode_internal);
                $externalName = trim((string) $row->nama_external);
                $internalName = trim((string) $row->nama_internal);

                if ($external !== '' && isset($wanted[$external]) && ! isset($names[$external]) && $externalName !== '') {
                    $names[$external] = $externalName;
                }

                if ($internal !== '' && isset($wanted[$internal]) && ! isset($names[$internal])) {
                    // Kode yang diminta bisa kode internal XML; utamakan nama
                    // external (nama akun Accurate Online), lalu nama internal.
                    $names[$internal] = $externalName !== '' ? $externalName : $internalName;
                }
            }
        }

        return $names;
    }

    /**
     * @return array<string,string>
     */
    private function journalAccountMap(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $codes))));
        if ($codes === []) {
            return [];
        }

        $map = [];
        $rows = MappingJournalAccount::query()
            ->where('is_active', true)
            ->whereIn('kode_internal', $codes)
            ->orderBy('id')
            ->get(['kode_internal', 'kode_external']);

        foreach ($rows as $row) {
            $internal = $this->normalize($row->kode_internal);
            $external = trim((string) $row->kode_external);
            if ($internal !== '' && $external !== '') {
                $map[$internal] = $external;
            }
        }

        return $map;
    }

    /**
     * @param  array<int,ExternalPurchaseInvoiceLine>  $lines
     */
    private function computePpn(array $lines): float
    {
        $total = 0.0;
        foreach ($lines as $line) {
            $code = strtoupper(trim((string) ($line->tax_code ?? '')));
            $rate = self::LINE_TAX_RATES[$code] ?? 0.0;
            if ($rate <= 0) {
                continue;
            }
            $total += $this->lineNetAmount($line) * $rate;
        }

        return round($total, 2);
    }

    private function lineNetAmount(ExternalPurchaseInvoiceLine $line): float
    {
        $gross = (float) $line->quantity * (float) $line->unit_price;
        $disc = $line->disc_percent !== null ? (float) $line->disc_percent : 0.0;
        if ($disc != 0.0) {
            $gross -= $gross * $disc / 100.0;
        }

        return $gross;
    }

    /**
     * @param  array<string,mixed>  $doc
     * @param  array<string,mixed>  $response
     * @return array<string,mixed>
     */
    private function finishInvoice(
        ExternalPurchaseInvoice $invoice,
        bool $ok,
        array $doc,
        ?string $message,
        array $response
    ): array {
        if ($ok) {
            $invoice->status = ExternalPurchaseInvoice::STATUS_SUBMITTED;
            $invoice->accurate_id = isset($doc['id']) ? (int) $doc['id'] : $invoice->accurate_id;
            $invoice->accurate_number = $doc['number'] ?? $invoice->accurate_number;
            $invoice->accurate_status = $doc['statusName'] ?? $doc['status'] ?? null;
            $invoice->message = null;
            $invoice->submitted_at = now();
            $invoice->response = $this->encodeJson($response);
            $invoice->save();
            $this->rememberSubmitted($invoice);
        } else {
            $invoice->status = ExternalPurchaseInvoice::STATUS_FAILED;
            $invoice->message = $message ?: 'Accurate menolak dokumen.';
            $invoice->response = $this->encodeJson($response);
            $invoice->save();
        }

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'ok' => $ok,
            'status' => $invoice->status,
            'accurate_number' => $invoice->accurate_number,
            'message' => $invoice->message,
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
        $url = $this->client->host() . '/accurate/api/purchase-invoice/delete.do?id=' . $id;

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

    private function rememberSubmitted(ExternalPurchaseInvoice $invoice): void
    {
        $this->ensureDbConnection();
        $cached = Cache::get(self::CACHE_EXISTING);
        if (! is_array($cached)) {
            return;
        }

        $entry = [
            'id' => $invoice->accurate_id,
            'number' => $invoice->accurate_number,
        ];

        $cached[$this->normalize($invoice->invoice_number)] = $entry;
        $cached[$this->billLookupKey(
            (string) ($invoice->vendor_no_mapped ?: $invoice->vendor_no),
            (string) $invoice->invoice_number
        )] = $entry;
        $this->ensureDbConnection();
        Cache::put(self::CACHE_EXISTING, $cached, 600);
    }

    private function forgetCachedExisting(string $key): void
    {
        $this->ensureDbConnection();
        $cached = Cache::get(self::CACHE_EXISTING);
        if (! is_array($cached)) {
            return;
        }

        $target = $cached[$key] ?? null;
        unset($cached[$key]);

        if (is_array($target)) {
            foreach ($cached as $cacheKey => $entry) {
                if (! str_starts_with((string) $cacheKey, 'bill|') || ! is_array($entry)) {
                    continue;
                }
                if (($target['id'] ?? null) !== null && ($entry['id'] ?? null) === $target['id']) {
                    unset($cached[$cacheKey]);
                }
            }
        }

        $this->ensureDbConnection();
        Cache::put(self::CACHE_EXISTING, $cached, 600);
    }

    private function ensureDbConnection(): void
    {
        try {
            DB::select('SELECT 1');
        } catch (\Throwable) {
            DB::reconnect();
        }
    }

    private function billLookupKey(string $vendorNo, string $billNumber): string
    {
        return 'bill|' . $this->normalize($vendorNo) . '|' . $this->normalize($billNumber);
    }

    /**
     * @param  array<string,array<string,mixed>>  $existing
     * @return array<string,mixed>|null
     */
    private function findExisting(array $existing, string $number, string $vendorNo): ?array
    {
        $byNumber = $existing[$this->normalize($number)] ?? null;
        if (is_array($byNumber)) {
            return $byNumber;
        }

        $byBill = $existing[$this->billLookupKey($vendorNo, $number)] ?? null;

        return is_array($byBill) ? $byBill : null;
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

    private function localKey(?string $vendorNo, ?string $invoiceNumber): string
    {
        return $this->normalize($vendorNo) . '|' . $this->normalize($invoiceNumber);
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
