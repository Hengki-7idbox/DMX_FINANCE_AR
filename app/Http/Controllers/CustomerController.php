<?php

namespace App\Http\Controllers;

use App\Exports\CustomerTemplateExport;
use App\Imports\CustomersImport;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PaymentTerm;
use App\Services\AccurateCustomerSync;
use App\Services\CustomerTaxNumberSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $tab = $this->resolveTab($request);

        $query = Customer::with(['customerGroup', 'paymentTerm'])
            ->withSum('invoices', 'outstanding_amount')
            ->where('source_type', $tab);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('customer_name', 'like', '%' . $request->search . '%')
                  ->orWhere('customer_code', 'like', '%' . $request->search . '%')
                  ->orWhere('email', 'like', '%' . $request->search . '%');
            });
        }

        if ($request->filled('group_id')) {
            $query->where('customer_group_id', $request->group_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $customers = $query->latest()->get();
        $groups = CustomerGroup::where('status', 'ACTIVE')->get();

        return view('customers.index', compact('customers', 'groups', 'tab'));
    }

    /**
     * Sinkron customer tab External dari Accurate Online.
     *
     * mode=fast   : tarik endpoint list lalu simpan sekaligus.
     * mode=init   : tarik list, simpan sementara di cache, beri token.
     * mode=chunk  : ambil detail + simpan sebagian (alamat & termin).
     * mode=finish : bersihkan cache token.
     */
    public function syncExternal(Request $request, AccurateCustomerSync $sync): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['fast', 'init', 'chunk', 'finish'])],
            'token' => ['nullable', 'string', 'max:64', 'required_if:mode,chunk,finish'],
            'offset' => ['nullable', 'integer', 'min:0'],
        ]);

        @set_time_limit(600);

        try {
            if (! $sync->configured()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'API Token dan Signature Secret Accurate belum diisi di Settings.',
                ], 422);
            }

            if ($data['mode'] === 'fast') {
                $rows = $sync->listAll();
                $stats = $sync->applyChunk($rows, false);

                return response()->json([
                    'ok' => true,
                    'total' => count($rows),
                    'stats' => $stats,
                ]);
            }

            if ($data['mode'] === 'init') {
                $rows = $sync->listAll();
                $token = Str::random(32);

                Cache::put($this->syncCacheKey($token), $rows, 1800);

                return response()->json([
                    'ok' => true,
                    'token' => $token,
                    'total' => count($rows),
                ]);
            }

            $rows = Cache::get($this->syncCacheKey((string) $data['token']));
            if (! is_array($rows)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Sesi sinkron kedaluwarsa. Mulai ulang proses.',
                ], 422);
            }

            if ($data['mode'] === 'finish') {
                Cache::forget($this->syncCacheKey((string) $data['token']));

                return response()->json(['ok' => true]);
            }

            $offset = (int) ($data['offset'] ?? 0);
            $chunk = array_slice($rows, $offset, AccurateCustomerSync::DETAIL_CHUNK);

            if ($chunk === []) {
                return response()->json(['ok' => true, 'offset' => $offset, 'processed' => 0, 'done' => true]);
            }

            $stats = $sync->applyChunk($chunk, true);

            return response()->json([
                'ok' => true,
                'offset' => $offset,
                'processed' => count($chunk),
                'stats' => $stats,
                'done' => ($offset + count($chunk)) >= count($rows),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    private function syncCacheKey(string $token): string
    {
        return 'accurate.customer.sync.' . $token;
    }

    public function create(Request $request)
    {
        $tab = $this->resolveTab($request);
        $groups = CustomerGroup::where('status', 'ACTIVE')->get();
        $paymentTerms = PaymentTerm::where('status', 'ACTIVE')->get();

        return view('customers.create', compact('groups', 'paymentTerms', 'tab'));
    }

    public function store(Request $request)
    {
        $tab = $this->resolveTab($request);

        $validated = $request->validate([
            'source_type' => ['required', Rule::in(['internal', 'external'])],
            'customer_code' => [
                'required',
                'string',
                'max:100',
                Rule::unique('customers', 'customer_code')
                    ->where('source_type', $request->input('source_type', $tab)),
            ],
            'customer_name' => 'required|string|max:255',
            'customer_group_id' => 'required|exists:customer_groups,id',
            'customer_type' => 'required|in:DISTRIBUTOR,CORPORATE,RETAIL,GOVERNMENT,RESELLER,INTERNAL',
            'tax_number' => 'nullable|string|max:30',
            'nitku' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'payment_term_id' => 'required|exists:payment_terms,id',
            'credit_limit' => 'required|numeric|min:0',
            'status' => 'required|in:ACTIVE,INACTIVE',
            'notes' => 'nullable|string|max:500',
        ]);

        Customer::create($validated);

        return redirect()
            ->route('customers.index', ['tab' => $validated['source_type']])
            ->with('success', 'Customer berhasil ditambahkan');
    }

    public function show(Customer $customer)
    {
        $customer->load(['customerGroup', 'paymentTerm', 'invoices' => function ($query) {
            $query->latest()->limit(10);
        }]);

        $tab = $customer->source_type;

        return view('customers.show', compact('customer', 'tab'));
    }

    public function edit(Request $request, Customer $customer)
    {
        $tab = $customer->source_type;
        $groups = CustomerGroup::where('status', 'ACTIVE')->get();
        $paymentTerms = PaymentTerm::where('status', 'ACTIVE')->get();
        $referenceCounts = $this->referenceCounts($customer);

        return view('customers.edit', compact('customer', 'groups', 'paymentTerms', 'tab', 'referenceCounts'));
    }

    public function update(Request $request, Customer $customer)
    {
        $tab = $customer->source_type;

        $validated = $request->validate([
            'customer_code' => [
                'required',
                'string',
                'max:100',
                Rule::unique('customers', 'customer_code')
                    ->where(fn ($query) => $query->where('source_type', $customer->source_type))
                    ->ignore($customer->id),
            ],
            'customer_name' => 'required|string|max:255',
            'customer_group_id' => 'required|exists:customer_groups,id',
            'customer_type' => 'required|in:DISTRIBUTOR,CORPORATE,RETAIL,GOVERNMENT,RESELLER,INTERNAL',
            'tax_number' => 'nullable|string|max:30',
            'nitku' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'payment_term_id' => 'required|exists:payment_terms,id',
            'credit_limit' => 'required|numeric|min:0',
            'status' => 'required|in:ACTIVE,INACTIVE',
            'notes' => 'nullable|string|max:500',
        ], [
            'customer_code.unique' => 'Kode customer ":input" sudah dipakai di tab '
                . strtoupper($customer->source_type) . '.',
        ]);

        $oldCode = (string) $customer->customer_code;
        $newCode = (string) $validated['customer_code'];
        $codeChanged = $oldCode !== $newCode;
        $references = $codeChanged ? $this->referenceCounts($customer) : ['total' => 0];

        $customer->update($validated);

        $message = 'Customer berhasil diupdate';

        if ($codeChanged) {
            $message .= " (kode {$oldCode} → {$newCode})";

            if (($references['total'] ?? 0) > 0) {
                $message .= ". Catatan: {$references['total']} referensi masih memakai kode lama"
                    . ' dan relasinya tidak ikut dipindahkan.';
            }
        }

        return redirect()
            ->route('customers.index', ['tab' => $tab])
            ->with('success', $message);
    }

    public function destroy(Request $request, Customer $customer)
    {
        $tab = $customer->source_type;
        $customer->delete();

        return redirect()
            ->route('customers.index', ['tab' => $tab])
            ->with('success', 'Customer berhasil dihapus');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
            'source_type' => ['required', Rule::in(['internal', 'external'])],
        ]);

        $tab = $request->input('source_type');

        try {
            $import = new CustomersImport($tab);
            Excel::import($import, $request->file('file'));

            $created = $import->getCreatedCount();
            $updated = $import->getUpdatedCount();
            $skipped = $import->getSkippedCount();

            $message = "Import selesai: {$created} ditambahkan, {$updated} diupdate";
            if ($skipped > 0) {
                $message .= ", {$skipped} baris dilewati";
            }
            $message .= '.';

            return redirect()
                ->route('customers.index', ['tab' => $tab])
                ->with('success', $message);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $firstErrors = [];
            foreach ($errors as $field => $messages) {
                $firstErrors[] = "{$field}: " . $messages[0];
            }

            return redirect()
                ->route('customers.index', ['tab' => $tab])
                ->with('error', 'Validasi gagal - ' . implode('; ', array_slice($firstErrors, 0, 5)));
        } catch (\Exception $e) {
            return redirect()
                ->route('customers.index', ['tab' => $tab])
                ->with('error', 'Import gagal: ' . $e->getMessage());
        }
    }

    public function importTaxNumbers(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
            'source_type' => ['required', Rule::in(['internal', 'external'])],
        ]);

        $tab = $request->input('source_type');

        try {
            @ini_set('memory_limit', '-1');
            $result = (new CustomerTaxNumberSync())->importWorkbook(
                $request->file('file')->getRealPath(),
                $tab
            );

            $message = "Import NPWP selesai: {$result['updated']} customer diupdate";

            if ($result['missing'] > 0) {
                $message .= ", {$result['missing']} kode tidak ditemukan";
            }

            if ($result['skipped'] > 0) {
                $message .= ", {$result['skipped']} baris tanpa NPWP 16 digit dilewati";
            }

            return redirect()
                ->route('customers.index', ['tab' => $tab])
                ->with('success', $message . '.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('customers.index', ['tab' => $tab])
                ->with('error', 'Import NPWP gagal: ' . $e->getMessage());
        }
    }

    public function importTemplate()
    {
        return Excel::download(new CustomerTemplateExport(), 'template-import-customer.xlsx');
    }    public function clear(Request $request)
    {
        $tab = $this->resolveTab($request);

        // forceDelete: SoftDeletes + unique(customer_code, source_type) —
        // baris soft-deleted masih menempati unique, reimport bisa bentrok.
        $deleted = Customer::where('source_type', $tab)->forceDelete();

        if ($deleted === 0) {
            return redirect()
                ->route('customers.index', ['tab' => $tab])
                ->with('error', 'Tidak ada data untuk dihapus di tab ' . $tab . '.');
        }

        return redirect()
            ->route('customers.index', ['tab' => $tab])
            ->with('success', "Berhasil menghapus {$deleted} customer tab {$tab}.");
    }

    /**
     * Jumlah data yang memakai kode customer ini. Dipakai untuk peringatan
     * bahwa mengubah kode akan memutus relasi (tidak ada cascade).
     *
     * @return array{mapping:int,dbm:int,sales:int,outstanding:int,returns:int,total:int}
     */
    private function referenceCounts(Customer $customer): array
    {
        $code = (string) $customer->customer_code;
        $isInternal = $customer->source_type === Customer::SOURCE_INTERNAL;

        $mapping = $isInternal
            ? DB::table('mapping_customers')->where('kode_internal', $code)->count()
            : DB::table('mapping_customers')->where('kode_external', $code)->count();

        $dbm = $isInternal
            ? DB::table('dbm_receipts')->where('bill_to_id', $code)->count()
            : DB::table('dbm_receipts')->where('bill_to_id_ext', $code)->count();

        $sales = DB::table('detail_sales')
            ->where('source_type', $customer->source_type)
            ->where('customer_code', $code)
            ->count()
            + DB::table('detail_sale_items')
                ->where('source_type', $customer->source_type)
                ->where('customer_code', $code)
                ->count()
            + DB::table('recap_sales')
                ->where('source_type', $customer->source_type)
                ->where('customer_code', $code)
                ->count();

        $outstanding = $isInternal
            ? 0
            : DB::table('outstanding_invoices')->where('customer_no', $code)->count();

        $returns = DB::table('sales_returns')->where('customer_code', $code)->count();

        return [
            'mapping' => $mapping,
            'dbm' => $dbm,
            'sales' => $sales,
            'outstanding' => $outstanding,
            'returns' => $returns,
            'total' => $mapping + $dbm + $sales + $outstanding + $returns,
        ];
    }

    private function resolveTab(Request $request): string
    {
        $tab = $request->query('tab', $request->input('tab', Customer::SOURCE_EXTERNAL));

        return in_array($tab, [Customer::SOURCE_INTERNAL, Customer::SOURCE_EXTERNAL], true)
            ? $tab
            : Customer::SOURCE_EXTERNAL;
    }
}
