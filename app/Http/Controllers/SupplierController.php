<?php

namespace App\Http\Controllers;

use App\Models\PaymentTerm;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $tab = $this->resolveTab($request);

        $query = Supplier::with('paymentTerm')
            ->where('source_type', $tab);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('supplier_name', 'like', '%' . $request->search . '%')
                  ->orWhere('supplier_code', 'like', '%' . $request->search . '%')
                  ->orWhere('contact', 'like', '%' . $request->search . '%')
                  ->orWhere('email', 'like', '%' . $request->search . '%')
                  ->orWhere('tax_number', 'like', '%' . $request->search . '%');
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $suppliers = $query->latest('id')->get();

        return view('suppliers.index', compact('suppliers', 'tab'));
    }

    public function create(Request $request)
    {
        $tab = $this->resolveTab($request);
        $paymentTerms = PaymentTerm::where('status', 'ACTIVE')->get();

        return view('suppliers.create', compact('paymentTerms', 'tab'));
    }

    public function store(Request $request)
    {
        $tab = $this->resolveTab($request);

        $validated = $request->validate([
            'source_type' => ['required', Rule::in([Supplier::SOURCE_INTERNAL, Supplier::SOURCE_EXTERNAL])],
            'supplier_code' => [
                'required',
                'string',
                'max:100',
                Rule::unique('suppliers', 'supplier_code')
                    ->where('source_type', $request->input('source_type', $tab)),
            ],
            'supplier_name' => 'required|string|max:255',
            'category' => 'nullable|string|max:50',
            'accurate_category' => 'nullable|string|max:100',
            'tax_number' => 'nullable|string|max:30',
            'id_card' => 'nullable|string|max:30',
            'tax_name' => 'nullable|string|max:255',
            'nppkp' => 'nullable|string|max:50',
            'payable_account' => 'nullable|string|max:30',
            'default_description' => 'nullable|string|max:255',
            'supplier_type' => 'nullable|string|max:50',
            'tax_address' => 'nullable|string|max:1000',
            'address_line1' => 'nullable|string|max:1000',
            'address_line2' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'zip_code' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:255',
            'contact' => 'nullable|string|max:255',
            'fax' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|string|max:255',
            'currency' => 'required|string|max:10',
            'payment_term_id' => 'required|exists:payment_terms,id',
            'balance' => 'nullable|numeric',
            'balance_date' => 'nullable|date',
            'branch_name' => 'nullable|string|max:100',
            'status' => 'required|in:ACTIVE,INACTIVE',
            'notes' => 'nullable|string|max:1000',
        ]);

        $validated['balance'] = $validated['balance'] ?? 0;
        $validated['use_bill_number'] = $request->boolean('use_bill_number', true);
        $validated['default_inclusive_tax'] = $request->boolean('default_inclusive_tax');

        Supplier::create($validated);

        return redirect()
            ->route('suppliers.index', ['tab' => $validated['source_type']])
            ->with('success', 'Supplier berhasil ditambahkan');
    }

    public function show(Supplier $supplier)
    {
        $supplier->load('paymentTerm');

        $tab = $supplier->source_type;

        return view('suppliers.show', compact('supplier', 'tab'));
    }

    public function edit(Supplier $supplier)
    {
        $tab = $supplier->source_type;
        $paymentTerms = PaymentTerm::where('status', 'ACTIVE')->get();

        return view('suppliers.edit', compact('supplier', 'paymentTerms', 'tab'));
    }

    public function update(Request $request, Supplier $supplier)
    {
        $tab = $supplier->source_type;

        $validated = $request->validate([
            'supplier_name' => 'required|string|max:255',
            'category' => 'nullable|string|max:50',
            'accurate_category' => 'nullable|string|max:100',
            'tax_number' => 'nullable|string|max:30',
            'id_card' => 'nullable|string|max:30',
            'tax_name' => 'nullable|string|max:255',
            'nppkp' => 'nullable|string|max:50',
            'payable_account' => 'nullable|string|max:30',
            'default_description' => 'nullable|string|max:255',
            'supplier_type' => 'nullable|string|max:50',
            'tax_address' => 'nullable|string|max:1000',
            'address_line1' => 'nullable|string|max:1000',
            'address_line2' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'zip_code' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:255',
            'contact' => 'nullable|string|max:255',
            'fax' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|string|max:255',
            'currency' => 'required|string|max:10',
            'payment_term_id' => 'required|exists:payment_terms,id',
            'balance' => 'nullable|numeric',
            'balance_date' => 'nullable|date',
            'branch_name' => 'nullable|string|max:100',
            'status' => 'required|in:ACTIVE,INACTIVE',
            'notes' => 'nullable|string|max:1000',
        ]);

        $validated['balance'] = $validated['balance'] ?? 0;
        $validated['use_bill_number'] = $request->boolean('use_bill_number', true);
        $validated['default_inclusive_tax'] = $request->boolean('default_inclusive_tax');

        $supplier->update($validated);

        return redirect()
            ->route('suppliers.index', ['tab' => $tab])
            ->with('success', 'Supplier berhasil diupdate');
    }

    public function destroy(Supplier $supplier)
    {
        $tab = $supplier->source_type;
        $supplier->delete();

        return redirect()
            ->route('suppliers.index', ['tab' => $tab])
            ->with('success', 'Supplier berhasil dihapus');
    }

    public function clear(Request $request)
    {
        $tab = $this->resolveTab($request);

        // forceDelete: SoftDeletes + unique(supplier_code, source_type) —
        // baris soft-deleted masih menempati unique, reimport bisa bentrok.
        $deleted = Supplier::where('source_type', $tab)->forceDelete();

        if ($deleted === 0) {
            return redirect()
                ->route('suppliers.index', ['tab' => $tab])
                ->with('error', 'Tidak ada data untuk dihapus di tab ' . $tab . '.');
        }

        return redirect()
            ->route('suppliers.index', ['tab' => $tab])
            ->with('success', "Berhasil menghapus {$deleted} supplier tab {$tab}.");
    }

    private function resolveTab(Request $request): string
    {
        $tab = $request->query('tab', $request->input('tab', Supplier::SOURCE_INTERNAL));

        return in_array($tab, [Supplier::SOURCE_INTERNAL, Supplier::SOURCE_EXTERNAL], true)
            ? $tab
            : Supplier::SOURCE_INTERNAL;
    }
}
