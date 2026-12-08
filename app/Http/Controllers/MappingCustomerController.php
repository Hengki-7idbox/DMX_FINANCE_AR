<?php

namespace App\Http\Controllers;

use App\Imports\MappingCustomersImport;
use App\Models\Customer;
use App\Models\MappingCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException;

class MappingCustomerController extends Controller
{
    public function index(Request $request)
    {
        $branchFilter = (string) $request->query('branch', '');
        $search = trim((string) $request->query('q', ''));

        $query = MappingCustomer::query()->orderBy('branch')->orderBy('id');

        if ($branchFilter !== '' && in_array($branchFilter, ['JKT', 'SBY'], true)) {
            $query->where('branch', $branchFilter);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('kode_internal', 'like', '%' . $search . '%')
                    ->orWhere('kode_external', 'like', '%' . $search . '%')
                    ->orWhere('nama_internal', 'like', '%' . $search . '%')
                    ->orWhere('nama_external', 'like', '%' . $search . '%');
            });
        }

        $mappingCustomers = $query->get();

        // Match: kode_internal ada di customers tab internal
        //     DAN kode_external ada di customers tab external
        $internalCodes = Customer::where('source_type', Customer::SOURCE_INTERNAL)
            ->pluck('customer_code')
            ->flip()
            ->all();

        $externalCodes = Customer::where('source_type', Customer::SOURCE_EXTERNAL)
            ->pluck('customer_code')
            ->flip()
            ->all();

        $mappingCustomers->each(function (MappingCustomer $row) use ($internalCodes, $externalCodes) {
            $row->is_match = isset($internalCodes[$row->kode_internal])
                && isset($externalCodes[$row->kode_external]);
        });

        // Satu kode internal idealnya hanya punya satu pasangan per cabang.
        $duplicateCodes = MappingCustomer::query()
            ->select('branch', 'kode_internal', DB::raw('COUNT(*) as total'))
            ->groupBy('branch', 'kode_internal')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->branch . '|' . $row->kode_internal => (int) $row->total])
            ->all();

        $mappingCustomers->each(function (MappingCustomer $row) use ($duplicateCodes) {
            $row->is_duplicate = isset($duplicateCodes[$row->branch . '|' . $row->kode_internal]);
        });

        $duplicateCount = count($duplicateCodes);

        $matchCount = $mappingCustomers->where('is_match', true)->count();
        $notMatchCount = $mappingCustomers->count() - $matchCount;

        return view('mapping-customers.index', compact(
            'mappingCustomers',
            'matchCount',
            'notMatchCount',
            'duplicateCount',
            'branchFilter',
            'search'
        ));
    }

    /**
     * Lookup nama customer untuk auto-fill form mapping.
     */
    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source' => ['required', 'in:internal,external'],
            'code' => ['nullable', 'string', 'max:100'],
        ]);

        $code = trim((string) ($validated['code'] ?? ''));

        if ($code === '') {
            return response()->json(['found' => false, 'name' => null]);
        }

        $sourceType = $validated['source'] === 'internal'
            ? Customer::SOURCE_INTERNAL
            : Customer::SOURCE_EXTERNAL;

        $name = Customer::query()
            ->where('source_type', $sourceType)
            ->where('customer_code', $code)
            ->value('customer_name');

        return response()->json([
            'found' => $name !== null,
            'name' => $name,
        ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
            'branch' => 'nullable|string|in:JKT,SBY',
        ]);

        try {
            $import = new MappingCustomersImport($request->input('branch') ?: 'JKT');
            Excel::import($import, $request->file('file'));

            $created = $import->getCreatedCount();
            $updated = $import->getUpdatedCount();
            $skipped = $import->getSkippedCount();
            $duplicated = $import->getDuplicateCount();
            $attention = $import->getAttentionCount();
            $warnings = $import->getWarnings();

            if ($created + $updated === 0) {
                return redirect()
                    ->route('mapping-customers.index')
                    ->with('error', 'Tidak ada data terimport. Pastikan baris 1 berisi header dan kolom A = Kode Internal, kolom B = Kode External.')
                    ->with('import_warnings', $warnings)
                    ->with('import_attention', $attention);
            }

            $message = "Import selesai: {$created} ditambahkan, {$updated} diupdate";
            if ($skipped > 0) {
                $message .= ", {$skipped} baris dilewati";
            }
            if ($attention > 0) {
                $message .= ", {$attention} baris tanpa master customer (nama memakai kode/nama file)";
            }
            $message .= '.';

            if ($duplicated > 0) {
                $message .= " Peringatan: {$duplicated} baris membuat kode internal punya lebih dari satu mapping Customer."
                    . ' Periksa badge "Ganda" lalu hapus mapping yang tidak dipakai.';
            }

            return redirect()
                ->route('mapping-customers.index')
                ->with($duplicated > 0 ? 'error' : 'success', $message)
                ->with('import_warnings', $warnings)
                ->with('import_attention', $attention);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $firstErrors = [];
            foreach ($errors as $field => $messages) {
                $firstErrors[] = "{$field}: " . $messages[0];
            }

            return redirect()
                ->route('mapping-customers.index')
                ->with('error', 'Validasi gagal - ' . implode('; ', array_slice($firstErrors, 0, 5)));
        } catch (\Exception $e) {
            return redirect()
                ->route('mapping-customers.index')
                ->with('error', 'Import gagal: ' . $e->getMessage());
        }
    }

    public function clear()
    {
        $deleted = MappingCustomer::query()->delete();

        if ($deleted === 0) {
            return redirect()
                ->route('mapping-customers.index')
                ->with('error', 'Tidak ada data untuk dihapus.');
        }

        return redirect()
            ->route('mapping-customers.index')
            ->with('success', "Berhasil menghapus {$deleted} data Mapping Customer.");
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'source_id' => 'nullable|integer|min:0',
            'branch' => 'required|string|in:JKT,SBY',
            'kode_internal' => [
                'required',
                'string',
                'max:100',
                Rule::exists('customers', 'customer_code')
                    ->where(fn ($query) => $query->where('source_type', Customer::SOURCE_INTERNAL)),
                Rule::unique('mapping_customers', 'kode_internal')
                    ->where('branch', $request->input('branch'))
                    ->where('kode_external', $request->input('kode_external')),
            ],
            'kode_external' => [
                'required',
                'string',
                'max:100',
                Rule::exists('customers', 'customer_code')
                    ->where(fn ($query) => $query->where('source_type', Customer::SOURCE_EXTERNAL)),
            ],
            'nama_internal' => 'required|string|max:255',
            'nama_external' => 'required|string|max:255',
        ], [
            'kode_internal.exists' => 'Kode internal ":input" tidak ditemukan di data customer internal.',
            'kode_external.exists' => 'Kode external ":input" tidak ditemukan di data customer external.',
        ]);

        MappingCustomer::create($validated);

        return redirect()
            ->route('mapping-customers.index')
            ->with('success', 'Mapping customer berhasil ditambahkan.');
    }

    public function update(Request $request, MappingCustomer $mappingCustomer)
    {
        // Kode lama yang sudah tersimpan tetap boleh disimpan walau master customer
        // belum memilikinya (mis. 108 mapping lama). Pengecekan hanya berlaku bila
        // kode benar-benar diganti.
        $internalChanged = trim((string) $request->input('kode_internal')) !== (string) $mappingCustomer->kode_internal;
        $externalChanged = trim((string) $request->input('kode_external')) !== (string) $mappingCustomer->kode_external;

        $internalRules = ['required', 'string', 'max:100'];
        if ($internalChanged) {
            $internalRules[] = Rule::exists('customers', 'customer_code')
                ->where(fn ($query) => $query->where('source_type', Customer::SOURCE_INTERNAL));
        }
        $internalRules[] = Rule::unique('mapping_customers', 'kode_internal')
            ->where('branch', $request->input('branch'))
            ->where('kode_external', $request->input('kode_external'))
            ->ignore($mappingCustomer->id);

        $externalRules = ['required', 'string', 'max:100'];
        if ($externalChanged) {
            $externalRules[] = Rule::exists('customers', 'customer_code')
                ->where(fn ($query) => $query->where('source_type', Customer::SOURCE_EXTERNAL));
        }

        $validated = $request->validate([
            'source_id' => 'nullable|integer|min:0',
            'branch' => 'required|string|in:JKT,SBY',
            'kode_internal' => $internalRules,
            'kode_external' => $externalRules,
            'nama_internal' => 'required|string|max:255',
            'nama_external' => 'required|string|max:255',
        ], [
            'kode_internal.exists' => 'Kode internal ":input" tidak ditemukan di data customer internal.',
            'kode_external.exists' => 'Kode external ":input" tidak ditemukan di data customer external.',
        ]);

        $mappingCustomer->update($validated);

        return redirect()
            ->route('mapping-customers.index')
            ->with('success', 'Mapping customer berhasil diupdate.');
    }

    public function destroy(MappingCustomer $mappingCustomer)
    {
        $mappingCustomer->delete();

        return redirect()
            ->route('mapping-customers.index')
            ->with('success', 'Mapping customer berhasil dihapus.');
    }
}
