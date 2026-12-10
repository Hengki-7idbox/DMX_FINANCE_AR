<?php

namespace App\Http\Controllers;

use App\Imports\MappingSuppliersImport;
use App\Models\MappingSupplier;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException;

class MappingSupplierController extends Controller
{
    public function index(Request $request)
    {
        $branchFilter = (string) $request->query('branch', '');
        $search = trim((string) $request->query('q', ''));

        $query = MappingSupplier::query()->orderBy('branch')->orderBy('id');

        if ($branchFilter !== '' && in_array($branchFilter, ['ALL', 'JKT', 'SBY'], true)) {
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

        $mappingSuppliers = $query->get();

        // Match: kode internal ada di supplier internal
        //     DAN kode external ada di supplier external.
        $internalCodes = Supplier::where('source_type', Supplier::SOURCE_INTERNAL)
            ->pluck('supplier_code')
            ->flip()
            ->all();

        $externalCodes = Supplier::where('source_type', Supplier::SOURCE_EXTERNAL)
            ->pluck('supplier_code')
            ->flip()
            ->all();

        $mappingSuppliers->each(function (MappingSupplier $row) use ($internalCodes, $externalCodes) {
            $row->is_match = isset($internalCodes[$row->kode_internal])
                && isset($externalCodes[$row->kode_external]);
        });

        // Satu kode external idealnya hanya dipakai satu kode internal.
        $duplicateCodes = MappingSupplier::query()
            ->select('kode_external', DB::raw('COUNT(*) as total'))
            ->groupBy('kode_external')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->kode_external => (int) $row->total])
            ->all();

        $mappingSuppliers->each(function (MappingSupplier $row) use ($duplicateCodes) {
            $row->is_duplicate = isset($duplicateCodes[$row->kode_external]);
        });

        $duplicateCount = count($duplicateCodes);

        $matchCount = $mappingSuppliers->where('is_match', true)->count();
        $notMatchCount = $mappingSuppliers->count() - $matchCount;

