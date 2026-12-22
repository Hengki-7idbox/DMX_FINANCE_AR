<?php

namespace App\Http\Controllers;

use App\Models\DbmReceipt;
use App\Models\DbmUpload;
use App\Services\AccurateApiClient;
use App\Services\PelunasanDbmService;
use App\Services\PelunasanRules;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PelunasanDbmController extends Controller
{
    public function index(Request $request, PelunasanRules $rules, AccurateApiClient $client)
    {
        $tab = $request->query('tab') === 'data' ? 'data' : 'upload';

        $uploads = DbmUpload::query()
            ->withCount(['receipts as sent_count' => fn ($q) => $q->where('status', DbmReceipt::STATUS_SENT)])
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        // Dropdown filter membutuhkan seluruh upload, bukan hanya halaman aktif.
        $uploadOptions = DbmUpload::query()
            ->orderByDesc('id')
            ->get(['id', 'file_name', 'created_at']);

        $selectedUpload = null;
        $uploadId = (int) $request->query('upload');
        if ($uploadId > 0) {
            $selectedUpload = DbmUpload::find($uploadId);
        }
        if ($selectedUpload === null && $uploads->isNotEmpty()) {
            $selectedUpload = DbmUpload::find($uploads->first()->id);
        }

        $bulan = (int) $request->query('bulan', 0);
        $tahun = (int) $request->query('tahun', 0);
        $status = (string) $request->query('status', '');
        $branchFilter = (string) $request->query('branch', '');

        $query = DbmReceipt::query()->with('lines')->orderByDesc('payment_date')->orderByDesc('id');
        if ($selectedUpload !== null && $request->query('all') !== '1') {
            $query->where('upload_id', $selectedUpload->id);
        }
        if ($branchFilter !== '') {
            $query->where('branch', $branchFilter);
        }
        if ($bulan >= 1 && $bulan <= 12) {
            $query->whereMonth('payment_date', $bulan);
        }
        if ($tahun >= 2000) {
            $query->whereYear('payment_date', $tahun);
        }
        if ($status !== '') {
            $query->where('status', $status);
        }

        // Ringkasan dihitung dari seluruh hasil filter (bukan hanya halaman
        // yang tampil), supaya angka Total/Terkirim tidak terpotong limit.
        $aggregate = (clone $query)->reorder();

        $statusCounts = (clone $aggregate)
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $summary = [
            'total' => (int) array_sum($statusCounts),
            'ready' => (int) ($statusCounts[DbmReceipt::STATUS_READY] ?? 0),
            'sent' => (int) ($statusCounts[DbmReceipt::STATUS_SENT] ?? 0),
            'failed' => (int) ($statusCounts[DbmReceipt::STATUS_FAILED] ?? 0),
            'skipped' => (int) ($statusCounts[DbmReceipt::STATUS_SKIPPED] ?? 0),
            'reverted' => (int) ($statusCounts[DbmReceipt::STATUS_REVERTED] ?? 0),
            'amount' => (float) (clone $aggregate)->sum('cheque_amount'),
        ];

        // Kolom JSON (request/response Accurate) sengaja tidak ditarik: bisa
        // puluhan KB per receipt dan tidak dipakai tampilan.
        $receipts = $query
            ->select([
                'id', 'upload_id', 'sequence_no', 'transaction_id', 'branch',
                'payment_date', 'bank_account', 'cheque_no', 'cheque_date',
                'cheque_amount', 'bill_to_id', 'bill_to_id_ext', 'is_ppn',
                'ar_overpay', 'overpay_used', 'description', 'status',
                'accurate_id', 'accurate_number', 'message', 'sent_at',
                'reverted_at', 'reverted_by', 'version', 'created_at', 'updated_at',
            ])
            ->paginate(100)
            ->withQueryString();

        $monthOptions = DbmReceipt::query()
            ->selectRaw('DISTINCT YEAR(payment_date) AS y, MONTH(payment_date) AS m')
            ->whereNotNull('payment_date')
            ->orderByDesc('y')
            ->orderByDesc('m')
            ->get()
            ->map(fn ($r) => ['y' => (int) $r->y, 'm' => (int) $r->m])
            ->all();

        // Panel diagnosa: akun & customer yang belum dipetakan pada data yang tampil.
        $unmappedAccounts = [];
        $unmappedCustomers = [];
        $noMappingCustomers = $receipts
            ->filter(fn (DbmReceipt $r) => $r->status === DbmReceipt::STATUS_SKIPPED
                && trim((string) $r->bill_to_id_ext) === ''
                && trim((string) $r->bill_to_id) !== '')
            ->groupBy(fn (DbmReceipt $r) => trim((string) $r->bill_to_id));

        foreach ($noMappingCustomers as $code => $group) {
            $unmappedCustomers[$code] = $group->count();
        }

        foreach ($receipts as $receipt) {
            $rBranch = $receipt->branch ?: 'JKT';

            $bank = trim((string) $receipt->bank_account);
            if ($bank !== '' && ! $rules->isAccountMapped($bank, $rBranch, 'BANK')) {
                $unmappedAccounts[$bank] = ['branch' => $rBranch, 'jenis' => 'BANK'];
            }

            $disc = trim((string) ($receipt->lines->first()?->disc_account ?? ''));
            if ($disc !== '' && ! $rules->isAccountMapped($disc, $rBranch, 'DISCOUNT')) {
                $unmappedAccounts[$disc] = ['branch' => $rBranch, 'jenis' => 'DISCOUNT'];
            }

            foreach ($receipt->lines as $line) {
                foreach ((array) $line->xml_discount_lines as $d) {
                    $acc = trim((string) ($d['accountNo'] ?? ''));
                    if ($acc !== '' && ! $rules->isAccountMapped($acc, $rBranch, 'DISCOUNT')) {
                        $unmappedAccounts[$acc] = ['branch' => $rBranch, 'jenis' => 'DISCOUNT'];
                    }
                }
            }
        }

        // Rentang tanggal + jumlah status untuk tombol hapus.
        $showAll = $request->query('all') === '1';
        $deleteFrom = null;
        $deleteTo = null;
        $deleteCounts = [];
        $rangeBase = null;

        if ($showAll) {
            $rangeBase = DbmReceipt::query();
        } elseif ($selectedUpload !== null) {
            $rangeBase = DbmReceipt::query()->where('upload_id', $selectedUpload->id);
        }

        if ($rangeBase !== null) {
            $range = (clone $rangeBase)
                ->selectRaw('MIN(payment_date) AS min_date, MAX(payment_date) AS max_date')
                ->first();

            $deleteFrom = $range?->min_date ? Carbon::parse($range->min_date)->toDateString() : null;
            $deleteTo = $range?->max_date ? Carbon::parse($range->max_date)->toDateString() : null;

            $deleteCounts = (clone $rangeBase)
                ->selectRaw('status, COUNT(*) AS total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->all();
        }

        $deleteUploadId = $showAll ? null : $selectedUpload?->id;
        $deleteUploadName = $showAll ? 'Semua upload' : $selectedUpload?->file_name;

        // Cabang dari upload terpilih (JKT/SBY); default JKT bila belum ada.
        $branch = $selectedUpload?->branch ?? 'JKT';

        // Akun diskon bank hasil mapping untuk cabang ini.
        $discAccount = $rules->mapDiscountAccount($rules->discAccount(), $branch);

        return view('pelunasan-dbm.index', [
            'tab' => $tab,
            'uploads' => $uploads,
            'uploadOptions' => $uploadOptions,
            'selectedUpload' => $selectedUpload,
            'receipts' => $receipts,
            'summary' => $summary,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'statusFilter' => $status,
            'monthOptions' => $monthOptions,
            'showAll' => $showAll,
            'bankNo' => $rules->bankAccount(null, $branch),
            'discAccount' => $discAccount,
            'paymentMethod' => $rules->paymentMethod(),
            'apiConfigured' => $client->configured(),
            'branch' => $branch,
            'branchFilter' => $branchFilter,
            'unmappedAccounts' => $unmappedAccounts,
            'unmappedCustomers' => $unmappedCustomers,
            'deleteFrom' => $deleteFrom,
            'deleteTo' => $deleteTo,
            'deleteCounts' => $deleteCounts,
            'deleteUploadId' => $deleteUploadId,
            'deleteUploadName' => $deleteUploadName,
        ]);
    }

    public function upload(Request $request, PelunasanDbmService $service)
    {
        $request->validate([
            'xml_file' => ['required', 'file', 'max:20480'],
        ]);

        $file = $request->file('xml_file');
        $name = strtolower($file->getClientOriginalName());
        if (! str_ends_with($name, '.xml')) {
            return back()->with('error', 'File harus berekstensi .xml (export Accurate Desktop).');
        }

        try {
            $result = $service->storeXml($file, $request->user()?->id);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $upload = $result['upload'];
        $skipped = $upload->receipts->where('status', DbmReceipt::STATUS_SKIPPED)->count();

        $message = 'Upload ' . $upload->file_name . ': ' . $upload->receipt_count . ' receipt, '
            . $skipped . ' dilewati (mapping/bukan DBM).';

        return redirect()
            ->route('pelunasan-dbm.index', ['tab' => 'data', 'upload' => $upload->id])
            ->with('success', $message)
            ->with('warnings', $result['warnings']);
    }

    public function push(Request $request, PelunasanDbmService $service)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
            'dry_run' => ['boolean'],
        ]);

        $results = $service->push(
            array_map('intval', $data['ids']),
            (bool) ($data['dry_run'] ?? false),
            $request->user()?->id,
        );

        $counts = ['ready' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach ($results as $row) {
            $s = $row['status'] ?? 'failed';
            if (isset($counts[$s])) {
                $counts[$s]++;
            }
        }

        return response()->json([
            'ok' => $counts['failed'] === 0,
            'dry_run' => (bool) ($data['dry_run'] ?? false),
            'counts' => $counts,
            'results' => $results,
        ]);
    }

    public function revert(Request $request, PelunasanDbmService $service)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
        ]);

        $results = $service->revert(array_map('intval', $data['ids']), $request->user()?->id);

        $failed = collect($results)->where('status', 'failed')->count();

        return response()->json([
            'ok' => $failed === 0,
            'results' => $results,
        ]);
    }

    /**
     * Simulasi algoritma baru tanpa mengirim apa pun (termasuk receipt sent).
     */
    public function simulate(Request $request, PelunasanDbmService $service)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
        ]);

        $results = $service->simulate(array_map('intval', $data['ids']));

        $failed = collect($results)->where('status', 'failed')->count();

        return response()->json([
            'ok' => $failed === 0,
            'results' => $results,
        ]);
    }

    public function syncStatus(Request $request, PelunasanDbmService $service)
    {
        $bulan = (int) $request->query('bulan', now()->month);
        $tahun = (int) $request->query('tahun', now()->year);

        $service->forgetExternalStatuses($bulan, $tahun);
        $marks = $service->externalStatuses($bulan, $tahun);

        return response()->json(['ok' => true, 'marks' => $marks, 'count' => count($marks)]);
    }

    /**
     * Pratinjau jurnal umum pelunasan untuk DBM yang invoice-nya tidak ada di
     * Accurate Online (tidak mengirim apa pun ke Accurate).
     */
    public function journalPreview(Request $request, PelunasanDbmService $service)
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'exists:dbm_receipts,id'],
        ]);

        $receipt = DbmReceipt::with('lines')->findOrFail((int) $data['id']);
        $plan = $service->journalPlan($receipt, true);

        return response()->json([
            'ok' => $plan['ok'],
            'plan' => $plan,
        ]);
    }

    /**
     * Buat jurnal umum pelunasan lalu tandai baris Terkirim.
     */
    public function journalStore(Request $request, PelunasanDbmService $service)
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'exists:dbm_receipts,id'],
        ]);

        $receipt = DbmReceipt::with('lines')->findOrFail((int) $data['id']);
        $result = $service->createReceiptJournal($receipt, $request->user()?->id);

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    /**
     * Buat jurnal umum massal untuk baris terpilih. Baris yang tidak lolos
     * pratinjau (tombol "Buat Jurnal" nonaktif di modal) dilewati otomatis
     * dengan alasan masing-masing.
     */
    public function journalBulk(Request $request, PelunasanDbmService $service)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
        ]);

        $userId = $request->user()?->id;
        $receipts = DbmReceipt::with('lines')
            ->whereIn('id', array_map('intval', $data['ids']))
            ->get()
            ->keyBy('id');

        $results = [];
        $counts = ['sent' => 0, 'exists' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($data['ids'] as $rawId) {
            $id = (int) $rawId;
            $receipt = $receipts->get($id);

            if ($receipt === null) {
                $counts['skipped']++;
                $results[] = [
                    'id' => $id,
                    'sequence_no' => '#' . $id,
                    'status' => 'skipped',
                    'message' => 'Data receipt tidak ditemukan.',
                ];
                continue;
            }

            $base = ['id' => $receipt->id, 'sequence_no' => $receipt->sequence_no];

            $plan = $service->journalPlan($receipt, true);
            if (! $plan['ok']) {
                $counts['skipped']++;
                $results[] = $base + [
                    'status' => 'skipped',
                    'message' => implode(' ', $plan['issues']),
                    'issues' => $plan['issues'],
                ];
                continue;
            }

            $result = $service->createReceiptJournal($receipt, $userId, $plan);
            $status = ($result['ok'] ?? false)
                ? (($result['status'] ?? null) === 'exists' ? 'exists' : 'sent')
                : 'failed';
            $counts[$status]++;

            $results[] = $base + [
                'status' => $status,
                'accurate_id' => $result['accurate_id'] ?? null,
                'accurate_number' => $result['accurate_number'] ?? null,
                'message' => $result['message'] ?? null,
            ];
        }

        return response()->json([
            'ok' => $counts['failed'] === 0,
            'counts' => $counts,
            'results' => $results,
        ]);
    }

    /**
     * Cek ulang mapping untuk receipt yang dulu dilewati/gagal.
     */
    public function revalidate(Request $request, PelunasanDbmService $service)
    {
        $data = $request->validate([
            'upload_id' => ['nullable', 'integer', 'exists:dbm_uploads,id'],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
        ]);

        $results = $service->revalidateMapping(
            isset($data['upload_id']) && $data['upload_id'] !== null ? (int) $data['upload_id'] : null,
            array_map('intval', $data['ids'] ?? []),
        );

        $updated = collect($results)->whereIn('status', ['ready', 'updated'])->count();
        $ready = collect($results)->where('status', 'ready')->count();
        $unchanged = collect($results)->where('status', 'unchanged')->count();
        $missing = collect($results)->where('status', 'skipped')->count();

        return response()->json([
            'ok' => true,
            'updated' => $updated,
            'ready' => $ready,
            'unchanged' => $unchanged,
            'missing' => $missing,
            'total' => count($results),
            'results' => $results,
        ]);
    }

    /**
     * Hapus satu/beberapa upload dari Riwayat Upload (lokal saja).
     *
     * Upload yang masih punya receipt berstatus "sent" tidak boleh dihapus
     * agar data lokal tidak berbeda dengan Accurate Online. Revert dulu
     * receipt-nya lewat tab Pelunasan.
     */
    public function deleteUploads(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct', 'exists:dbm_uploads,id'],
        ]);

        $uploads = DbmUpload::query()
            ->withCount(['receipts as sent_count' => fn ($q) => $q->where('status', DbmReceipt::STATUS_SENT)])
            ->whereIn('id', array_map('intval', $data['ids']))
            ->orderBy('id')
            ->get();

        if ($uploads->isEmpty()) {
            return back()->with('error', 'Upload tidak ditemukan.');
        }

        $blocked = $uploads->filter(fn (DbmUpload $upload) => (int) $upload->sent_count > 0);
        if ($blocked->isNotEmpty()) {
            $names = $blocked
                ->map(fn (DbmUpload $upload) => $upload->file_name . ' (' . $upload->sent_count . ' terkirim)')
                ->implode(', ');

            return back()->with(
                'error',
                'Upload berikut masih punya receipt terkirim dan tidak bisa dihapus: '
                . $names . '. Revert receipt-nya dulu di tab Pelunasan.'
            );
        }

        $uploadIds = $uploads->pluck('id')->all();
        $uploadCount = count($uploadIds);
        $receiptCount = (int) DbmReceipt::whereIn('upload_id', $uploadIds)->count();

        DB::transaction(function () use ($uploadIds) {
            // Hapus receipt dulu (line ikut terhapus via cascade), lalu upload.
            DbmReceipt::whereIn('upload_id', $uploadIds)->delete();
            DbmUpload::whereIn('id', $uploadIds)->delete();
        });

        return back()->with(
            'success',
            $uploadCount . ' upload dan ' . $receiptCount . ' receipt berhasil dihapus.'
        );
    }

    /**
     * Hapus receipt dalam rentang tanggal (Accurate + lokal), dipakai sebelum
     * impor ulang XML dengan algoritma baru.
     */
    public function deleteRange(Request $request, PelunasanDbmService $service)
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'after_id' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:10'],
            'upload_id' => ['nullable', 'integer', 'exists:dbm_uploads,id', 'required_without:branch'],
            'branch' => ['nullable', 'string', 'in:JKT,SBY', 'required_without:upload_id'],
        ]);

        $result = $service->deleteRangeChunk(
            Carbon::parse($data['from']),
            Carbon::parse($data['to']),
            (int) ($data['after_id'] ?? 0),
            (int) ($data['limit'] ?? 5),
            $request->user()?->id,
            isset($data['upload_id']) && $data['upload_id'] !== null ? (int) $data['upload_id'] : null,
            $data['branch'] ?? null,
        );

        return response()->json(['ok' => true] + $result);
    }
}
