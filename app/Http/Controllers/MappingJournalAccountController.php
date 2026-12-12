<?php

namespace App\Http\Controllers;

use App\Models\MappingJournalAccount;
use App\Services\JournalAccountMappingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

class MappingJournalAccountController extends Controller
{
    public function index(Request $request, JournalAccountMappingService $service)
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $usageRows = DB::table('internal_payment_lines')
            ->select(
                'gl_account',
                DB::raw('COUNT(*) as line_count'),
                DB::raw('COALESCE(SUM(amount), 0) as total_amount')
            )
            ->whereNotNull('gl_account')
            ->where('gl_account', '<>', '')
            ->groupBy('gl_account')
            ->get()
            ->keyBy('gl_account');

        $bankRows = DB::table('internal_payments')
            ->select(
                'cash_bank_account',
                DB::raw('COUNT(*) as line_count'),
                DB::raw('COALESCE(SUM(amount), 0) as total_amount')
            )
            ->whereNotNull('cash_bank_account')
            ->where('cash_bank_account', '<>', '')
            ->groupBy('cash_bank_account')
            ->get();

        foreach ($bankRows as $bank) {
            $code = (string) $bank->cash_bank_account;
            if (isset($usageRows[$code])) {
                $usageRows[$code]->line_count = (int) $usageRows[$code]->line_count + (int) $bank->line_count;
                $usageRows[$code]->total_amount = (float) $usageRows[$code]->total_amount + (float) $bank->total_amount;
            } else {
                $usageRows[$code] = $bank;
            }
        }

        // Akun yang dipakai Jurnal Voucher External Lama juga harus muncul
        // supaya bisa dimapping sebelum dikirim ke Accurate Online.
        if (\Illuminate\Support\Facades\Schema::hasTable('journal_voucher_lines')) {
            $jvRows = DB::table('journal_voucher_lines')
                ->select(
                    'account_internal as gl_account',
                    DB::raw('COUNT(*) as line_count'),
                    DB::raw('COALESCE(SUM(amount), 0) as total_amount')
                )
                ->whereNotNull('account_internal')
                ->where('account_internal', '<>', '')
                ->groupBy('account_internal')
                ->get();

            foreach ($jvRows as $row) {
                $code = (string) $row->gl_account;
                if (isset($usageRows[$code])) {
                    $usageRows[$code]->line_count = (int) $usageRows[$code]->line_count + (int) $row->line_count;
                    $usageRows[$code]->total_amount = (float) $usageRows[$code]->total_amount + (float) $row->total_amount;
                } else {
                    $usageRows[$code] = $row;
                }
            }
        }

        $mappings = MappingJournalAccount::query()
            ->orderBy('kode_internal')
            ->get()
            ->keyBy('kode_internal');

