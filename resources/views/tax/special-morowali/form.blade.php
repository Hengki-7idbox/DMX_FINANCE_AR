@php
    $locked = $invoice->exists && $invoice->isApproved();
    $oldItems = old('items');
    if ($oldItems === null) {
        $oldItems = $invoice->exists
            ? $invoice->items->map(fn ($item) => [
                'mapping_product_id' => $item->mapping_product_id,
                'item_code' => $item->item_code,
                'item_name' => $item->item_name,
                'unit_label' => $item->unit_label,
                'unit_core_tax' => $item->unit_core_tax,
                'qty' => (float) $item->qty,
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) $item->discount,
                'ppnbm_rate' => (float) $item->ppnbm_rate,
            ])->values()->all()
            : [];
    }
    $fieldValue = fn (string $key, $fallback = null) => old($key, $invoice->{$key} ?? $fallback);
    $unitOptions = $units ?? [];
    $inputClass = 'flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm shadow-sm transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50';
    $disabledAttr = $locked ? 'disabled' : '';
@endphp

<x-layouts.app>
    <x-slot name="header">
        <x-page-header
            back-url="{{ route('tax.special-morowali.index') }}"
            title="{{ $isEdit ? 'Invoice Special Morowali' : 'Tambah Invoice Special Morowali' }}"
            description="{{ $locked ? 'Invoice sudah Approved dan terkunci. Buka kembali ke Draft jika perlu revisi.' : 'Isi data invoice manual, pilih produk lalu sesuaikan nilainya secara custom.' }}">
            @if($isEdit)
                <x-button variant="outline" href="{{ route('tax.special-morowali.mockup', $invoice) }}" target="_blank">View Mockup</x-button>
                <x-button variant="outline" href="{{ route('tax.special-morowali.pdf', $invoice) }}">Download PDF</x-button>
                <x-button variant="outline" href="{{ route('tax.special-morowali.excel', $invoice) }}">Download Excel</x-button>
                @if($locked)
                    <x-button href="{{ route('tax.special-morowali.xml', $invoice) }}">Download XML</x-button>
                    <form method="POST" action="{{ route('tax.special-morowali.reopen', $invoice) }}" class="inline" onsubmit="return confirm('Buka kembali invoice ke Draft? XML akan dinonaktifkan sampai di-Approved ulang.');">
                        @csrf
                        <x-button type="submit" variant="outline">Buka Kembali ke Draft</x-button>
                    </form>
                @endif
            @endif
        </x-page-header>
    </x-slot>

    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    @if($errors->any())
        <x-alert type="error" class="mb-4">
            <ul class="list-disc pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    @if($locked)
        <x-alert type="info" class="mb-4">
            Status: <strong>Approved</strong>
            @if($invoice->approved_at)
                pada {{ $invoice->approved_at->format('d/m/Y H:i') }}
            @endif
            @if($invoice->approver)
                oleh {{ $invoice->approver->name }}
            @endif
            . Data invoice dan item terkunci. Buka kembali ke Draft untuk mengubah.
        </x-alert>
    @else
        <x-alert type="info" class="mb-4">
            <strong>Cara mengisi:</strong>
            <span class="ml-1">1) Lengkapi Informasi Invoice &amp; Data Pembeli.</span>
            <span class="ml-1">2) Pada bagian Barang / Jasa, pilih produk dari dropdown (isian terisi otomatis), lalu ubah angka/nama bila perlu.</span>
            <span class="ml-1">3) Klik <strong>Simpan Draft</strong>.</span>
            <span class="ml-1">Kode Coretax wajib 6 digit, NPWP/NIK 16 digit, NITKU 22 digit.</span>
        </x-alert>
    @endif

    <form id="invoice_form" method="POST"
          action="{{ $isEdit ? route('tax.special-morowali.update', $invoice) : route('tax.special-morowali.store') }}">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <div class="space-y-6">
            <x-card title="1. Informasi Invoice" description="Nomor invoice, tanggal, nomor PO, kode transaksi, dan tarif pajak.">
                <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label for="invoice_no" class="mb-1 block text-sm font-medium text-foreground">Nomor Invoice <span class="text-destructive">*</span></label>
                        <input type="text" id="invoice_no" name="invoice_no" value="{{ $fieldValue('invoice_no') }}" placeholder="Contoh: DMXS26122184" class="{{ $inputClass }}" {{ $disabledAttr }} required>
                        <p class="mt-1 text-xs text-muted-foreground">Nomor unik invoice internal.</p>
                    </div>
                    <div>
                        <label for="invoice_date" class="mb-1 block text-sm font-medium text-foreground">Tanggal Invoice <span class="text-destructive">*</span></label>
                        <input type="date" id="invoice_date" name="invoice_date"
                               value="{{ old('invoice_date', $invoice->invoice_date?->format('Y-m-d')) }}" class="{{ $inputClass }}" {{ $disabledAttr }} required>
                        <p class="mt-1 text-xs text-muted-foreground">Tanggal faktur pajak diterbitkan.</p>
                    </div>
                    <div>
                        <label for="po_number" class="mb-1 block text-sm font-medium text-foreground">Nomor PO</label>
                        <input type="text" id="po_number" name="po_number" value="{{ $fieldValue('po_number') }}" placeholder="Contoh: SGM-M-26668-26001" class="{{ $inputClass }}" {{ $disabledAttr }}>
                        <p class="mt-1 text-xs text-muted-foreground">Opsional, muncul di referensi invoice.</p>
                    </div>
                    <div>
                        <label for="trx_code" class="mb-1 block text-sm font-medium text-foreground">Kode Transaksi <span class="text-destructive">*</span></label>
                        <select id="trx_code" name="trx_code" required class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm" @disabled($locked)>
                            <option value="01" @selected($fieldValue('trx_code', '01') === '01')>01 — Normal</option>
                            <option value="04" @selected($fieldValue('trx_code', '01') === '04')>04 — Penggantian</option>
                            <option value="08" @selected($fieldValue('trx_code', '01') === '08')>08 — Dibebaskan (PP 49/2022)</option>
                        </select>
                        <p class="mt-1 text-xs text-muted-foreground">Pilih 08 untuk PPN dibebaskan.</p>
                    </div>
                    <div>
                        <label for="vat_rate" class="mb-1 block text-sm font-medium text-foreground">Tarif PPN (%) <span class="text-destructive">*</span></label>
                        <input type="number" step="0.01" min="0" max="100" id="vat_rate" name="vat_rate"
                               value="{{ $fieldValue('vat_rate', $defaults['vat_rate'] ?? 12) }}" placeholder="12" class="{{ $inputClass }}" {{ $disabledAttr }} required>
                        <p class="mt-1 text-xs text-muted-foreground">Default 12%, dipakai untuk hitung DPP &amp; PPN.</p>
                    </div>
                    <div>
                        <label for="down_payment" class="mb-1 block text-sm font-medium text-foreground">Uang Muka / Termin (Rp)</label>
                        <input type="number" step="0.01" min="0" id="down_payment" name="down_payment"
                               value="{{ $fieldValue('down_payment', 0) }}" placeholder="0" class="{{ $inputClass }}" {{ $disabledAttr }}>
                        <p class="mt-1 text-xs text-muted-foreground">Isi 0 bila tidak ada uang muka.</p>
                    </div>
                </div>
            </x-card>

            <x-card title="2. Data Pembeli" description="Identitas pembeli untuk faktur pajak. Wajib diisi sebelum Mark Approved.">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="buyer_name" class="mb-1 block text-sm font-medium text-foreground">Nama Pembeli <span class="text-destructive">*</span></label>
                        <input type="text" id="buyer_name" name="buyer_name" value="{{ $fieldValue('buyer_name') }}" placeholder="Contoh: PT. SINAR GUNUNG MOROWALI" class="{{ $inputClass }}" {{ $disabledAttr }}>
                    </div>
                    <div>
                        <label for="buyer_email" class="mb-1 block text-sm font-medium text-foreground">Email Pembeli</label>
                        <input type="email" id="buyer_email" name="buyer_email" value="{{ $fieldValue('buyer_email') }}" placeholder="pajak@perusahaan.co.id" class="{{ $inputClass }}" {{ $disabledAttr }}>
                        <p class="mt-1 text-xs text-muted-foreground">Opsional.</p>
                    </div>
                    <div>
                        <label for="buyer_id_type" class="mb-1 block text-sm font-medium text-foreground">Jenis Identitas</label>
                        <select id="buyer_id_type" name="buyer_id_type" class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm" @disabled($locked)>
                            <option value="TIN" @selected($fieldValue('buyer_id_type', 'TIN') === 'TIN')>NPWP (TIN)</option>
                            <option value="National ID" @selected($fieldValue('buyer_id_type', 'TIN') === 'National ID')>NIK (National ID)</option>
                        </select>
                    </div>
                    <div>
                        <label for="buyer_tin" class="mb-1 block text-sm font-medium text-foreground">NPWP / NIK (16 digit) <span class="text-destructive">*</span></label>
                        <input type="text" id="buyer_tin" name="buyer_tin" value="{{ $fieldValue('buyer_tin') }}" placeholder="Contoh: 0626213755833000" maxlength="16" class="{{ $inputClass }}" {{ $disabledAttr }}>
                        <p class="mt-1 text-xs text-muted-foreground">16 digit angka tanpa spasi/titik/tanda hubung.</p>
                    </div>
                    <div class="md:col-span-2">
                        <label for="buyer_nitku" class="mb-1 block text-sm font-medium text-foreground">NITKU (22 digit, opsional)</label>
                        <input type="text" id="buyer_nitku" name="buyer_nitku" value="{{ $fieldValue('buyer_nitku') }}" placeholder="Contoh: 0626213755833000000000" maxlength="22" class="{{ $inputClass }}" {{ $disabledAttr }}>
                        <p class="mt-1 text-xs text-muted-foreground">Bila kosong, XML memakai NPWP + 000000. Isi hanya bila punya NITKU 22 digit.</p>
                    </div>
                    <div class="md:col-span-2">
                        <label for="buyer_address" class="mb-1 block text-sm font-medium text-foreground">Alamat Pembeli <span class="text-destructive">*</span></label>
                        <textarea id="buyer_address" name="buyer_address" rows="3"
                                  placeholder="Contoh: DESA LABOTA, RT 000, RW 000, LABOTA, BAHODOPI, KAB. MOROWALI, SULAWESI TENGAH 94951"
                                  class="flex w-full rounded-lg border border-border bg-background px-3 py-2 text-sm"
                                  @disabled($locked)>{{ $fieldValue('buyer_address') }}</textarea>
                    </div>
                </div>
            </x-card>

            <x-card title="3. Barang / Jasa" description="Setiap barang tampil sebagai kartu. Pilih produk untuk mengisi otomatis, lalu semua kolom tetap bisa diubah manual.">
                <div id="items_container" class="space-y-3"></div>

                @unless($locked)
                    <div class="mt-4">
                        <button type="button" onclick="addRow()"
                                class="inline-flex h-10 w-full items-center justify-center rounded-lg border border-dashed border-border text-sm font-medium text-muted-foreground hover:bg-accent hover:text-foreground">
                            + Tambah Baris Barang / Jasa
                        </button>
                    </div>
                @endunless

                <div class="mt-6 rounded-lg border border-border bg-muted/30 p-4">
                    <h4 class="mb-3 text-sm font-semibold text-foreground">Ringkasan Perhitungan</h4>
                    <div class="grid gap-2 text-sm sm:grid-cols-2">
                        <div class="flex justify-between gap-4 rounded-md bg-background px-3 py-2">
                            <span class="text-muted-foreground">Harga Jual / Penggantian</span>
                            <span id="sum_selling" class="font-medium">0,00</span>
                        </div>
                        <div class="flex justify-between gap-4 rounded-md bg-background px-3 py-2">
                            <span class="text-muted-foreground">Dikurangi Potongan Harga</span>
                            <span id="sum_discount" class="font-medium">0,00</span>
                        </div>
                        <div class="flex justify-between gap-4 rounded-md bg-background px-3 py-2">
                            <span class="text-muted-foreground">Dikurangi Uang Muka</span>
                            <span id="sum_dp" class="font-medium">0,00</span>
                        </div>
                        <div class="flex justify-between gap-4 rounded-md bg-background px-3 py-2">
                            <span class="text-muted-foreground">Dasar Pengenaan Pajak (DPP)</span>
                            <span id="sum_dpp" class="font-medium">0,00</span>
                        </div>
                        <div class="flex justify-between gap-4 rounded-md bg-background px-3 py-2">
                            <span class="text-muted-foreground">Jumlah PPN</span>
                            <span id="sum_vat" class="font-medium">0,00</span>
                        </div>
                        <div class="flex justify-between gap-4 rounded-md bg-background px-3 py-2">
                            <span class="text-muted-foreground">Jumlah PPnBM</span>
                            <span id="sum_ppnbm" class="font-medium">0,00</span>
                        </div>
                        <div class="flex justify-between gap-4 rounded-md border border-primary/40 bg-primary/10 px-3 py-2 sm:col-span-2">
                            <span class="font-semibold text-foreground">Total Akhir</span>
                            <span id="sum_grand" class="text-base font-bold text-foreground">0,00</span>
                        </div>
                    </div>
                </div>
            </x-card>

            <x-card title="4. Penjual, Fasilitas PPN & Tanda Tangan" description="Default sudah terisi dari data PT DMX. Ubah bila perlu untuk tampilan PDF/Excel/XML.">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-foreground">Nama Penjual</label>
                        <input type="text" name="seller_name" value="{{ $fieldValue('seller_name', $defaults['seller_name'] ?? '') }}" class="{{ $inputClass }}" {{ $disabledAttr }}>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-foreground">NPWP Penjual</label>
                        <input type="text" name="seller_tin" value="{{ $fieldValue('seller_tin', $defaults['seller_tin'] ?? '') }}" placeholder="0029 3271 2904 1000" class="{{ $inputClass }}" {{ $disabledAttr }}>
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium text-foreground">Alamat Penjual</label>
                        <textarea name="seller_address" rows="2" class="flex w-full rounded-lg border border-border bg-background px-3 py-2 text-sm" @disabled($locked)>{{ $fieldValue('seller_address', $defaults['seller_address'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-foreground">NITKU Penjual</label>
                        <input type="text" name="seller_nitku" value="{{ $fieldValue('seller_nitku', $defaults['seller_nitku'] ?? '') }}" placeholder="22 digit" class="{{ $inputClass }}" {{ $disabledAttr }}>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-foreground">Catatan Fasilitas PPN</label>
                        <input type="text" name="facility_note" value="{{ $fieldValue('facility_note', $defaults['facility_note'] ?? '') }}" placeholder="PPN Dibebaskan berdasarkan PP Nomor 49 Tahun 2022" class="{{ $inputClass }}" {{ $disabledAttr }}>
                        <p class="mt-1 text-xs text-muted-foreground">Tampil di kotak kiri bawah faktur pajak.</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-foreground">Kota Penandatangan</label>
                        <input type="text" name="signer_city" value="{{ $fieldValue('signer_city', $defaults['signer_city'] ?? '') }}" class="{{ $inputClass }}" {{ $disabledAttr }}>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-foreground">Nama Penandatangan</label>
                        <input type="text" name="signer_name" value="{{ $fieldValue('signer_name', $defaults['signer_name'] ?? '') }}" class="{{ $inputClass }}" {{ $disabledAttr }}>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-foreground">Nama Bank</label>
                        <input type="text" name="bank_name" value="{{ $fieldValue('bank_name', $defaults['bank_name'] ?? '') }}" class="{{ $inputClass }}" {{ $disabledAttr }}>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-foreground">Nama Rekening</label>
                        <input type="text" name="bank_account_name" value="{{ $fieldValue('bank_account_name', $defaults['bank_account_name'] ?? '') }}" class="{{ $inputClass }}" {{ $disabledAttr }}>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-foreground">Nomor Rekening</label>
                        <input type="text" name="bank_account_no" value="{{ $fieldValue('bank_account_no', $defaults['bank_account_no'] ?? '') }}" class="{{ $inputClass }}" {{ $disabledAttr }}>
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium text-foreground">Catatan Internal (tidak dicetak)</label>
                        <textarea name="notes" rows="2" class="flex w-full rounded-lg border border-border bg-background px-3 py-2 text-sm" @disabled($locked)>{{ $fieldValue('notes') }}</textarea>
                    </div>
                </div>
            </x-card>
        </div>

        @unless($locked)
            <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4 shadow-sm">
                <div>
                    @if($isEdit)
                        <button type="button" onclick="document.getElementById('delete_modal').showModal()"
                                class="inline-flex h-9 items-center rounded-lg border border-destructive px-4 text-sm font-medium text-destructive hover:bg-destructive/10">
                            Hapus Invoice
                        </button>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <x-button variant="outline" href="{{ route('tax.special-morowali.index') }}">Kembali</x-button>
                    <x-button type="submit">Simpan Draft</x-button>
                </div>
            </div>
        @endunless
    </form>

    @if($isEdit && ! $locked)
        <form id="approve_form" method="POST" action="{{ route('tax.special-morowali.approve', $invoice) }}" class="mt-3 flex justify-end"
              onsubmit="return confirm('Approve invoice ini? Setelah Approved data dikunci dan XML Coretax bisa diunduh.');">
            @csrf
            <x-button type="submit">Mark Approved</x-button>
        </form>

        <dialog id="delete_modal" class="rounded-lg border border-border bg-card p-0 text-card-foreground shadow-lg backdrop:bg-black/50">
            <form method="POST" action="{{ route('tax.special-morowali.destroy', $invoice) }}" class="w-full max-w-md">
                @csrf
                @method('DELETE')
                <div class="p-6">
                    <h3 class="text-lg font-semibold">Hapus Invoice?</h3>
                    <p class="mt-2 text-sm text-muted-foreground">Invoice {{ $invoice->invoice_no }} beserta seluruh itemnya akan dihapus permanen.</p>
                    <div class="mt-5 flex justify-end gap-2">
                        <x-button type="button" variant="outline" onclick="document.getElementById('delete_modal').close()">Batal</x-button>
                        <x-button type="submit" variant="destructive">Hapus</x-button>
                    </div>
                </div>
            </form>
        </dialog>
    @endif

@unless($locked)
@push('scripts')
<script>
    const PRODUCTS = @json($products);
    const UNITS = @json($unitOptions);
    const INITIAL_ITEMS = @json(array_values($oldItems));
    const LOCKED = @json($locked);

    function formatNumber(value) {
        return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value) || 0);
    }

    function unitOptions(selected) {
        let html = '<option value="">- Pilih Satuan -</option>';
        Object.keys(UNITS).forEach(function (code) {
            html += '<option value="' + code + '"' + (code === selected ? ' selected' : '') + '>' + code + ' — ' + UNITS[code] + '</option>';
        });
        return html;
    }

    function productOptions(selectedId) {
        let html = '<option value="">— Pilih produk (atau isi manual) —</option>';
        PRODUCTS.forEach(function (p) {
            html += '<option value="' + p.id + '"' + (String(p.id) === String(selectedId) ? ' selected' : '') + '>' + escapeHtml(p.label) + '</option>';
        });
        return html;
    }

    function escapeHtml(text) {
        return String(text ?? '').replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    function addRow(data) {
        const item = Object.assign({
            mapping_product_id: '', item_code: '', item_name: '', unit_label: '',
            unit_core_tax: '', qty: 1, unit_price: 0, discount: 0, ppnbm_rate: 0
        }, data || {});
        const container = document.getElementById('items_container');
        const row = document.createElement('div');
        row.className = 'item-row rounded-lg border border-border bg-background/40 p-4';
        row.innerHTML = `
            <div class="mb-3 flex items-center justify-between gap-3">
                <span class="row-number text-sm font-semibold text-foreground">Barang #1</span>
                <button type="button" class="remove-row inline-flex h-8 items-center rounded-md border border-destructive/60 px-2.5 text-xs font-medium text-destructive hover:bg-destructive/10">Hapus Baris</button>
            </div>
            <div class="grid gap-3 md:grid-cols-12">
                <div class="md:col-span-6">
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Pilih Produk</label>
                    <select class="product-select flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-sm">
                        ${productOptions(item.mapping_product_id)}
                    </select>
                    <p class="mt-1 text-[11px] text-muted-foreground">Pilih produk → kode, nama, satuan terisi otomatis. Setelah itu tetap bisa diedit manual.</p>
                </div>
                <div class="md:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Kode Coretax <span class="text-destructive">*</span></label>
                    <input type="text" class="item-code flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-sm" maxlength="6" placeholder="6 digit" value="${escapeHtml(item.item_code)}">
                </div>
                <div class="md:col-span-4">
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Nama Barang / Jasa <span class="text-destructive">*</span></label>
                    <input type="text" class="item-name flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-sm" placeholder="Nama barang/jasa" value="${escapeHtml(item.item_name)}">
                </div>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-3 md:grid-cols-6">
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Qty <span class="text-destructive">*</span></label>
                    <input type="number" step="0.01" min="0" class="item-qty flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-sm text-right" placeholder="0" value="${escapeHtml(item.qty)}">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Satuan (Tampilan)</label>
                    <input type="text" class="item-unit-label flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-sm" placeholder="Piece" value="${escapeHtml(item.unit_label)}">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Satuan Coretax (XML) <span class="text-destructive">*</span></label>
                    <select class="item-unit-core flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-sm">
                        ${unitOptions(item.unit_core_tax)}
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Harga Satuan <span class="text-destructive">*</span></label>
                    <input type="number" step="0.01" min="0" class="item-price flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-sm text-right" placeholder="0" value="${escapeHtml(item.unit_price)}">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Diskon (Rp)</label>
                    <input type="number" step="0.01" min="0" class="item-discount flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-sm text-right" placeholder="0" value="${escapeHtml(item.discount)}">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">PPnBM (%)</label>
                    <input type="number" step="0.01" min="0" max="100" class="item-ppnbm-rate flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-sm text-right" placeholder="0" value="${escapeHtml(item.ppnbm_rate)}">
                </div>
            </div>
            <div class="mt-3 flex items-center justify-end gap-2 border-t border-border pt-2 text-sm">
                <span class="text-muted-foreground">Jumlah baris:</span>
                <span class="row-total font-semibold text-foreground">Rp 0,00</span>
            </div>
        `;
        container.appendChild(row);
        bindRow(row);
        renumberRows();
        recalculate();
    }

    function bindRow(row) {
        row.querySelector('.product-select').addEventListener('change', function () {
            const product = PRODUCTS.find(p => String(p.id) === String(this.value));
            if (!product) return;
            const code = product.code_coretax || product.code_internal || product.code_external || '';
            row.querySelector('.item-code').value = String(code);
            row.querySelector('.item-name').value = product.name || product.name_external || '';
            recalculate();
        });
        row.querySelectorAll('input').forEach(function (input) {
            input.addEventListener('input', recalculate);
        });
        const removeBtn = row.querySelector('.remove-row');
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                row.remove();
                renumberRows();
                recalculate();
            });
        }
    }

    function renumberRows() {
        document.querySelectorAll('#items_container .item-row').forEach(function (row, index) {
            const label = row.querySelector('.row-number');
            if (label) label.textContent = 'Barang #' + (index + 1);
        });
    }

    function recalculate() {
        const rows = Array.from(document.querySelectorAll('#items_container .item-row'));
        let selling = 0, discount = 0, ppnbm = 0;

        rows.forEach(function (row) {
            const qty = Number(row.querySelector('.item-qty').value) || 0;
            const price = Number(row.querySelector('.item-price').value) || 0;
            const disc = Number(row.querySelector('.item-discount').value) || 0;
            const rate = Number(row.querySelector('.item-ppnbm-rate').value) || 0;
            const gross = qty * price;
            const net = Math.max(0, gross - disc);
            selling += gross;
            discount += disc;
            ppnbm += net * rate / 100;

            row.querySelector('.row-total').textContent = 'Rp ' + formatNumber(gross);
        });

        const vatRate = Number(document.getElementById('vat_rate').value) || 0;
        const downPayment = Number(document.getElementById('down_payment').value) || 0;
        const netBase = Math.max(0, selling - discount - downPayment);
        const dpp = vatRate > 0 ? netBase * (vatRate - 1) / vatRate : netBase;
        const vat = dpp * vatRate / 100;
        const grand = selling - discount + vat + ppnbm;

        document.getElementById('sum_selling').textContent = formatNumber(selling);
        document.getElementById('sum_discount').textContent = formatNumber(discount);
        document.getElementById('sum_dp').textContent = formatNumber(downPayment);
        document.getElementById('sum_dpp').textContent = formatNumber(dpp);
        document.getElementById('sum_vat').textContent = formatNumber(vat);
        document.getElementById('sum_ppnbm').textContent = formatNumber(ppnbm);
        document.getElementById('sum_grand').textContent = formatNumber(grand);
    }

    function reindexInputs() {
        const rows = Array.from(document.querySelectorAll('#items_container .item-row'));
        rows.forEach(function (row, index) {
            const map = {
                '.product-select': 'items[' + index + '][mapping_product_id]',
                '.item-code': 'items[' + index + '][item_code]',
                '.item-name': 'items[' + index + '][item_name]',
                '.item-unit-label': 'items[' + index + '][unit_label]',
                '.item-unit-core': 'items[' + index + '][unit_core_tax]',
                '.item-qty': 'items[' + index + '][qty]',
                '.item-price': 'items[' + index + '][unit_price]',
                '.item-discount': 'items[' + index + '][discount]',
                '.item-ppnbm-rate': 'items[' + index + '][ppnbm_rate]',
            };
            Object.keys(map).forEach(function (selector) {
                const el = row.querySelector(selector);
                if (el) el.setAttribute('name', map[selector]);
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (INITIAL_ITEMS.length === 0) {
            addRow();
        } else {
            INITIAL_ITEMS.forEach(function (item) { addRow(item); });
        }
        document.getElementById('vat_rate').addEventListener('input', recalculate);
        document.getElementById('down_payment').addEventListener('input', recalculate);
        document.getElementById('invoice_form').addEventListener('submit', reindexInputs);
        recalculate();
    });
</script>
@endpush
@endunless
</x-layouts.app>
