<?php

namespace App\Http\Controllers;

use App\Models\InternalPayment;
use App\Models\InternalPaymentExternal;
use App\Models\InternalPaymentUpload;
use App\Models\MappingAccount;
use App\Services\InternalPaymentImporter;
use App\Services\InternalPaymentXmlParser;
use App\Services\JournalVoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class InternalPaymentController extends Controller
{
    public function index(Request $request)
    {
        $dari = $request->query('dari');
        $sampai = $request->query('sampai');
        $branch = (string) $request->query('branch', '');
        $account = (string) $request->query('account', '');
        $search = trim((string) $request->query('q', ''));
        $tab = $request->query('tab') === 'external' ? 'external' : 'internal';

        if ($dari === null && $sampai === null) {
            $maxDate = InternalPayment::max('trans_date');
            if ($maxDate !== null) {
                $y = (int) substr((string) $maxDate, 0, 4);
                $m = (int) substr((string) $maxDate, 5, 2);
                $dari = sprintf('%04d-%02d-01', $y, $m);
                $sampai = sprintf('%04d-%02d-%02d', $y, $m, (int) date('t', mktime(0, 0, 0, $m, 1, $y)));
            } else {
                $dari = now()->startOfMonth()->toDateString();
                $sampai = now()->endOfMonth()->toDateString();
            }
        }

        $query = InternalPayment::query()
            ->with('external')
            ->withCount('lines');

        if ($dari) {
            $query->where('trans_date', '>=', $dari);
        }
        if ($sampai) {
            $query->where('trans_date', '<=', $sampai);
        }
        if (in_array($branch, ['JKT', 'SBY'], true)) {
            $query->where('branch', $branch);
        }
        if ($account !== '') {
            $query->where('cash_bank_account', $account);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('jv_number', 'like', '%' . $search . '%')
                    ->orWhere('payee', 'like', '%' . $search . '%')
                    ->orWhere('description', 'like', '%' . $search . '%')
                    ->orWhere('cash_bank_account', 'like', '%' . $search . '%');
            });
        }

        $payments = $query
            ->orderByDesc('trans_date')
            ->orderByDesc('id')
            ->get();

        $accounts = InternalPayment::query()
            ->whereNotNull('cash_bank_account')
            ->distinct()
            ->orderBy('cash_bank_account')
            ->pluck('cash_bank_account');

        $accountNames = MappingAccount::query()
            ->whereIn('kode_internal', $accounts->all())
            ->get(['kode_internal', 'nama'])
            ->pluck('nama', 'kode_internal')
            ->all();

        $summary = [
            'count' => $payments->count(),
            'total' => (float) $payments->sum('amount'),
            'jkt' => $payments->where('branch', 'JKT')->count(),
            'sby' => $payments->where('branch', 'SBY')->count(),
        ];

        $externalSummary = [
            'not_created' => 0,
            'exists' => 0,
            'created' => 0,
            'mismatch' => 0,
            'failed' => 0,
            'reverted' => 0,
        ];
        foreach ($payments as $payment) {
            $status = $payment->external?->status ?: InternalPaymentExternal::STATUS_NOT_CREATED;
            if (! isset($externalSummary[$status])) {
                $externalSummary[$status] = 0;
            }
            $externalSummary[$status]++;
        }

        // DataTables hanya menyisakan baris halaman aktif di DOM, jadi daftar ID
        // untuk "Create Payment Per Periode" harus dihitung di server.
        $eligibleStatuses = [
            InternalPaymentExternal::STATUS_NOT_CREATED,
            InternalPaymentExternal::STATUS_FAILED,
            InternalPaymentExternal::STATUS_REVERTED,
        ];

        $eligibleIds = $payments
            ->filter(fn (InternalPayment $payment) => in_array(
                $payment->external?->status ?: InternalPaymentExternal::STATUS_NOT_CREATED,
                $eligibleStatuses,
                true
            ))
            ->pluck('id')
            ->values();

        $lastUpload = InternalPaymentUpload::latest('id')->first();

        return view('internal.payments.index', compact(
            'payments',
            'eligibleIds',
            'accounts',
            'accountNames',
            'summary',
            'externalSummary',
            'lastUpload',
            'dari',
            'sampai',
            'branch',
            'account',
            'search',
            'tab'
        ));
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xml', 'max:20480'],
        ]);

        $file = $request->file('file');
        $xmlContent = file_get_contents($file->getRealPath());

        if ($xmlContent === false) {
            return back()->with('error', 'File tidak bisa dibaca.');
        }

        @ini_set('memory_limit', '-1');

        try {
            $parsed = (new InternalPaymentXmlParser())->parse($xmlContent);
            $result = (new InternalPaymentImporter())->import(
                $parsed,
                $file->getClientOriginalName(),
                $request->user()?->id
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = "Import Payment Internal selesai: {$result['created']} transaksi baru, "
            . "{$result['updated']} diperbarui, {$result['line_count']} baris akun, "
            . 'total Rp ' . number_format($result['total_amount'], 2, ',', '.') . '.';

        return redirect()
            ->route('internal-payments.index')
            ->with('success', $message)
            ->with('import_warnings', $result['warnings']);
    }

    public function detail(InternalPayment $payment): JsonResponse
    {
        $payment->load('lines', 'external');

        $codes = $payment->lines->pluck('gl_account')
            ->push($payment->cash_bank_account)
            ->filter()
            ->unique()
            ->values();

        $names = MappingAccount::query()
            ->whereIn('kode_internal', $codes)
            ->get(['kode_internal', 'nama'])
            ->pluck('nama', 'kode_internal')
            ->all();

        $external = $payment->external;

        return response()->json([
            'ok' => true,
            'payment' => [
                'id' => $payment->id,
                'transaction_id' => $payment->transaction_id,
                'jv_number' => $payment->jv_number,
                'trans_date' => $payment->trans_date?->format('Y-m-d'),
                'branch' => $payment->branch,
                'cash_bank_account' => $payment->cash_bank_account,
                'cash_bank_name' => $names[$payment->cash_bank_account] ?? null,
                'payee' => $payment->payee,
                'description' => $payment->description,
                'amount' => (float) $payment->amount,
                'cheque_no' => $payment->cheque_no,
                'void_cheque' => (bool) $payment->void_cheque,
                'source' => $payment->source,
                'trans_type' => $payment->trans_type,
                'rate' => (float) $payment->rate,
            ],
            'external' => $external ? [
                'status' => $external->status,
                'status_label' => $external->statusLabel(),
                'source' => $external->source,
                'match_status' => $external->match_status,
                'accurate_id' => $external->accurate_id,
                'accurate_line_count' => $external->accurate_line_count,
                'accurate_total' => $external->accurate_total !== null ? (float) $external->accurate_total : null,
                'compare_note' => $external->compare_note,
                'last_error' => $external->last_error,
                'synced_at' => $external->synced_at?->format('d/m/Y H:i'),
                'pushed_at' => $external->pushed_at?->format('d/m/Y H:i'),
                'can_revert' => $external->canRevert(),
            ] : null,
            'lines' => $payment->lines->map(fn ($line) => [
                'id' => $line->id,
                'key_id' => $line->key_id,
                'gl_account' => $line->gl_account,
                'gl_account_name' => $names[$line->gl_account] ?? null,
                'amount' => (float) $line->amount,
                'prime_amount' => (float) $line->prime_amount,
                'description' => $line->description,
                'currency' => $line->currency,
                'tax_date' => $line->tax_date?->format('Y-m-d'),
                'posted' => (bool) $line->posted,
            ])->values(),
        ]);
    }

    public function createExternal(
        Request $request,
        InternalPayment $payment,
        JournalVoucherService $service
    ) {
        $result = $service->create($payment, $request->user()?->id);

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['message']
        );
    }

    public function bulkCreateExternal(Request $request, JournalVoucherService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:50'],
            'ids.*' => ['integer', 'exists:internal_payments,id'],
        ]);

        @set_time_limit(300);

        $payments = InternalPayment::query()
            ->whereIn('id', $data['ids'])
            ->with('lines')
            ->get()
            ->keyBy('id');

        $results = [];
        foreach ($data['ids'] as $id) {
            $payment = $payments->get((int) $id);
            if (! $payment) {
                continue;
            }
            $results[] = $service->create($payment, $request->user()?->id);
        }

        return response()->json([
            'ok' => true,
            'results' => $results,
            'summary' => $this->summarizeResults($results),
        ]);
    }

    public function revertExternal(
        Request $request,
        InternalPayment $payment,
        JournalVoucherService $service
    ) {
        $result = $service->revert($payment, $request->user()?->id);

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['message']
        );
    }

    public function bulkRevertExternal(Request $request, JournalVoucherService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:50'],
            'ids.*' => ['integer', 'exists:internal_payments,id'],
        ]);

        @set_time_limit(300);

        $payments = InternalPayment::query()
            ->whereIn('id', $data['ids'])
            ->with('lines')
            ->get()
            ->keyBy('id');

        $results = [];
        foreach ($data['ids'] as $id) {
            $payment = $payments->get((int) $id);
            if (! $payment) {
                continue;
            }
            $results[] = $service->revert($payment, $request->user()?->id);
        }

        return response()->json([
            'ok' => true,
            'results' => $results,
            'summary' => $this->summarizeResults($results),
        ]);
    }

    public function refreshExternal(Request $request, JournalVoucherService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:50'],
            'ids.*' => ['integer', 'exists:internal_payments,id'],
        ]);

        @set_time_limit(300);

        $payments = InternalPayment::query()
            ->whereIn('id', $data['ids'])
            ->with('lines')
            ->get();

        $result = $service->refreshMany($payments, $request->user()?->id);

        return response()->json([
            'ok' => true,
            'result' => $result,
        ]);
    }

    public function clearExternal(JournalVoucherService $service)
    {
        $count = $service->clearStatuses();

        return redirect()
            ->route('internal-payments.index', ['tab' => 'external'])
            ->with('success', "Status external {$count} transaksi berhasil direset. Data Pembayaran di Accurate Online tidak dihapus.");
    }

    public function clear()
    {
        $count = InternalPayment::count();

        if ($count === 0) {
            return redirect()
                ->route('internal-payments.index')
                ->with('error', 'Tidak ada data Payment Internal untuk dihapus.');
        }

        InternalPayment::query()->delete();
        InternalPaymentUpload::query()->delete();

        return redirect()
            ->route('internal-payments.index')
            ->with('success', "Berhasil menghapus {$count} transaksi Payment Internal.");
    }

    /**
     * @param  array<int,array<string,mixed>>  $results
     * @return array{ok:int,failed:int,skipped:int}
     */
    private function summarizeResults(array $results): array
    {
        $ok = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($results as $row) {
            if ($row['ok'] ?? false) {
                $ok++;
                if ($row['skipped'] ?? false) {
                    $skipped++;
                }
            } else {
                $failed++;
            }
        }

        return ['ok' => $ok, 'failed' => $failed, 'skipped' => $skipped];
    }
}
