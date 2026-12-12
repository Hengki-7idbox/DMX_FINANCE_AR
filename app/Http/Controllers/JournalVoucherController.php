<?php

namespace App\Http\Controllers;

use App\Models\JournalVoucher;
use App\Models\JournalVoucherImport;
use App\Models\MappingJournalAccount;
use App\Services\JournalVoucherExternalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class JournalVoucherController extends Controller
{
    public function index(Request $request)
    {
        $tab = (string) $request->query('tab', 'external-lama');
        if (! in_array($tab, ['internal', 'external', 'external-lama'], true)) {
            $tab = 'external-lama';
        }

        $dari = $request->query('dari');
        $sampai = $request->query('sampai');
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $vouchers = collect();
        $summary = ['count' => 0, 'total' => 0.0, 'ready' => 0, 'sent' => 0, 'exists' => 0, 'failed' => 0, 'reverted' => 0, 'skipped' => 0];
        $eligibleIds = collect();

        if ($tab === 'external-lama') {
            if ($dari === null && $sampai === null) {
                $maxDate = JournalVoucher::max('trans_date');
                if ($maxDate !== null) {
                    $dari = substr((string) $maxDate, 0, 7) . '-01';
                    $sampai = date('Y-m-t', strtotime((string) $maxDate));
                } else {
                    $dari = now()->startOfMonth()->toDateString();
                    $sampai = now()->endOfMonth()->toDateString();
                }
            }

            $query = JournalVoucher::query()->withCount('lines');

            if ($dari) {
                $query->where('trans_date', '>=', $dari);
            }
            if ($sampai) {
                $query->where('trans_date', '<=', $sampai);
            }
            if ($status !== '' && array_key_exists($status, JournalVoucher::STATUS_LABELS)) {
                $query->where('status', $status);
            }
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('number', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%')
                        ->orWhere('message', 'like', '%' . $search . '%');
                });
            }

            $vouchers = $query
                ->orderByDesc('trans_date')
                ->orderByDesc('id')
                ->get();

            $summary = [
                'count' => $vouchers->count(),
                'total' => (float) $vouchers->sum('amount'),
                'ready' => $vouchers->where('status', JournalVoucher::STATUS_READY)->count(),
                'sent' => $vouchers->where('status', JournalVoucher::STATUS_SENT)->count(),
                'exists' => $vouchers->where('status', JournalVoucher::STATUS_EXISTS)->count(),
                'failed' => $vouchers->where('status', JournalVoucher::STATUS_FAILED)->count(),
                'reverted' => $vouchers->where('status', JournalVoucher::STATUS_REVERTED)->count(),
                'skipped' => $vouchers->where('status', JournalVoucher::STATUS_SKIPPED)->count(),
            ];

            $eligibleStatuses = [
                JournalVoucher::STATUS_READY,
                JournalVoucher::STATUS_FAILED,
                JournalVoucher::STATUS_REVERTED,
            ];
            $eligibleIds = $vouchers
                ->filter(fn (JournalVoucher $voucher) => in_array($voucher->status, $eligibleStatuses, true))
                ->pluck('id')
                ->values();
        }

        $lastUpload = JournalVoucherImport::latest('id')->first();

        $unmappedAccounts = JournalVoucher::query()
            ->where('status', JournalVoucher::STATUS_SKIPPED)
            ->where('message', 'like', 'Akun belum dimapping%')
            ->count();

        return view('internal.journal-vouchers.index', compact(
            'tab',
            'vouchers',
            'summary',
            'eligibleIds',
            'lastUpload',
            'dari',
            'sampai',
            'search',
            'status',
            'unmappedAccounts'
        ));
    }

    public function import(Request $request, JournalVoucherExternalService $service)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xml', 'max:51200'],
        ]);

        $file = $request->file('file');
        $content = file_get_contents($file->getRealPath());
        if ($content === false) {
            return back()->with('error', 'File XML tidak bisa dibaca.');
        }

        @ini_set('memory_limit', '-1');

        try {
            $result = $service->store($content, $file->getClientOriginalName(), $request->user()?->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = "Import Jurnal Voucher selesai: {$result['created']} baru, "
            . "{$result['updated']} diperbarui, {$result['skipped']} dilewati, "
            . "{$result['line_count']} baris akun, total Rp "
            . number_format($result['total_amount'], 2, ',', '.') . '.';

        return redirect()
            ->route('internal-journal-vouchers.index', ['tab' => 'external-lama'])
            ->with('success', $message)
            ->with('import_warnings', $result['warnings']);
    }

    public function push(Request $request, JournalVoucherExternalService $service): JsonResponse
    {
        @set_time_limit(0);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $results = $service->push(
            array_map('intval', $data['ids']),
            (bool) ($data['dry_run'] ?? false),
            $request->user()?->id
        );

        return response()->json(['ok' => true, 'results' => $results]);
    }

    public function revert(Request $request, JournalVoucherExternalService $service): JsonResponse
    {
        @set_time_limit(0);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $results = $service->revert(array_map('intval', $data['ids']), $request->user()?->id);

        return response()->json(['ok' => true, 'results' => $results]);
    }

    public function refresh(Request $request, JournalVoucherExternalService $service): JsonResponse
    {
        @set_time_limit(0);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $results = $service->refresh(array_map('intval', $data['ids']));

        return response()->json(['ok' => true, 'results' => $results]);
    }

    public function detail(JournalVoucher $voucher): JsonResponse
    {
        $voucher->load('lines');

        $codes = $voucher->lines->pluck('account_internal')
            ->merge($voucher->lines->pluck('account_external'))
            ->filter()
            ->unique()
            ->values();

        $names = MappingJournalAccount::query()
            ->whereIn('kode_internal', $codes->all())
            ->get(['kode_internal', 'nama_internal', 'nama_external'])
            ->mapWithKeys(fn (MappingJournalAccount $mapping) => [
                $mapping->kode_internal => $mapping->nama_internal ?: $mapping->nama_external,
            ])
            ->all();

        return response()->json([
            'ok' => true,
            'voucher' => [
                'id' => $voucher->id,
                'number' => $voucher->number,
                'trans_date' => $voucher->trans_date?->format('d/m/Y'),
                'description' => $voucher->description,
                'status' => $voucher->status,
                'status_label' => JournalVoucher::STATUS_LABELS[$voucher->status] ?? $voucher->status,
                'amount' => (float) $voucher->amount,
                'accurate_id' => $voucher->accurate_id,
                'message' => $voucher->message,
                'lines' => $voucher->lines->map(fn ($line) => [
                    'account_internal' => $line->account_internal,
                    'account_external' => $line->account_external,
                    'account_name' => $names[$line->account_internal] ?? null,
                    'amount' => (float) $line->amount,
                    'debit' => (float) $line->debit,
                    'credit' => (float) $line->credit,
                    'description' => $line->description,
                    'customer_no' => $line->customer_no,
                    'vendor_no' => $line->vendor_no,
                ])->values(),
            ],
        ]);
    }
}
