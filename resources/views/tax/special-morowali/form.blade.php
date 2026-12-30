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
@endphp

<x-layouts.app>
    <x-slot name="header">
        <x-page-header
            back-url="{{ route('tax.special-morowali.index') }}"
            title="{{ $isEdit ? 'Invoice Special Morowali' : 'Tambah Invoice Special Morowali' }}"
            description="{{ $locked ? 'Invoice sudah Approved dan terkunci. Buka kembali ke Draft jika perlu revisi.' : 'Isi data invoice manual, pilih produk lalu sesuaikan nilainya secara custom.' }}">
            @if($isEdit)
                <x-button variant="outline" href="{{ route('tax.special-morowali.pdf', $invoice) }}">Download PDF</x-button>
                <x-button variant="outline" href="{{ route('tax.special-morowali.excel', $invoice) }}">Download Excel</x-button>
                @if($locked)
                    <x-button href="{{ route('tax.special-morowali.xml', $invoice) }}">Download XML</x-button>
                    <form method="POST" action="{{ route('tax.special-morowali.reopen', $invoice) }}" class="inline" onsubmit="return confirm('Buka kembali invoice ke Draft? XML akan dinonaktifkan sampai di-Approved ulang.');">
                        @csrf
                        <x-button type="submit" variant="outline">Buka Kembali ke Draft</x-button>
                    </form>
                @else
                    <form method="POST" action="{{ route('tax.special-morowali.approve', $invoice) }}" class="inline" onsubmit="return confirm('Approve invoice ini? Setelah Approved data dikunci dan XML Coretax bisa diunduh.');">
                        @csrf
                        <x-button type="submit">Mark Approved</x-button>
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

    <x-alert type="info" class="mb-4">
        <strong>Panduan pengisian:</strong>
        isi data invoice &amp; pembeli, lalu pada tabel <strong>Barang / Jasa</strong> pilih produk dari daftar
        (kode, nama, satuan otomatis terisi) dan ubah nilainya secara manual bila perlu.
        Kode Coretax harus 6 digit, NPWP/NIK 16 digit, NITKU 22 digit.
        Setelah <strong>Mark Approved</strong>, data terkunci dan XML Coretax bisa diunduh.
    </x-alert>

    @if($locked)
        <x-alert type="info" class="mb-4">
            Status: <strong>Approved</strong>
            @if($invoice->approved_at)
                pada {{ $invoice->approved_at->format('d/m/Y H:i') }}
            @endif
            @if($invoice->approver)
                oleh {{ $invoice->approver->name }}
            @endif
            . Data invoice dan item terkunci.
        </x-alert>
    @endif

    <form id="invoice_form" method="POST"
          action="{{ $isEdit ? route('tax.special-morowali.update', $invoice) : route('tax.special-morowali.store') }}">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <div class="space-y-6">
            <x-card title="Data Invoice" description="Nomor invoice, tanggal, dan data pembeli untuk faktur pajak.">
                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="invoice_no" class="mb-1 block text-sm font-medium text-muted-foreground">Nomor Invoice</label>
                        <x-input id="invoice_no" name="invoice_no" value="{{ $fieldValue('invoice_no') }}" placeholder="Contoh: DMXS26122184" required @disabled($locked) />
                    </div>
                    <div>
                        <label for="invoice_date" class="mb-1 block text-sm font-medium text-muted-foreground">Tanggal Invoice</label>
                        <x-input id="invoice_date" name="invoice_date" type="date"
                                 value="{{ old('invoice_date', $invoice->invoice_date?->format('Y-m-d')) }}" required @disabled($locked) />
                    </div>
                    <div>
                        <label for="po_number" class="mb-1 block text-sm font-medium text-muted-foreground">Nomor PO</label>
                        <x-input id="po_number" name="po_number" value="{{ $fieldValue('po_number') }}" placeholder="Contoh: SGM-M-26668-26001" @disabled($locked) />
                    </div>
                    <div>
                        <label for="trx_code" class="mb-1 block text-sm font-medium text-muted-foreground">Kode Transaksi</label>
                        <select id="trx_code" name="trx_code" required class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm" @disabled($locked)>
                            <option value="01" @selected($fieldValue('trx_code', '01') === '01')>01 — Normal</option>
                            <option value="04" @selected($fieldValue('trx_code', '01') === '04')>04 — Penggantian</option>
                            <option value="08" @selected($fieldValue('trx_code', '01') === '08')>08 — Dibebaskan (PP 49/2022)</option>
                        </select>
                    </div>
                    <div>
                        <label for="vat_rate" class="mb-1 block text-sm font-medium text-muted-foreground">Tarif PPN (%)</label>
                        <x-input id="vat_rate" name="vat_rate" type="number" step="0.01" min="0" max="100"
                                 value="{{ $fieldValue('vat_rate', $defaults['vat_rate'] ?? 12) }}" placeholder="12" required @disabled($locked) />
                    </div>
                    <div>
                        <label for="down_payment" class="mb-1 block text-sm font-medium text-muted-foreground">Uang Muka / Termin (Rp)</label>
                        <x-input id="down_payment" name="down_payment" type="number" step="0.01" min="0"
                                 value="{{ $fieldValue('down_payment', 0) }}" placeholder="0" @disabled($locked) />
                    </div>
                </div>
            </x-card>

            <x-card title="Data Pembeli" description="NPWP/NIK pembeli 16 digit, nama, alamat, NITKU 22 digit bila ada.">
                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="buyer_id_type" class="mb-1 block text-sm font-medium text-muted-foreground">Jenis Identitas</label>
                        <select id="buyer_id_type" name="buyer_id_type" class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm" @disabled($locked)>
                            <option value="TIN" @selected($fieldValue('buyer_id_type', 'TIN') === 'TIN')>NPWP (TIN)</option>
                            <option value="National ID" @selected($fieldValue('buyer_id_type', 'TIN') === 'National ID')>NIK (National ID)</option>
                        </select>
                    </div>
                    <div>
                        <label for="buyer_tin" class="mb-1 block text-sm font-medium text-muted-foreground">NPWP / NIK (16 digit)</label>
                        <x-input id="buyer_tin" name="buyer_tin" value="{{ $fieldValue('buyer_tin') }}" placeholder="Contoh: 0626213755833000" @disabled($locked) />
                    </div>
                    <div>
                        <label for="buyer_nitku" class="mb-1 block text-sm font-medium text-muted-foreground">NITKU (22 digit, opsional)</label>
                        <x-input id="buyer_nitku" name="buyer_nitku" value="{{ $fieldValue('buyer_nitku') }}" placeholder="Contoh: 0626213755833000000000" @disabled($locked) />
                    </div>
                    <div class="md:col-span-2">
                        <label for="buyer_name" class="mb-1 block text-sm font-medium text-muted-foreground">Nama Pembeli</label>
                        <x-input id="buyer_name" name="buyer_name" value="{{ $fieldValue('buyer_name') }}" placeholder="Contoh: SINAR GUNUNG MOROWALI" @disabled($locked) />
                    </div>
                    <div>
                        <label for="buyer_email" class="mb-1 block text-sm font-medium text-muted-foreground">Email Pembeli (opsional)</label>
                        <x-input id="buyer_email" name="buyer_email" type="email" value="{{ $fieldValue('buyer_email') }}" placeholder="pajak@perusahaan.co.id" @disabled($locked) />
                    </div>
                    <div class="md:col-span-3">
                        <label for="buyer_address" class="mb-1 block text-sm font-medium text-muted-foreground">Alamat Pembeli</label>
                        <textarea id="buyer_address" name="buyer_address" rows="2"
                                  placeholder="Alamat lengkap pembeli"
                                  class="flex w-full rounded-lg border border-border bg-background px-3 py-2 text-sm"
                                  @disabled($locked)>{{ $fieldValue('buyer_address') }}</textarea>
                    </div>
                </div>
            </x-card>

            <x-card title="Barang / Jasa" description="Pilih produk dari daftar untuk mengisi otomatis, lalu semua field tetap bisa diubah custom.">
                <div class="w-full overflow-x-auto">
                    <table class="w-full min-w-[1180px] text-sm">
                        <thead class="border-b border-border">
                            <tr>
                                <th class="h-10 w-10 px-2 text-left font-medium text-muted-foreground">#</th>
                                <th class="h-10 min-w-[230px] px-2 text-left font-medium text-muted-foreground">Pilih Produk</th>
                                <th class="h-10 w-28 px-2 text-left font-medium text-muted-foreground">Kode Coretax</th>
                                <th class="h-10 min-w-[260px] px-2 text-left font-medium text-muted-foreground">Nama Barang/Jasa</th>
                                <th class="h-10 w-24 px-2 text-left font-medium text-muted-foreground">Qty</th>
                                <th class="h-10 w-28 px-2 text-left font-medium text-muted-foreground">Satuan (Tampilan)</th>
                                <th class="h-10 w-28 px-2 text-left font-medium text-muted-foreground">Satuan Coretax (XML)</th>
                                <th class="h-10 w-36 px-2 text-left font-medium text-muted-foreground">Harga Satuan</th>
                                <th class="h-10 w-32 px-2 text-left font-medium text-muted-foreground">Diskon</th>
                                <th class="h-10 w-24 px-2 text-left font-medium text-muted-foreground">PPnBM %</th>
                                <th class="h-10 w-36 px-2 text-right font-medium text-muted-foreground">Jumlah</th>
                                <th class="h-10 w-14 px-2"></th>
                            </tr>
                        </thead>
                        <tbody id="items_body"></tbody>
                    </table>
                </div>

                @unless($locked)
                    <div class="mt-3">
                        <x-button type="button" variant="outline" onclick="addRow()">+ Tambah Baris</x-button>
                    </div>
                @endunless

                <div class="mt-5 grid gap-2 border-t border-border pt-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div class="flex justify-between gap-4"><span class="text-muted-foreground">Harga Jual / Penggantian</span><span id="sum_selling" class="font-medium">0,00</span></div>
                    <div class="flex justify-between gap-4"><span class="text-muted-foreground">Dikurangi Potongan Harga</span><span id="sum_discount" class="font-medium">0,00</span></div>
                    <div class="flex justify-between gap-4"><span class="text-muted-foreground">Dikurangi Uang Muka</span><span id="sum_dp" class="font-medium">0,00</span></div>
                    <div class="flex justify-between gap-4"><span class="text-muted-foreground">Dasar Pengenaan Pajak (DPP)</span><span id="sum_dpp" class="font-medium">0,00</span></div>
                    <div class="flex justify-between gap-4"><span class="text-muted-foreground">Jumlah PPN</span><span id="sum_vat" class="font-medium">0,00</span></div>
                    <div class="flex justify-between gap-4"><span class="text-muted-foreground">Jumlah PPnBM</span><span id="sum_ppnbm" class="font-medium">0,00</span></div>
                    <div class="flex justify-between gap-4 lg:col-span-3 lg:border-t lg:border-border lg:pt-2"><span class="font-semibold">Total Akhir</span><span id="sum_grand" class="text-base font-bold">0,00</span></div>
                </div>
            </x-card>

            <x-card title="Penjual, Fasilitas, dan Tanda Tangan" description="Data penjual, catatan fasilitas PPN, penandatangan, dan rekening bank untuk Excel invoice.">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">Nama Penjual</label>
                        <x-input name="seller_name" value="{{ $fieldValue('seller_name', $defaults['seller_name'] ?? '') }}" @disabled($locked) />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">NPWP Penjual</label>
                        <x-input name="seller_tin" value="{{ $fieldValue('seller_tin', $defaults['seller_tin'] ?? '') }}" @disabled($locked) />
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">Alamat Penjual</label>
                        <textarea name="seller_address" rows="2" class="flex w-full rounded-lg border border-border bg-background px-3 py-2 text-sm" @disabled($locked)>{{ $fieldValue('seller_address', $defaults['seller_address'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">NITKU Penjual</label>
                        <x-input name="seller_nitku" value="{{ $fieldValue('seller_nitku', $defaults['seller_nitku'] ?? '') }}" @disabled($locked) />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">Catatan Fasilitas PPN</label>
                        <x-input name="facility_note" value="{{ $fieldValue('facility_note', $defaults['facility_note'] ?? '') }}" @disabled($locked) />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">Kota Penandatangan</label>
                        <x-input name="signer_city" value="{{ $fieldValue('signer_city', $defaults['signer_city'] ?? '') }}" @disabled($locked) />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">Nama Penandatangan</label>
                        <x-input name="signer_name" value="{{ $fieldValue('signer_name', $defaults['signer_name'] ?? '') }}" @disabled($locked) />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">Nama Bank</label>
                        <x-input name="bank_name" value="{{ $fieldValue('bank_name', $defaults['bank_name'] ?? '') }}" @disabled($locked) />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">Nama Rekening</label>
                        <x-input name="bank_account_name" value="{{ $fieldValue('bank_account_name', $defaults['bank_account_name'] ?? '') }}" @disabled($locked) />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">Nomor Rekening</label>
                        <x-input name="bank_account_no" value="{{ $fieldValue('bank_account_no', $defaults['bank_account_no'] ?? '') }}" @disabled($locked) />
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium text-muted-foreground">Catatan Internal (tidak dicetak)</label>
                        <textarea name="notes" rows="2" class="flex w-full rounded-lg border border-border bg-background px-3 py-2 text-sm" @disabled($locked)>{{ $fieldValue('notes') }}</textarea>
                    </div>
                </div>
            </x-card>
        </div>

        @unless($locked)
            <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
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
</x-layouts.app>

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
        let html = '<option value="">- Pilih -</option>';
        Object.keys(UNITS).forEach(function (code) {
            html += '<option value="' + code + '"' + (code === selected ? ' selected' : '') + '>' + code + ' — ' + UNITS[code] + '</option>';
        });
        return html;
    }

    function productOptions(selectedId) {
        let html = '<option value="">— Custom / tanpa produk —</option>';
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
        const tbody = document.getElementById('items_body');
        const tr = document.createElement('tr');
        tr.className = 'border-b border-border align-top item-row';
        tr.innerHTML = `
            <td class="px-2 py-2 text-muted-foreground row-number"></td>
            <td class="px-2 py-2">
                <select class="product-select flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" ${LOCKED ? 'disabled' : ''}>
                    ${productOptions(item.mapping_product_id)}
                </select>
            </td>
            <td class="px-2 py-2"><input type="text" class="item-code flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" maxlength="6" placeholder="6 digit" value="${escapeHtml(item.item_code)}" ${LOCKED ? 'disabled' : ''}></td>
            <td class="px-2 py-2"><input type="text" class="item-name flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" placeholder="Nama barang/jasa" value="${escapeHtml(item.item_name)}" ${LOCKED ? 'disabled' : ''}></td>
            <td class="px-2 py-2"><input type="number" step="0.01" min="0" class="item-qty flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs text-right" placeholder="0" value="${escapeHtml(item.qty)}" ${LOCKED ? 'disabled' : ''}></td>
            <td class="px-2 py-2"><input type="text" class="item-unit-label flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" placeholder="Piece" value="${escapeHtml(item.unit_label)}" ${LOCKED ? 'disabled' : ''}></td>
            <td class="px-2 py-2"><select class="item-unit-core flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" ${LOCKED ? 'disabled' : ''}>${unitOptions(item.unit_core_tax)}</select></td>
            <td class="px-2 py-2"><input type="number" step="0.01" min="0" class="item-price flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs text-right" placeholder="0" value="${escapeHtml(item.unit_price)}" ${LOCKED ? 'disabled' : ''}></td>
            <td class="px-2 py-2"><input type="number" step="0.01" min="0" class="item-discount flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs text-right" placeholder="0" value="${escapeHtml(item.discount)}" ${LOCKED ? 'disabled' : ''}></td>
            <td class="px-2 py-2"><input type="number" step="0.01" min="0" max="100" class="item-ppnbm-rate flex h-9 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs text-right" placeholder="0" value="${escapeHtml(item.ppnbm_rate)}" ${LOCKED ? 'disabled' : ''}></td>
            <td class="px-2 py-2 text-right row-total font-medium">0,00</td>
            <td class="px-2 py-2 text-right">
                ${LOCKED ? '' : '<button type="button" class="remove-row rounded-md border border-border px-2 py-1 text-xs text-destructive hover:bg-destructive/10">Hapus</button>'}
            </td>
        `;
        tbody.appendChild(tr);
        bindRow(tr);
        recalculate();
    }

    function bindRow(tr) {
        tr.querySelector('.product-select').addEventListener('change', function () {
            const product = PRODUCTS.find(p => String(p.id) === String(this.value));
            if (!product) return;
            const code = product.code_coretax || product.code_internal || product.code_external || '';
            tr.querySelector('.item-code').value = String(code);
            tr.querySelector('.item-name').value = product.name || product.name_external || '';
            recalculate();
        });
        tr.querySelectorAll('input').forEach(function (input) {
            input.addEventListener('input', recalculate);
        });
        const removeBtn = tr.querySelector('.remove-row');
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                tr.remove();
                recalculate();
            });
        }
    }

    function recalculate() {
        const rows = Array.from(document.querySelectorAll('#items_body tr.item-row'));
        let selling = 0, discount = 0, ppnbm = 0;

        rows.forEach(function (tr, index) {
            const qty = Number(tr.querySelector('.item-qty').value) || 0;
            const price = Number(tr.querySelector('.item-price').value) || 0;
            const disc = Number(tr.querySelector('.item-discount').value) || 0;
            const rate = Number(tr.querySelector('.item-ppnbm-rate').value) || 0;
            const gross = qty * price;
            const net = Math.max(0, gross - disc);
            selling += gross;
            discount += disc;
            ppnbm += net * rate / 100;

            tr.querySelector('.row-number').textContent = index + 1;
            tr.querySelector('.row-total').textContent = formatNumber(gross);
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
        const rows = Array.from(document.querySelectorAll('#items_body tr.item-row'));
        rows.forEach(function (tr, index) {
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
                const el = tr.querySelector(selector);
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