        return view('mapping-suppliers.index', compact(
            'mappingSuppliers',
            'matchCount',
            'notMatchCount',
            'duplicateCount',
            'branchFilter',
            'search'
        ));
    }

    /**
     * Lookup nama supplier untuk auto-fill form mapping.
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
            ? Supplier::SOURCE_INTERNAL
            : Supplier::SOURCE_EXTERNAL;

        $name = Supplier::query()
            ->where('source_type', $sourceType)
            ->where('supplier_code', $code)
            ->value('supplier_name');

        return response()->json([
            'found' => $name !== null,
            'name' => $name,
        ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
            'branch' => 'nullable|string|in:ALL,JKT,SBY',
        ]);

        try {
            $import = new MappingSuppliersImport($request->input('branch') ?: 'ALL');
            Excel::import($import, $request->file('file'));

            $created = $import->getCreatedCount();
            $updated = $import->getUpdatedCount();
            $skipped = $import->getSkippedCount();
            $duplicated = $import->getDuplicateCount();
            $attention = $import->getAttentionCount();
            $warnings = $import->getWarnings();

            if ($created + $updated === 0) {
                return redirect()
                    ->route('mapping-suppliers.index')
                    ->with('error', 'Tidak ada data terimport. Pastikan baris 1 berisi header dan kolom A = Kode Internal, kolom B = Kode External.')
                    ->with('import_warnings', $warnings)
                    ->with('import_attention', $attention);
            }

            $message = "Import selesai: {$created} ditambahkan, {$updated} diupdate";
            if ($skipped > 0) {
                $message .= ", {$skipped} baris dilewati";
            }
            if ($attention > 0) {
                $message .= ", {$attention} baris tanpa master supplier (nama memakai kode/nama file)";
            }
            $message .= '.';

            if ($duplicated > 0) {
                $message .= " Peringatan: {$duplicated} baris membuat satu kode external dipakai lebih dari satu kode internal."
                    . ' Periksa badge "Ganda" lalu hapus mapping yang tidak dipakai.';
            }

            return redirect()
                ->route('mapping-suppliers.index')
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
                ->route('mapping-suppliers.index')
                ->with('error', 'Validasi gagal - ' . implode('; ', array_slice($firstErrors, 0, 5)));
        } catch (\Exception $e) {
            return redirect()
                ->route('mapping-suppliers.index')
                ->with('error', 'Import gagal: ' . $e->getMessage());
        }
    }

    public function clear()
    {
        $deleted = MappingSupplier::query()->delete();

        if ($deleted === 0) {
            return redirect()
                ->route('mapping-suppliers.index')
                ->with('error', 'Tidak ada data untuk dihapus.');
        }

        return redirect()
            ->route('mapping-suppliers.index')
            ->with('success', "Berhasil menghapus {$deleted} data Mapping Supplier / Vendor.");
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'source_id' => 'nullable|integer|min:0',
            'branch' => 'required|string|in:ALL,JKT,SBY',
            'kode_internal' => [
                'required',
                'string',
                'max:100',
                Rule::exists('suppliers', 'supplier_code')
                    ->where(fn ($query) => $query->where('source_type', Supplier::SOURCE_INTERNAL)),
                Rule::unique('mapping_suppliers', 'kode_internal'),
            ],
            'kode_external' => [
                'required',
                'string',
                'max:100',
                Rule::exists('suppliers', 'supplier_code')
                    ->where(fn ($query) => $query->where('source_type', Supplier::SOURCE_EXTERNAL)),
            ],
            'nama_internal' => 'required|string|max:255',
            'nama_external' => 'required|string|max:255',
        ], [
            'kode_internal.exists' => 'Kode internal ":input" tidak ditemukan di data supplier internal.',
            'kode_internal.unique' => 'Kode internal ":input" sudah punya mapping.',
            'kode_external.exists' => 'Kode external ":input" tidak ditemukan di data supplier external.',
        ]);

        MappingSupplier::create($validated);

        return redirect()
            ->route('mapping-suppliers.index')
            ->with('success', 'Mapping supplier/vendor berhasil ditambahkan.');
    }

    public function update(Request $request, MappingSupplier $mappingSupplier)
    {
        // Kode lama yang sudah tersimpan tetap boleh disimpan walau master supplier
        // belum memilikinya. Pengecekan hanya berlaku bila kode benar-benar diganti.
        $internalChanged = trim((string) $request->input('kode_internal')) !== (string) $mappingSupplier->kode_internal;
        $externalChanged = trim((string) $request->input('kode_external')) !== (string) $mappingSupplier->kode_external;

        $internalRules = ['required', 'string', 'max:100'];
        if ($internalChanged) {
            $internalRules[] = Rule::exists('suppliers', 'supplier_code')
                ->where(fn ($query) => $query->where('source_type', Supplier::SOURCE_INTERNAL));
        }
        $internalRules[] = Rule::unique('mapping_suppliers', 'kode_internal')
            ->ignore($mappingSupplier->id);

        $externalRules = ['required', 'string', 'max:100'];
        if ($externalChanged) {
            $externalRules[] = Rule::exists('suppliers', 'supplier_code')
                ->where(fn ($query) => $query->where('source_type', Supplier::SOURCE_EXTERNAL));
        }

        $validated = $request->validate([
            'source_id' => 'nullable|integer|min:0',
            'branch' => 'required|string|in:ALL,JKT,SBY',
            'kode_internal' => $internalRules,
            'kode_external' => $externalRules,
            'nama_internal' => 'required|string|max:255',
            'nama_external' => 'required|string|max:255',
        ], [
            'kode_internal.exists' => 'Kode internal ":input" tidak ditemukan di data supplier internal.',
            'kode_internal.unique' => 'Kode internal ":input" sudah punya mapping.',
            'kode_external.exists' => 'Kode external ":input" tidak ditemukan di data supplier external.',
        ]);

        $mappingSupplier->update($validated);

        return redirect()
            ->route('mapping-suppliers.index')
            ->with('success', 'Mapping supplier/vendor berhasil diupdate.');
    }

    public function destroy(MappingSupplier $mappingSupplier)
    {
        $mappingSupplier->delete();

        return redirect()
            ->route('mapping-suppliers.index')
            ->with('success', 'Mapping supplier/vendor berhasil dihapus.');
    }
}
