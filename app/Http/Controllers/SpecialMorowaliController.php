<?php

namespace App\Http\Controllers;

use App\Exports\SpecialMorowaliInvoiceExport;
use App\Models\MappingProduct;
use App\Models\MappingUnit;
use App\Models\SpecialMorowaliInvoice;
use App\Services\SpecialMorowaliInvoiceService;
use App\Services\SpecialMorowaliPdfRenderer;
use App\Services\SpecialMorowaliXmlBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class SpecialMorowaliController extends Controller
{
    public function __construct(
        private readonly SpecialMorowaliInvoiceService $service,
        private readonly SpecialMorowaliPdfRenderer $pdfRenderer,
    ) {
    }

    public function index(Request $request)
    {
        $query = SpecialMorowaliInvoice::query()->withCount('items');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('invoice_no', 'like', '%' . $search . '%')
                    ->orWhere('buyer_name', 'like', '%' . $search . '%')
                    ->orWhere('po_number', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $invoices = $query
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->get();

        return view('tax.special-morowali.index', compact('invoices'));
    }

    public function create()
    {
        $invoice = new SpecialMorowaliInvoice(array_merge($this->service->defaults(), [
            'invoice_date' => now()->toDateString(),
        ]));

        return view('tax.special-morowali.form', [
            'invoice' => $invoice,
            'products' => $this->products(),
            'units' => MappingUnit::CORETAX_UNITS,
            'defaults' => $this->service->defaults(),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $invoice = $this->service->save(new SpecialMorowaliInvoice(), $data, Auth::id());

        return redirect()
            ->route('tax.special-morowali.edit', $invoice)
            ->with('success', 'Invoice Special Morowali berhasil disimpan sebagai Draft.');
    }

    public function edit(SpecialMorowaliInvoice $invoice)
    {
        $invoice->load('items');

        return view('tax.special-morowali.form', [
            'invoice' => $invoice,
            'products' => $this->products(),
            'units' => MappingUnit::CORETAX_UNITS,
            'defaults' => $this->service->defaults(),
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, SpecialMorowaliInvoice $invoice)
    {
        if ($invoice->isApproved()) {
            return back()->with('error', 'Invoice sudah Approved dan terkunci. Buka kembali ke Draft jika perlu revisi.');
        }

        $data = $this->validated($request, $invoice);
        $this->service->save($invoice, $data, Auth::id());

        return redirect()
            ->route('tax.special-morowali.edit', $invoice)
            ->with('success', 'Invoice Special Morowali berhasil diperbarui.');
    }

    public function destroy(SpecialMorowaliInvoice $invoice)
    {
        if ($invoice->isApproved()) {
            return back()->with('error', 'Invoice sudah Approved dan tidak bisa dihapus.');
        }

        $invoiceNo = $invoice->invoice_no;
        $invoice->delete();

        return redirect()
            ->route('tax.special-morowali.index')
            ->with('success', "Invoice {$invoiceNo} berhasil dihapus.");
    }

    public function approve(SpecialMorowaliInvoice $invoice)
    {
        if ($invoice->isApproved()) {
            return back()->with('error', 'Invoice sudah berstatus Approved.');
        }

        try {
            $this->service->approve($invoice, (int) Auth::id());
        } catch (ValidationException $e) {
            return back()
                ->withErrors(['approval' => implode(' ', $e->errors()['approval'] ?? ['Data belum lengkap.'])])
                ->withInput();
        }

        return redirect()
            ->route('tax.special-morowali.edit', $invoice)
            ->with('success', 'Invoice berhasil di-Approved. XML Coretax sekarang bisa diunduh.');
    }

    public function reopen(SpecialMorowaliInvoice $invoice)
    {
        if (! $invoice->isApproved()) {
            return back()->with('error', 'Invoice masih Draft.');
        }

        $this->service->reopen($invoice);

        return redirect()
            ->route('tax.special-morowali.edit', $invoice)
            ->with('success', 'Invoice dibuka kembali ke Draft. XML dinonaktifkan sampai di-Approved ulang.');
    }

    public function updateSerial(Request $request, SpecialMorowaliInvoice $invoice)
    {
        if (! $invoice->isApproved()) {
            return back()->with('error', 'Nomor seri faktur pajak hanya bisa disimpan untuk invoice yang sudah Approved.');
        }

        $data = $request->validate([
            'tax_invoice_serial' => ['required', 'string', 'regex:/^\d{17}$/'],
        ], [
            'tax_invoice_serial.required' => 'Nomor Seri Faktur Pajak wajib diisi.',
            'tax_invoice_serial.regex' => 'Nomor Seri Faktur Pajak harus tepat 17 digit angka.',
        ]);

        $this->service->saveTaxInvoiceSerial($invoice, $data['tax_invoice_serial']);

        return redirect()
            ->route('tax.special-morowali.edit', $invoice)
            ->with('success', 'Nomor Seri Faktur Pajak berhasil disimpan. Tampilan mockup tetap dimasking.');
    }

    public function mockup(SpecialMorowaliInvoice $invoice)
    {
        $invoice->load('items');

        return view('tax.special-morowali.mockup', compact('invoice'));
    }

    public function pdf(SpecialMorowaliInvoice $invoice)
    {
        $invoice->load('items');
        $pdf = $this->pdfRenderer->render($invoice);

        $safeNo = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $invoice->invoice_no) ?: $invoice->id;

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Faktur-Pajak-' . $safeNo . '.pdf"',
        ]);
    }

    public function excel(SpecialMorowaliInvoice $invoice)
    {
        $invoice->load('items');
        $safeNo = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $invoice->invoice_no) ?: $invoice->id;

        return Excel::download(new SpecialMorowaliInvoiceExport($invoice), 'Invoice-' . $safeNo . '.xlsx');
    }

    public function xml(SpecialMorowaliInvoice $invoice)
    {
        if (! $invoice->isApproved()) {
            return redirect()
                ->route('tax.special-morowali.edit', $invoice)
                ->with('error', 'XML hanya bisa diunduh setelah invoice berstatus Approved.');
        }

        $result = (new SpecialMorowaliXmlBuilder())->build([$invoice]);
        if ($result['count'] === 0) {
            return back()->with('error', implode(' ', $result['skipped']) ?: 'XML gagal dibuat.');
        }

        $safeNo = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $invoice->invoice_no) ?: $invoice->id;

        return response($result['xml'], 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Coretax-SpecialMorowali-' . $safeNo . '.xml"',
        ]);
    }

    public function bulkXml(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $invoices = SpecialMorowaliInvoice::with('items')
            ->whereIn('id', $data['ids'])
            ->orderBy('invoice_no')
            ->get();

        if ($invoices->isEmpty()) {
            return back()->with('error', 'Pilih minimal satu invoice Approved untuk download XML Bulk.');
        }

        if ($invoices->count() !== count(array_unique($data['ids']))) {
            return back()->with('error', 'Sebagian invoice yang dipilih tidak ditemukan.');
        }

        if ($invoices->contains(fn (SpecialMorowaliInvoice $invoice) => ! $invoice->isApproved())) {
            return back()->with('error', 'XML Bulk hanya bisa dibuat dari invoice berstatus Approved. Batalkan pilihan Draft atau approve terlebih dahulu.');
        }

        $result = (new SpecialMorowaliXmlBuilder())->build($invoices);
        if ($result['count'] === 0) {
            return back()->with('error', implode(' ', $result['skipped']) ?: 'XML Bulk gagal dibuat.');
        }

        $filename = 'Coretax-SpecialMorowali-Bulk-' . now()->format('Ymd-His') . '.xml';

        return response($result['xml'], 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function products(): array
    {
        return MappingProduct::query()
            ->orderBy('nama_item_internal')
            ->orderBy('id')
            ->get()
            ->map(function (MappingProduct $product) {
                $name = trim((string) ($product->nama_item_internal ?: $product->nama_item_external));
                $code = trim((string) $product->kode_item_internal) ?: trim((string) $product->kode_item_external);

                return [
                    'id' => $product->id,
                    'label' => trim($code . ' — ' . $name),
                    'code_internal' => $product->kode_item_internal,
                    'code_external' => $product->kode_item_external,
                    'name' => $name,
                    'name_external' => $product->nama_item_external,
                    'code_coretax' => $product->code_coretax,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string,mixed>
     */
    private function validated(Request $request, ?SpecialMorowaliInvoice $invoice = null): array
    {
        return $request->validate([
            'invoice_no' => [
                'required', 'string', 'max:100',
                Rule::unique('special_morowali_invoices', 'invoice_no')->ignore($invoice?->id),
            ],
            'invoice_date' => ['required', 'date'],
            'po_number' => ['nullable', 'string', 'max:150'],
            'buyer_id_type' => ['required', Rule::in(['TIN', 'National ID'])],
            'buyer_tin' => ['nullable', 'string', 'max:30'],
            'buyer_name' => ['nullable', 'string', 'max:255'],
            'buyer_address' => ['nullable', 'string'],
            'buyer_nitku' => ['nullable', 'string', 'max:30'],
            'buyer_email' => ['nullable', 'email', 'max:255'],
            'seller_name' => ['nullable', 'string', 'max:255'],
            'seller_address' => ['nullable', 'string'],
            'seller_tin' => ['nullable', 'string', 'max:30'],
            'seller_nitku' => ['nullable', 'string', 'max:30'],
            'trx_code' => ['required', Rule::in(['01', '04', '08'])],
            'tax_status_code' => ['required', 'string', 'size:2', 'regex:/^\d{2}$/'],
            'tax_invoice_serial' => ['nullable', 'string', 'regex:/^\d{17}$/'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'down_payment' => ['nullable', 'numeric', 'min:0'],
            'facility_note' => ['nullable', 'string', 'max:500'],
            'signer_name' => ['nullable', 'string', 'max:150'],
            'signer_city' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'bank_account_name' => ['nullable', 'string', 'max:255'],
            'bank_account_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.mapping_product_id' => ['nullable', 'integer', 'exists:mapping_products,id'],
            'items.*.item_code' => ['nullable', 'string', 'max:20'],
            'items.*.item_name' => ['required', 'string', 'max:500'],
            'items.*.unit_label' => ['nullable', 'string', 'max:50'],
            'items.*.unit_core_tax' => ['nullable', 'string', 'max:20'],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.ppnbm_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'tax_status_code.required' => 'Kode Status Faktur Pajak wajib diisi.',
            'tax_status_code.size' => 'Kode Status Faktur Pajak harus tepat 2 digit.',
            'tax_status_code.regex' => 'Kode Status Faktur Pajak hanya boleh berisi angka.',
            'tax_invoice_serial.regex' => 'Nomor Seri Faktur Pajak harus tepat 17 digit angka.',
        ]);
    }
}
