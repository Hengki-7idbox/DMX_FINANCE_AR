<?php

namespace App\Http\Controllers;

use App\Models\ExternalPurchaseInvoice;
use App\Models\ExternalPurchaseInvoiceExpense;
use App\Models\ExternalPurchaseInvoiceLine;
use App\Models\Supplier;
use App\Services\ExternalPurchaseInvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ExternalPurchaseInvoiceController extends Controller
{
    public function index(Request $request)
    {
        $now = now();

        $monthInput = $request->query('month');
        $month = ($monthInput === null || $monthInput === '') ? (string) $now->month : (string) $monthInput;
        if ($month !== 'all') {
            $month = (int) $month;
            if ($month < 1 || $month > 12) {
                $month = (int) $now->month;
            }
            $month = (string) $month;
        }

        $yearInput = $request->query('year');
        $year = ($yearInput === null || $yearInput === '') ? (string) $now->year : (string) $yearInput;
        if ($year !== 'all') {
            $year = (int) $year;
            if ($year < 2000 || $year > 2100) {
                $year = (int) $now->year;
            }
            $year = (string) $year;
        }

        $supplier = trim((string) $request->query('supplier', ''));
        if ($supplier === 'all') {
            $supplier = '';
        }

        $taxFilter = (string) $request->query('tax', 'all');
        if (! in_array($taxFilter, ['all', 'taxable', 'non_taxable'], true)) {
            $taxFilter = 'all';
        }

        $status = (string) $request->query('status', 'all');
        if (! in_array($status, ['all', 'new', 'exists', 'exists_diff', 'submitted', 'failed', 'invalid', 'warning'], true)) {
            $status = 'all';
        }

        $search = trim((string) $request->query('q', ''));

        $base = ExternalPurchaseInvoice::query()
            ->when($month !== 'all', fn ($query) => $query->whereMonth('trans_date', (int) $month))
            ->when($year !== 'all', fn ($query) => $query->whereYear('trans_date', (int) $year))
            ->when($supplier !== '', fn ($query) => $query->where('vendor_no', $supplier))
            ->when($taxFilter === 'taxable', fn ($query) => $query->where('taxable', true))
            ->when($taxFilter === 'non_taxable', fn ($query) => $query->where('taxable', false))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('invoice_number', 'like', '%' . $search . '%')
                        ->orWhere('vendor_no', 'like', '%' . $search . '%')
                        ->orWhere('vendor_no_mapped', 'like', '%' . $search . '%')
                        ->orWhere('vendor_name', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%')
                        ->orWhere('transaction_id', 'like', '%' . $search . '%');
                });
            });

        $stats = [
            'total' => (clone $base)->count(),
            'new' => (clone $base)->where('status', ExternalPurchaseInvoice::STATUS_NEW)->count(),
            'exists' => (clone $base)->where('status', ExternalPurchaseInvoice::STATUS_EXISTS)->count(),
            'exists_diff' => (clone $base)->where('status', ExternalPurchaseInvoice::STATUS_EXISTS_DIFF)->count(),
            'submitted' => (clone $base)->where('status', ExternalPurchaseInvoice::STATUS_SUBMITTED)->count(),
            'failed' => (clone $base)->where('status', ExternalPurchaseInvoice::STATUS_FAILED)->count(),
            'invalid' => (clone $base)->where('status', ExternalPurchaseInvoice::STATUS_INVALID)->count(),
            'warning' => (clone $base)->where('warning_count', '>', 0)->count(),
            'taxable' => (clone $base)->where('taxable', true)->count(),
        ];

        $listQuery = clone $base;
        if ($status === 'warning') {
            $listQuery->where('warning_count', '>', 0);
        } elseif ($status !== 'all') {
            $listQuery->where('status', $status);
        }

        $items = $listQuery
            ->withCount(['lines', 'expenses'])
            ->orderByDesc('trans_date')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $eligibleBase = clone $base;
        if ($status === 'warning') {
            $eligibleBase->where('warning_count', '>', 0);
        } elseif ($status !== 'all') {
            $eligibleBase->where('status', $status);
        }

        $eligibleIds = (clone $eligibleBase)
            ->whereIn('status', [ExternalPurchaseInvoice::STATUS_NEW, ExternalPurchaseInvoice::STATUS_FAILED])
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $eligibleTaxableCount = (clone $eligibleBase)
            ->whereIn('status', [ExternalPurchaseInvoice::STATUS_NEW, ExternalPurchaseInvoice::STATUS_FAILED])
            ->where('taxable', true)
            ->count();

        $supplierCodes = ExternalPurchaseInvoice::query()
            ->select('vendor_no')
            ->distinct()
            ->orderBy('vendor_no')
            ->pluck('vendor_no')
            ->filter()
            ->values();

        $supplierNames = Supplier::query()
            ->where('source_type', 'external')
            ->whereIn('supplier_code', $supplierCodes->all())
            ->orderBy('id')
            ->get(['supplier_code', 'supplier_name'])
            ->groupBy('supplier_code')
            ->map(function ($rows) {
                $names = $rows->pluck('supplier_name')->map(fn ($name) => trim((string) $name))->filter()->unique()->values();

                return $names->count() === 1 ? (string) $names->first() : '';
            });

        $suppliers = $supplierCodes
            ->map(fn ($code) => [
                'code' => (string) $code,
                'name' => $supplierNames[(string) $code] ?? '',
            ])
            ->values();

        $years = ExternalPurchaseInvoice::query()
            ->whereNotNull('trans_date')
            ->pluck('trans_date')
            ->map(function ($date) {
                if ($date instanceof \DateTimeInterface) {
                    return (int) $date->format('Y');
                }

                return (int) substr((string) $date, 0, 4);
            })
            ->filter()
            ->push((int) $now->year)
            ->unique()
            ->sortDesc()
            ->values();

        if ($year !== 'all' && ! $years->contains((int) $year)) {
            $years->push((int) $year);
            $years = $years->sortDesc()->values();
        }

        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return view('external-desktop.purchase-invoice', compact(
            'items',
            'stats',
            'suppliers',
            'years',
            'months',
            'month',
            'year',
            'supplier',
            'taxFilter',
            'status',
            'search',
            'eligibleIds',
            'eligibleTaxableCount'
        ));
    }

    public function upload(Request $request, ExternalPurchaseInvoiceService $service)
    {
        @set_time_limit(0);

        $request->validate([
            'file' => ['required', 'file', 'max:51200'],
        ]);

        $file = $request->file('file');
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, ['xml', 'txt'], true)) {
            return back()->with('error', 'File harus berformat XML (.xml / .txt).');
        }

        try {
            $result = $service->import(
                $file->getRealPath(),
                $file->getClientOriginalName(),
                auth()->id()
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Gagal memproses XML: ' . $e->getMessage());
        }

        $message = sprintf(
            'Upload selesai: %s dokumen Add diproses (%s baru, %s sudah ada di Accurate Online, %s terkirim sebelumnya dipertahankan).',
            number_format($result['total_add'], 0, ',', '.'),
            number_format($result['new'], 0, ',', '.'),
            number_format($result['exists'], 0, ',', '.'),
            number_format($result['submitted_preserved'], 0, ',', '.')
        );

        if ($result['ignored_del'] > 0) {
            $message .= ' ' . number_format($result['ignored_del'], 0, ',', '.') . ' node Del diabaikan.';
        }

        if ($result['warning_lines'] > 0) {
            $message .= ' ' . number_format($result['warning_lines'], 0, ',', '.') . ' baris punya peringatan item/satuan/Receive Item.';
        }

        $warnings = [];
        if (! $result['duplicate_check_ok']) {
            $warnings[] = 'Pengecekan duplikat ke Accurate gagal: ' . ($result['duplicate_check_message'] ?? 'tidak diketahui');
        }
        if (! $result['item_check_ok']) {
            $warnings[] = 'Pengecekan master item ke Accurate gagal: ' . ($result['item_check_message'] ?? 'tidak diketahui');
        }
        if (! ($result['vendor_check_ok'] ?? true)) {
            $warnings[] = 'Pengecekan master vendor ke Accurate gagal: ' . ($result['vendor_check_message'] ?? 'tidak diketahui');
        }
        if (! ($result['receive_check_ok'] ?? true)) {
            $warnings[] = 'Pengecekan Receive Item ke Accurate gagal: ' . ($result['receive_check_message'] ?? 'tidak diketahui');
        }

        $redirect = redirect()->route('external-purchase-invoices.index')->with('success', $message);
        if ($warnings !== []) {
            $redirect->with('warning', implode(' ', $warnings));
        }

        return $redirect;
    }

    public function submit(Request $request, ExternalPurchaseInvoiceService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
            'refresh' => ['sometimes', 'boolean'],
        ]);

        try {
            $result = $service->submitDrafts($data['ids'], $request->boolean('refresh', true));
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => 'Gagal mengirim ke Accurate: ' . $e->getMessage(),
                'results' => [],
                'skipped' => [],
            ], 500);
        }

        return response()->json($result);
    }

    public function detail(ExternalPurchaseInvoice $item, ExternalPurchaseInvoiceService $service): JsonResponse
    {
        $compareError = null;

        if ($item->canCompare() && $item->compared_at === null) {
            $result = $service->compareExisting($item, false);
            if (! $result['ok']) {
                $compareError = $result['message'];
            }
            $item->refresh();
        }

        $item->load(['lines', 'expenses']);
        $summary = $service->summarize($item);

        $glCodes = [$item->ap_account, '110610'];
        $compareData = $this->decodeJson($item->compare_data);
        if (! empty($compareData['ap_account_no'])) {
            $glCodes[] = $compareData['ap_account_no'];
        }
        foreach ($item->expenses as $expense) {
            $glCodes[] = $expense->mapped_account ?: $expense->gl_account;
        }
        $glAccounts = $service->glAccountNameMap($glCodes);

        return response()->json([
            'item' => $this->itemPayload($item),
            'lines' => $item->lines->map(fn (ExternalPurchaseInvoiceLine $line) => $this->linePayload($line))->values(),
            'expenses' => $item->expenses->map(fn (ExternalPurchaseInvoiceExpense $expense) => $this->expensePayload($expense))->values(),
            'summary' => $summary,
            'gl_accounts' => $glAccounts,
            'compare_error' => $compareError,
        ]);
    }

    public function compare(ExternalPurchaseInvoice $item, ExternalPurchaseInvoiceService $service): JsonResponse
    {
        try {
            $result = $service->compareExisting($item, true);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => 'Gagal membandingkan item: ' . $e->getMessage(),
                'status' => $item->status,
                'compare' => [],
                'diff_count' => 0,
            ], 500);
        }

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function compareBulk(Request $request, ExternalPurchaseInvoiceService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
        ]);

        try {
            $result = $service->compareMany($data['ids']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => 'Gagal membandingkan item: ' . $e->getMessage(),
                'results' => [],
                'compared' => 0,
                'different' => 0,
                'failed' => count($data['ids']),
            ], 500);
        }

        return response()->json($result);
    }

    public function destroy(ExternalPurchaseInvoice $item, ExternalPurchaseInvoiceService $service): JsonResponse
    {
        try {
            $result = $service->deleteItem($item);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => 'Gagal menghapus dokumen: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function destroyBulk(Request $request, ExternalPurchaseInvoiceService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
        ]);

        try {
            $result = $service->deleteMany($data['ids']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => 'Gagal menghapus dokumen: ' . $e->getMessage(),
                'results' => [],
                'deleted' => 0,
                'failed' => count($data['ids']),
            ], 500);
        }

        return response()->json($result);
    }

    /**
     * @return array<string,mixed>
     */
    private function itemPayload(ExternalPurchaseInvoice $item): array
    {
        return [
            'id' => $item->id,
            'vendor_no' => $item->vendor_no,
            'vendor_no_mapped' => $item->vendor_no_mapped,
            'vendor_name' => $item->vendor_name,
            'invoice_number' => $item->invoice_number,
            'transaction_id' => $item->transaction_id,
            'sequence_no' => $item->sequence_no,
            'trans_date' => $item->trans_date?->format('Y-m-d'),
            'ship_date' => $item->ship_date?->format('Y-m-d'),
            'tax_date' => $item->tax_date?->format('Y-m-d'),
            'currency_code' => $item->currency_code,
            'rate' => $item->rate,
            'fiscal_rate' => $item->fiscal_rate,
            'taxable' => $item->taxable,
            'inclusive_tax' => $item->inclusive_tax,
            'tax1_code' => $item->tax1_code,
            'tax2_code' => $item->tax2_code,
            'tax1_rate' => $item->tax1_rate,
            'tax2_rate' => $item->tax2_rate,
            'inv_tax_no1' => $item->inv_tax_no1,
            'inv_tax_no2' => $item->inv_tax_no2,
            'payment_term_name' => $item->payment_term_name,
            'warehouse_name' => $item->warehouse_name,
            'description' => $item->description,
            'total_amount' => $item->total_amount,
            'cash_discount' => $item->cash_discount,
            'cash_disc_percent' => $item->cash_disc_percent,
            'po_number' => $item->po_number,
            'ap_account' => $item->ap_account,
            'fob' => $item->fob,
            'branch_code' => $item->branch_code,
            'status' => $item->status,
            'warning_count' => $item->warning_count,
            'accurate_id' => $item->accurate_id,
            'accurate_number' => $item->accurate_number,
            'accurate_status' => $item->accurate_status,
            'message' => $item->message,
            'source_file' => $item->source_file,
            'uploaded_at' => $item->uploaded_at?->format('d/m/Y H:i'),
            'submitted_at' => $item->submitted_at?->format('d/m/Y H:i'),
            'payload' => $this->decodeJson($item->payload),
            'response' => $this->decodeJson($item->response),
            'compare_data' => $this->decodeJson($item->compare_data),
            'compared_at' => $item->compared_at?->format('d/m/Y H:i'),
            'raw_data' => $this->decodeJson($item->raw_data),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function linePayload(ExternalPurchaseInvoiceLine $line): array
    {
        return [
            'id' => $line->id,
            'line_no' => $line->line_no,
            'key_id' => $line->key_id,
            'item_no' => $line->item_no,
            'mapped_item_no' => $line->mapped_item_no,
            'description' => $line->description,
            'quantity' => $line->quantity,
            'item_unit' => $line->item_unit,
            'unit_ratio' => $line->unit_ratio,
            'bruto_unit_price' => $line->bruto_unit_price,
            'unit_price' => $line->unit_price,
            'disc_percent' => $line->disc_percent,
            'tax_code' => $line->tax_code,
            'warehouse_id' => $line->warehouse_id,
            'receive_item_number' => $line->receive_item_number,
            'receive_seq' => $line->receive_seq,
            'accurate_unit_info' => $line->accurate_unit_info,
            'validation_warning' => $line->validation_warning,
            'raw_data' => $this->decodeJson($line->raw_data),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function expensePayload(ExternalPurchaseInvoiceExpense $expense): array
    {
        return [
            'id' => $expense->id,
            'line_no' => $expense->line_no,
            'key_id' => $expense->key_id,
            'gl_account' => $expense->gl_account,
            'mapped_account' => $expense->mapped_account,
            'gl_amount' => $expense->gl_amount,
            'description' => $expense->description,
            'apply_to_item' => $expense->apply_to_item,
            'charge_to_vendor' => $expense->charge_to_vendor,
            'raw_data' => $this->decodeJson($expense->raw_data),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function decodeJson(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
