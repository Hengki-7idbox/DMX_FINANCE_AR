<?php

namespace App\Http\Controllers;

use App\Models\InternalPayment;
use App\Models\InternalPaymentUpload;
use App\Models\MappingAccount;
use App\Services\InternalPaymentImporter;
use App\Services\InternalPaymentXmlParser;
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

        $query = InternalPayment::query()->withCount('lines');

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

        $lastUpload = InternalPaymentUpload::latest('id')->first();

        return view('internal.payments.index', compact(
            'payments',
            'accounts',
            'accountNames',
            'summary',
            'lastUpload',
            'dari',
            'sampai',
            'branch',
            'account',
            'search'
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
        $payment->load('lines');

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
}
