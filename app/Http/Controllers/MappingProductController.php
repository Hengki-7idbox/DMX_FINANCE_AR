<?php

namespace App\Http\Controllers;

use App\Imports\MappingProductsImport;
use App\Models\DetailSaleItem;
use App\Models\MappingProduct;
use App\Services\AccurateApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException;

class MappingProductController extends Controller
{
    public function index()
    {
        $mappingProducts = MappingProduct::orderBy('id')->get();

        return view('mapping-products.index', compact('mappingProducts'));
    }

    /**
     * Cari nama item dari kode: mapping lama -> riwayat sales -> Accurate (external).
     */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'side' => ['required', Rule::in([DetailSaleItem::SOURCE_INTERNAL, DetailSaleItem::SOURCE_EXTERNAL])],
            'code' => ['required', 'string', 'max:100'],
        ]);

        $side = $data['side'];
        $code = trim($data['code']);

        if ($code === '') {
            return response()->json(['found' => false, 'name' => null, 'source' => null]);
        }

        $name = null;
        $source = null;

        // 1. Mapping lama yang sudah terkurasi.
        $mapping = MappingProduct::query()
            ->when(
                $side === DetailSaleItem::SOURCE_INTERNAL,
                fn ($q) => $q->where('kode_item_internal', $code),
                fn ($q) => $q->where('kode_item_external', $code)
            )
            ->orderBy('id')
            ->get(['nama_item_internal', 'nama_item_external']);

        foreach ($mapping as $row) {
            $candidate = trim((string) ($side === DetailSaleItem::SOURCE_INTERNAL
                ? $row->nama_item_internal
                : $row->nama_item_external));

            if ($candidate !== '') {
                $name = $candidate;
                $source = 'mapping';
                break;
            }
        }

        // 2. Riwayat item pada dokumen sales (nama yang paling sering muncul).
        if ($name === null) {
            $candidate = DetailSaleItem::query()
                ->where('source_type', $side)
                ->where('item_no', $code)
                ->whereNotNull('item_description')
                ->where('item_description', '<>', '')
                ->select('item_description')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('item_description')
                ->orderByDesc('total')
                ->orderBy('item_description')
                ->value('item_description');

            $candidate = trim((string) $candidate);
            if ($candidate !== '') {
                $name = $candidate;
                $source = 'sales';
            }
        }

        // 3. Khusus external: master item Accurate Online.
        if ($name === null && $side === DetailSaleItem::SOURCE_EXTERNAL) {
            $client = app(AccurateApiClient::class);
            if ($client->configured()) {
                $result = $client->get('/accurate/api/item/list.do', [
                    'filter.no.op' => 'EQUAL',
                    'filter.no.val' => $code,
                    'sp.pageSize' => 1,
                ]);

                if ($result['ok'] ?? false) {
                    $row = $result['body']['d'][0] ?? null;
                    $candidate = is_array($row) ? trim((string) ($row['name'] ?? '')) : '';

                    if ($candidate !== '') {
                        $name = $candidate;
                        $source = 'accurate';
                    }
                }
            }
        }

        return response()->json([
            'found' => $name !== null,
            'name' => $name,
            'source' => $source,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'source_id' => 'nullable|integer|min:0',
            'kode_item_internal' => 'required|string|max:100',
            'kode_item_external' => 'required|string|max:100',
            'code_coretax' => 'nullable|string|max:100',
            'nama_item_internal' => 'required|string|max:255',
            'nama_item_external' => 'required|string|max:255',
        ]);

        MappingProduct::create($data);

        return redirect()
            ->route('mapping-products.index')
            ->with('success', 'Data mapping product berhasil ditambahkan.');
    }

    public function update(Request $request, MappingProduct $mappingProduct)
    {
        $data = $request->validate([
            'source_id' => 'nullable|integer|min:0',
            'kode_item_internal' => 'required|string|max:100',
            'kode_item_external' => 'required|string|max:100',
            'code_coretax' => 'nullable|string|max:100',
            'nama_item_internal' => 'required|string|max:255',
            'nama_item_external' => 'required|string|max:255',
        ]);

        $mappingProduct->fill($data)->save();

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Data mapping product berhasil diupdate.',
                'mappingProduct' => $mappingProduct->fresh(),
            ]);
        }

        return redirect()
            ->route('mapping-products.index')
            ->with('success', 'Data mapping product berhasil diupdate.');
    }

    public function destroy(MappingProduct $mappingProduct)
    {
        $label = $mappingProduct->kode_item_internal . ' → ' . $mappingProduct->kode_item_external;
        $mappingProduct->delete();

        return redirect()
            ->route('mapping-products.index')
            ->with('success', "Mapping product {$label} berhasil dihapus.");
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
        ]);

        try {
            $import = new MappingProductsImport();
            Excel::import($import, $request->file('file'));

            $created = $import->getCreatedCount();
            $updated = $import->getUpdatedCount();
            $skipped = $import->getSkippedCount();

            if ($created + $updated === 0) {
                return redirect()
                    ->route('mapping-products.index')
                    ->with('error', 'Tidak ada data terimport. Pastikan format file sesuai template (ID | Item Code Internal | Item Code external | Code Coretax | Nama Barang Internal | Nama Barang external).');
            }

            $message = "Import selesai: {$created} ditambahkan, {$updated} diupdate";
            if ($skipped > 0) {
                $message .= ", {$skipped} baris dilewati";
            }
            $message .= '.';

            return redirect()
                ->route('mapping-products.index')
                ->with('success', $message);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $firstErrors = [];
            foreach ($errors as $field => $messages) {
                $firstErrors[] = "{$field}: " . $messages[0];
            }

            return redirect()
                ->route('mapping-products.index')
                ->with('error', 'Validasi gagal - ' . implode('; ', array_slice($firstErrors, 0, 5)));
        } catch (\Exception $e) {
            return redirect()
                ->route('mapping-products.index')
                ->with('error', 'Import gagal: ' . $e->getMessage());
        }
    }

    public function clear()
    {
        $deleted = MappingProduct::query()->delete();

        if ($deleted === 0) {
            return redirect()
                ->route('mapping-products.index')
                ->with('error', 'Tidak ada data untuk dihapus.');
        }

        return redirect()
            ->route('mapping-products.index')
            ->with('success', "Berhasil menghapus {$deleted} data mapping product.");
    }
}