        $codes = collect($usageRows->keys())
            ->merge($mappings->keys())
            ->map(fn ($code) => trim((string) $code))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $rows = $codes->map(function (string $code) use ($usageRows, $mappings) {
            $usage = $usageRows[$code] ?? null;
            $mapping = $mappings[$code] ?? null;

            return (object) [
                'kode_internal' => $code,
                'nama_internal' => $mapping?->nama_internal,
                'kode_external' => $mapping?->kode_external,
                'nama_external' => $mapping?->nama_external,
                'match_type' => $mapping?->match_type ?? MappingJournalAccount::MATCH_MANUAL,
                'catatan' => $mapping?->catatan,
                'mapping_id' => $mapping?->id,
                'line_count' => (int) ($usage->line_count ?? 0),
                'total_amount' => (float) ($usage->total_amount ?? 0),
                'is_mapped' => $mapping && $mapping->kode_external,
                'is_ambiguous' => ($mapping?->match_type === MappingJournalAccount::MATCH_AMBIGUOUS),
            ];
        });

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function ($row) use ($needle) {
                return str_contains(mb_strtolower((string) $row->kode_internal), $needle)
                    || str_contains(mb_strtolower((string) $row->nama_internal), $needle)
                    || str_contains(mb_strtolower((string) $row->kode_external), $needle)
                    || str_contains(mb_strtolower((string) $row->nama_external), $needle);
            });
        }

        if ($status === 'mapped') {
            $rows = $rows->where('is_mapped', true);
        } elseif ($status === 'unmapped') {
            $rows = $rows->where('is_mapped', false)->where('is_ambiguous', false);
        } elseif ($status === 'ambiguous') {
            $rows = $rows->where('is_ambiguous', true);
        }

        $allRows = $codes->map(function (string $code) use ($usageRows, $mappings) {
            $mapping = $mappings[$code] ?? null;

            return (object) [
                'is_mapped' => $mapping && $mapping->kode_external,
                'is_ambiguous' => ($mapping?->match_type === MappingJournalAccount::MATCH_AMBIGUOUS),
            ];
        });

        $summary = [
            'total' => $codes->count(),
            'mapped' => $allRows->where('is_mapped', true)->count(),
            'unmapped' => $allRows->where('is_mapped', false)->where('is_ambiguous', false)->count(),
            'ambiguous' => $allRows->where('is_ambiguous', true)->count(),
        ];

        $externalAccounts = [];
        $externalError = null;
        try {
            $externalAccounts = $service->externalAccounts();
        } catch (Throwable $e) {
            $externalError = $e->getMessage();
        }

        return view('mapping-journal-accounts.index', compact(
            'rows',
            'summary',
            'externalAccounts',
            'externalError',
            'search',
            'status'
        ));
    }

    public function store(Request $request)
    {
        $request->merge([
            'kode_internal' => trim((string) $request->input('kode_internal', '')),
            'kode_external' => trim((string) $request->input('kode_external', '')),
            'nama_internal' => trim((string) $request->input('nama_internal', '')),
            'nama_external' => trim((string) $request->input('nama_external', '')),
        ]);

        $validated = $request->validate([
            'kode_internal' => ['required', 'string', 'max:50', 'unique:mapping_journal_accounts,kode_internal'],
            'nama_internal' => ['nullable', 'string', 'max:255'],
            'kode_external' => ['nullable', 'string', 'max:50'],
            'nama_external' => ['nullable', 'string', 'max:255'],
        ]);

        $validated['kode_internal'] = trim($validated['kode_internal']);
        $validated['kode_external'] = $validated['kode_external'] !== null && trim($validated['kode_external']) !== ''
            ? trim($validated['kode_external'])
            : null;
        $validated['nama_internal'] = $validated['nama_internal'] !== null && trim($validated['nama_internal']) !== ''
            ? trim($validated['nama_internal'])
            : null;
        $validated['nama_external'] = $validated['nama_external'] !== null && trim($validated['nama_external']) !== ''
            ? trim($validated['nama_external'])
            : null;
        $validated['match_type'] = MappingJournalAccount::MATCH_MANUAL;
        $validated['is_active'] = true;

        MappingJournalAccount::create($validated);

        return redirect()
            ->route('mapping-journal-accounts.index')
            ->with('success', 'Mapping akun ' . $validated['kode_internal'] . ' ditambahkan.');
    }

    public function update(Request $request, MappingJournalAccount $mappingJournalAccount)
    {
        $request->merge([
            'kode_internal' => trim((string) $request->input('kode_internal', '')),
            'kode_external' => trim((string) $request->input('kode_external', '')),
            'nama_internal' => trim((string) $request->input('nama_internal', '')),
            'nama_external' => trim((string) $request->input('nama_external', '')),
        ]);

        $validated = $request->validate([
            'kode_internal' => [
                'required', 'string', 'max:50',
                Rule::unique('mapping_journal_accounts', 'kode_internal')->ignore($mappingJournalAccount->id),
            ],
            'nama_internal' => ['nullable', 'string', 'max:255'],
            'kode_external' => ['nullable', 'string', 'max:50'],
            'nama_external' => ['nullable', 'string', 'max:255'],
        ]);

        $validated['kode_internal'] = trim($validated['kode_internal']);
        $validated['kode_external'] = $validated['kode_external'] !== null && trim($validated['kode_external']) !== ''
            ? trim($validated['kode_external'])
            : null;
        $validated['nama_internal'] = $validated['nama_internal'] !== null && trim($validated['nama_internal']) !== ''
            ? trim($validated['nama_internal'])
            : null;
        $validated['nama_external'] = $validated['nama_external'] !== null && trim($validated['nama_external']) !== ''
            ? trim($validated['nama_external'])
            : null;
        $validated['match_type'] = MappingJournalAccount::MATCH_MANUAL;
        $validated['is_active'] = true;

        $mappingJournalAccount->update($validated);

        return redirect()
            ->route('mapping-journal-accounts.index')
            ->with('success', 'Mapping akun ' . $validated['kode_internal'] . ' diperbarui.');
    }

    public function destroy(MappingJournalAccount $mappingJournalAccount)
    {
        $code = $mappingJournalAccount->kode_internal;
        $mappingJournalAccount->delete();

        return redirect()
            ->route('mapping-journal-accounts.index')
            ->with('success', 'Mapping akun ' . $code . ' dihapus.');
    }

    public function autoFill(Request $request, JournalAccountMappingService $service)
    {
        try {
            $counts = $service->autoFill($request->boolean('overwrite'));

            return redirect()
                ->route('mapping-journal-accounts.index')
                ->with('success', sprintf(
                    'Isi otomatis selesai: %d akun dipetakan, %d nama ganda perlu dipilih manual, %d belum ditemukan, %d dilewati.',
                    $counts['mapped'],
                    $counts['ambiguous'],
                    $counts['unmapped'],
                    $counts['skipped']
                ));
        } catch (Throwable $e) {
            return redirect()
                ->route('mapping-journal-accounts.index')
                ->with('error', 'Isi otomatis gagal: ' . $e->getMessage());
        }
    }
}
