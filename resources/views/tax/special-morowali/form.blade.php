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
    $oldItems = array_values($oldItems);
    $fieldValue = fn (string $key, $fallback = null) => old($key, $invoice->{$key} ?? $fallback);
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
                @if($locked)
                    <x-button variant="outline" href="{{ route('tax.special-morowali.xml', $invoice) }}" title="Download XML Coretax">XML Coretax</x-button>
                @else
                    <x-button variant="outline" disabled title="XML tersedia setelah invoice Approved">XML Coretax</x-button>
                @endif
                <x-button variant="outline" href="{{ route('tax.special-morowali.excel', $invoice) }}">Download Excel</x-button>
                @if($locked)
                    <form method="POST" action="{{ route('tax.special-morowali.reopen', $invoice) }}" class="inline" onsubmit="return confirm('Buka kembali invoice ke Draft? XML akan dinonaktifkan sampai di-Approved ulang.');">
                        @csrf
                        <x-button type="submit" variant="outline">Buka Kembali ke Draft</x-button>
                    </form>
                @endif
            @endif
        </x-page-header>
    </x-slot>

    <div class="sm-wrap {{ $locked ? 'locked' : '' }}">
        <style>
            .sm-wrap{--bg:#f4f6f9;--card:#fff;--line:#e2e6ec;--text:#17202e;--mute:#667085;--pri:#2563eb;--soft:#eef4ff;--bad:#d92d20;max-width:1200px;margin:0 auto;padding-bottom:110px;color:var(--text);font:14px/1.45 system-ui,"Segoe UI",sans-serif}
            html.dark .sm-wrap{--bg:#0f141c;--card:#171e29;--line:#2b3545;--text:#e8ecf3;--mute:#98a2b3;--pri:#5b8cff;--soft:#1c2a47;--bad:#ff6b5e}
            .sm-wrap *{box-sizing:border-box}
            .sm-wrap h2{margin:0 0 14px;font-size:16px;font-weight:700;color:var(--text)}
            .sm-wrap .card,.sm-wrap details{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:18px;margin-top:16px}
            .sm-wrap summary{cursor:pointer;font-weight:600;font-size:16px}
            .sm-wrap details[open] summary{margin-bottom:14px}
            .sm-wrap .grid{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}
            .sm-wrap .wide{grid-column:1/-1}
            .sm-wrap label{display:block;font-size:12px;font-weight:600;color:var(--mute)}
            .sm-wrap input,.sm-wrap select,.sm-wrap textarea{display:block;width:100%;margin-top:4px;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--card);color:var(--text);font:inherit}
            .sm-wrap input:disabled,.sm-wrap select:disabled,.sm-wrap textarea:disabled{opacity:.65;cursor:not-allowed}
            .sm-wrap :focus-visible{outline:2px solid var(--pri);outline-offset:1px}
            .sm-wrap button{padding:8px 14px;border:1px solid var(--line);border-radius:8px;background:var(--card);color:var(--text);font:inherit;font-weight:600;cursor:pointer}
            .sm-wrap button.pri{background:var(--pri);border-color:var(--pri);color:#fff}
            .sm-wrap button.bad{color:var(--bad);border-color:var(--bad)}
            .sm-wrap .bar{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin-bottom:12px}
            .sm-wrap .bar h2{margin:0}
            .sm-wrap .bar input[type=search]{width:240px;margin:0;flex:0 1 240px}
            .sm-wrap .scroll{overflow-x:auto}
            .sm-wrap table{width:100%;border-collapse:collapse;min-width:680px}
            .sm-wrap th{font-size:11px;text-transform:uppercase;color:var(--mute);text-align:left;padding:8px 10px;border-bottom:2px solid var(--line)}
            .sm-wrap td{padding:10px;border-bottom:1px solid var(--line)}
            .sm-wrap .num{text-align:right;white-space:nowrap}
            .sm-wrap tbody tr{cursor:pointer}
            .sm-wrap tbody tr:hover,.sm-wrap tbody tr:focus{background:var(--soft)}
            .sm-wrap.locked tbody tr{cursor:default}
            .sm-wrap td small{display:block;color:var(--mute)}
            .sm-wrap .warn{color:var(--bad);font-weight:600}
            .sm-wrap .foot{position:fixed;left:16rem;right:0;bottom:0;z-index:40;background:var(--card);border-top:1px solid var(--line);padding:12px 20px}
            .sm-wrap .foot>div{max-width:1160px;margin:auto;display:flex;flex-wrap:wrap;gap:18px;align-items:center}
            .sm-wrap .foot p{margin:0}
            .sm-wrap .foot p span{display:block;font-size:11px;color:var(--mute)}
            .sm-wrap .foot .actions-right{margin-left:auto;display:flex;flex-wrap:wrap;gap:8px;align-items:center}
            .sm-wrap .lock-note{font-size:12px;font-weight:700;color:var(--mute)}
            .sm-wrap dialog{width:min(620px,94vw);border:1px solid var(--line);border-radius:14px;background:var(--card);color:var(--text);padding:20px}
            .sm-wrap dialog::backdrop{background:rgba(0,0,0,.5)}
            .sm-wrap .actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}
            .sm-wrap .actions .push{margin-left:auto}
            .sm-wrap .total{margin-top:14px;padding:10px 12px;border-radius:8px;background:var(--soft);display:flex;justify-content:space-between;font-weight:700}
            @media (max-width:1023px){.sm-wrap .foot{left:0}}
        </style>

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
        @endif

        <form id="invoice_form" method="POST"
              action="{{ $isEdit ? route('tax.special-morowali.update', $invoice) : route('tax.special-morowali.store') }}">
            @csrf
            @if($isEdit)
                @method('PUT')
            @endif

            <section class="card">
                <h2>1. Informasi Invoice</h2>
                <div class="grid">
                    <label>Nomor Invoice *
                        <input name="invoice_no" value="{{ $fieldValue('invoice_no') }}" placeholder="Contoh: DMXS26122184" {{ $disabledAttr }} required>
                    </label>
                    <label>Tanggal Invoice *
                        <input type="date" name="invoice_date" value="{{ old('invoice_date', $invoice->invoice_date?->format('Y-m-d')) }}" {{ $disabledAttr }} required>
                    </label>
                    <label>Nomor PO
                        <input name="po_number" value="{{ $fieldValue('po_number') }}" placeholder="Contoh: SGM-M-26668-26001" {{ $disabledAttr }}>
                    </label>
                    <label>Kode Transaksi *
                        <select name="trx_code" {{ $disabledAttr }} required>
                            <option value="01" @selected($fieldValue('trx_code', '01') === '01')>01 — Normal</option>
                            <option value="04" @selected($fieldValue('trx_code', '01') === '04')>04 — Penggantian</option>
                            <option value="08" @selected($fieldValue('trx_code', '01') === '08')>08 — Dibebaskan (PP 49/2022)</option>
                        </select>
                    </label>
                    <label>Kode Status Faktur Pajak *
                        <input name="tax_status_code" id="tax_status_code" value="{{ $fieldValue('tax_status_code', '00') }}" placeholder="00" maxlength="2" inputmode="numeric" pattern="\d{2}" title="Tepat 2 digit angka (00 = normal, 01 = pengganti pertama)" oninput="this.value=this.value.replace(/\D/g,'').slice(0,2)" {{ $disabledAttr }} required>
                    </label>
                    @unless($locked)
                        <label>Nomor Seri Faktur Pajak (NSFP)
                            <input name="tax_invoice_serial" value="{{ $fieldValue('tax_invoice_serial') }}" placeholder="17 digit, mis. 08012600558508284" maxlength="17" inputmode="numeric" pattern="\d{17}" title="Tepat 17 digit angka, opsional saat draft" oninput="this.value=this.value.replace(/\D/g,'').slice(0,17)" {{ $disabledAttr }}>
                        </label>
                    @endunless
                    <label>Tarif PPN (%) *
                        <input type="number" step="0.01" min="0" max="100" name="vat_rate" id="vat_rate" value="{{ $fieldValue('vat_rate', $defaults['vat_rate'] ?? 12) }}" {{ $disabledAttr }} required>
                    </label>
                    <label>Uang Muka / Termin (Rp)
                        <input type="number" step="0.01" min="0" name="down_payment" id="down_payment" value="{{ $fieldValue('down_payment', 0) }}" {{ $disabledAttr }}>
                    </label>
                </div>
            </section>

            <section class="card">
                <h2>2. Data Pembeli</h2>
                <div class="grid">
                    <label>Nama Pembeli *
                        <input name="buyer_name" value="{{ $fieldValue('buyer_name') }}" placeholder="Contoh: PT. SINAR GUNUNG MOROWALI" {{ $disabledAttr }}>
                    </label>
                    <label>Email Pembeli
                        <input type="email" name="buyer_email" value="{{ $fieldValue('buyer_email') }}" placeholder="opsional" {{ $disabledAttr }}>
                    </label>
                    <label>Jenis Identitas
                        <select name="buyer_id_type" {{ $disabledAttr }}>
                            <option value="TIN" @selected($fieldValue('buyer_id_type', 'TIN') === 'TIN')>NPWP (TIN)</option>
                            <option value="National ID" @selected($fieldValue('buyer_id_type', 'TIN') === 'National ID')>NIK (National ID)</option>
                        </select>
                    </label>
                    <label>NPWP / NIK (16 digit) *
                        <input name="buyer_tin" maxlength="16" value="{{ $fieldValue('buyer_tin') }}" placeholder="Contoh: 0626213755833000" {{ $disabledAttr }}>
                    </label>
                    <label>NITKU (22 digit, opsional)
                        <input name="buyer_nitku" maxlength="22" value="{{ $fieldValue('buyer_nitku') }}" placeholder="Contoh: 0626213755833000000000" {{ $disabledAttr }}>
                    </label>
                    <label class="wide">Alamat Pembeli *
                        <textarea name="buyer_address" rows="2" placeholder="Alamat lengkap pembeli" {{ $disabledAttr }}>{{ $fieldValue('buyer_address') }}</textarea>
                    </label>
                </div>
            </section>

            <section class="card">
                <div class="bar">
                    <h2>3. Barang / Jasa (<span id="count">0</span>)</h2>
                    <input type="search" id="search" placeholder="Cari nama barang…" aria-label="Cari barang">
                    @unless($locked)
                        <button type="button" class="pri" id="add">+ Tambah Barang</button>
                    @endunless
                </div>
                <div class="scroll">
                    <table>
                        <thead>
                        <tr>
                            <th>No</th>
                            <th>Barang / Jasa</th>
                            <th class="num">Qty</th>
                            <th class="num">Harga</th>
                            <th class="num">Diskon</th>
                            <th class="num">Jumlah</th>
                        </tr>
                        </thead>
                        <tbody id="rows"></tbody>
                    </table>
                </div>
                <p style="margin:10px 0 0;color:var(--mute)">
                    {{ $locked ? 'Data barang terkunci karena invoice sudah Approved.' : 'Klik baris untuk mengubah detail barang, pilih produk, dan isi qty/satuan/harga secara manual.' }}
                </p>
                <div id="hidden"></div>
            </section>

            <details>
                <summary>4. Penjual, Fasilitas PPN &amp; Tanda Tangan</summary>
                <div class="grid">
                    <label>Nama Penjual
                        <input name="seller_name" value="{{ $fieldValue('seller_name', $defaults['seller_name'] ?? '') }}" {{ $disabledAttr }}>
                    </label>
                    <label>NPWP Penjual
                        <input name="seller_tin" value="{{ $fieldValue('seller_tin', $defaults['seller_tin'] ?? '') }}" placeholder="0029 3271 2904 1000" {{ $disabledAttr }}>
                    </label>
                    <label>NITKU Penjual
                        <input name="seller_nitku" value="{{ $fieldValue('seller_nitku', $defaults['seller_nitku'] ?? '') }}" placeholder="22 digit" {{ $disabledAttr }}>
                    </label>
                    <label class="wide">Alamat Penjual
                        <textarea name="seller_address" rows="2" {{ $disabledAttr }}>{{ $fieldValue('seller_address', $defaults['seller_address'] ?? '') }}</textarea>
                    </label>
                    <label>Catatan Fasilitas PPN
                        <input name="facility_note" value="{{ $fieldValue('facility_note', $defaults['facility_note'] ?? '') }}" placeholder="PPN Dibebaskan berdasarkan PP Nomor 49 Tahun 2022" {{ $disabledAttr }}>
                    </label>
                    <label>Kota Penandatangan
                        <input name="signer_city" value="{{ $fieldValue('signer_city', $defaults['signer_city'] ?? '') }}" {{ $disabledAttr }}>
                    </label>
                    <label>Nama Penandatangan
                        <input name="signer_name" value="{{ $fieldValue('signer_name', $defaults['signer_name'] ?? '') }}" {{ $disabledAttr }}>
                    </label>
                    <label>Nama Bank
                        <input name="bank_name" value="{{ $fieldValue('bank_name', $defaults['bank_name'] ?? '') }}" {{ $disabledAttr }}>
                    </label>
                    <label>Nama Rekening
                        <input name="bank_account_name" value="{{ $fieldValue('bank_account_name', $defaults['bank_account_name'] ?? '') }}" {{ $disabledAttr }}>
                    </label>
                    <label>Nomor Rekening
                        <input name="bank_account_no" value="{{ $fieldValue('bank_account_no', $defaults['bank_account_no'] ?? '') }}" {{ $disabledAttr }}>
                    </label>
                    <label class="wide">Catatan Internal (tidak dicetak)
                        <textarea name="notes" rows="2" {{ $disabledAttr }}>{{ $fieldValue('notes') }}</textarea>
                    </label>
                </div>
            </details>

            <div class="foot">
                <div>
                    <p><span>Harga Jual</span><b id="s_sell"></b></p>
                    <p><span>Diskon</span><b id="s_disc"></b></p>
                    <p><span>DPP</span><b id="s_dpp"></b></p>
                    <p><span>PPN</span><b id="s_vat"></b></p>
                    <p><span>PPnBM</span><b id="s_lux"></b></p>
                    <p style="font-size:18px"><span>Total Akhir</span><b id="s_grand"></b></p>
                    <div class="actions-right">
                        @if($locked)
                            <span class="lock-note">Approved — terkunci</span>
                        @else
                            @if($isEdit)
                                <button type="button" class="bad" onclick="document.getElementById('delete_modal').showModal()">Hapus Invoice</button>
                                <button type="submit" form="approve_form" onclick="return confirm('Approve invoice ini? Setelah Approved data dikunci dan XML Coretax bisa diunduh.');">Mark Approved</button>
                            @endif
                            <button type="submit" class="pri">Simpan Draft</button>
                        @endif
                    </div>
                </div>
            </div>
        </form>

        @if($locked)
            <section class="card">
                <h2>Nomor Seri Faktur Pajak (NSFP)</h2>
                <p style="margin:0 0 10px;color:var(--mute);font-size:13px">
                    Invoice sudah Approved dan data terkunci. Marketing tetap dapat menyimpan Nomor Seri Faktur Pajak asli di sini.
                    Nomor seri asli disimpan untuk integrasi Coretax; tampilan mockup/PDF tetap menampilkan versi masking
                    <strong>{{ $invoice->maskedTaxInvoiceNumber() }}</strong>.
                </p>
                <form method="POST" action="{{ route('tax.special-morowali.nsfp', $invoice) }}">
                    @csrf
                    <div class="grid">
                        <label>Nomor Seri Faktur Pajak (17 digit) *
                            <input name="tax_invoice_serial" value="{{ old('tax_invoice_serial', $invoice->tax_invoice_serial) }}" placeholder="Contoh: 08012600558508284" maxlength="17" inputmode="numeric" pattern="\d{17}" title="Tepat 17 digit angka" oninput="this.value=this.value.replace(/\D/g,'').slice(0,17)" required>
                        </label>
                    </div>
                    <div class="actions">
                        <button type="submit" class="pri">Simpan Nomor Seri</button>
                    </div>
                </form>
            </section>
        @endif

        <dialog id="modal" aria-labelledby="m_title">
            <form id="item_form" novalidate>
                <h2 id="m_title">Detail Barang</h2>
                <div class="grid">
                    <label class="wide">Pilih Produk
                        <select name="mapping_product_id"></select>
                    </label>
                    <label class="wide">Nama Barang / Jasa *
                        <input name="item_name" required>
                    </label>
                    <label>Kode Coretax (6 digit) *
                        <input name="item_code" maxlength="6" pattern="\d{6}" required>
                    </label>
                    <label>Qty *
                        <input type="number" name="qty" min="0.01" step="0.01" required>
                    </label>
                    <label>Satuan (tampilan)
                        <input name="unit_label">
                    </label>
                    <label>Satuan Coretax *
                        <select name="unit_core_tax" required></select>
                    </label>
                    <label>Harga Satuan *
                        <input type="number" name="unit_price" min="0" step="0.01" required>
                    </label>
                    <label>Diskon (Rp)
                        <input type="number" name="discount" min="0" step="0.01">
                    </label>
                    <label>PPnBM (%)
                        <input type="number" name="ppnbm_rate" min="0" max="100" step="0.01">
                    </label>
                </div>
                <div class="total"><span>Jumlah baris</span><span id="m_total"></span></div>
                <div class="actions">
                    <button type="button" class="bad" id="del">Hapus</button>
                    <button type="button" id="dup">Salin</button>
                    <button type="button" class="push" id="cancel">Batal</button>
                    <button type="button" id="next">Simpan &amp; Berikutnya</button>
                    <button type="submit" class="pri">Simpan</button>
                </div>
            </form>
        </dialog>

        @if($isEdit && ! $locked)
            <form id="approve_form" method="POST" action="{{ route('tax.special-morowali.approve', $invoice) }}" class="hidden">
                @csrf
            </form>

            <dialog id="delete_modal">
                <form method="POST" action="{{ route('tax.special-morowali.destroy', $invoice) }}">
                    @csrf
                    @method('DELETE')
                    <h2>Hapus Invoice?</h2>
                    <p style="margin:0;color:var(--mute);font-size:13px">Invoice {{ $invoice->invoice_no }} beserta seluruh itemnya akan dihapus permanen.</p>
                    <div class="actions">
                        <button type="button" class="push" onclick="document.getElementById('delete_modal').close()">Batal</button>
                        <button type="submit" class="bad">Hapus</button>
                    </div>
                </form>
            </dialog>
        @endif

        @unless($locked)
            @push('scripts')
                <script>
                    const DATA = {
                        PRODUCTS: @json($products),
                        UNITS: @json($units),
                        LOCKED: @json($locked),
                        ITEMS: @json($oldItems)
                    };
                    const $ = id => document.getElementById(id);
                    const items = DATA.ITEMS.map(x => ({...x}));
                    const f = $('item_form').elements, modal = $('modal');
                    const rp = n => (Number(n)||0).toLocaleString('id-ID', {minimumFractionDigits:2, maximumFractionDigits:2});
                    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => '&#'+c.charCodeAt(0)+';');
                    const gross = i => (Number(i.qty)||0) * (Number(i.unit_price)||0);
                    const complete = i => i.item_name && /^\d{6}$/.test(i.item_code) && Number(i.qty) > 0 && i.unit_core_tax;
                    let current = -1; // -1 = barang baru

                    function render() {
                        const q = $('search').value.toLowerCase();
                        $('rows').innerHTML = items.map((i,n) => !String(i.item_name).toLowerCase().includes(q) ? '' :
                            `<tr tabindex="0" data-n="${n}"><td>${n+1}</td>
                             <td><b>${esc(i.item_name)}</b><small>Kode ${esc(i.item_code)}${complete(i) ? '' : ' <span class="warn">• belum lengkap</span>'}</small></td>
                             <td class="num">${esc(i.qty)} ${esc(i.unit_label)}</td><td class="num">${rp(i.unit_price)}</td>
                             <td class="num">${rp(i.discount)}</td><td class="num"><b>${rp(gross(i))}</b></td></tr>`).join('')
                            || '<tr><td colspan="6">Belum ada barang.</td></tr>';
                        $('count').textContent = items.length;
                        $('hidden').innerHTML = items.map((i,n) => Object.entries(i).map(([k,v]) =>
                            `<input type="hidden" name="items[${n}][${k}]" value="${esc(v)}">`).join('')).join('');
                        summary();
                    }

                    function summary() {
                        let sell=0, disc=0, lux=0;
                        items.forEach(i => {
                            sell += gross(i); disc += Number(i.discount)||0;
                            lux += Math.max(0, gross(i)-(i.discount||0)) * (i.ppnbm_rate||0) / 100;
                        });
                        const rate = Number($('vat_rate').value)||0;
                        const base = Math.max(0, sell - disc - (Number($('down_payment').value)||0));
                        const dpp = rate > 0 ? base*(rate-1)/rate : base;
                        const vat = dpp*rate/100;
                        [['s_sell',sell],['s_disc',disc],['s_dpp',dpp],['s_vat',vat],['s_lux',lux],['s_grand',sell-disc+vat+lux]]
                            .forEach(([id,v]) => $(id).textContent = rp(v));
                    }

                    const read = () => Object.fromEntries(['mapping_product_id','item_code','item_name','unit_label','unit_core_tax','qty','unit_price','discount','ppnbm_rate'].map(k => [k, f[k].value]));
                    const preview = () => $('m_total').textContent = 'Rp ' + rp(gross(read()));

                    function openItem(n) {
                        if (DATA.LOCKED) return;
                        current = n;
                        const item = items[n] || {qty:1, unit_label:'Piece', unit_core_tax:'UM.0021', unit_price:0, discount:0, ppnbm_rate:0};
                        $('item_form').reset();
                        Object.entries(item).forEach(([k,v]) => f[k] && (f[k].value = v ?? ''));
                        $('m_title').textContent = n < 0 ? 'Tambah Barang' : 'Barang #' + (n+1);
                        $('del').hidden = $('dup').hidden = n < 0;
                        preview();
                        if (!modal.open) modal.showModal();
                    }

                    function save() {
                        if (!$('item_form').reportValidity()) return false;
                        if (current < 0) current = items.push(read()) - 1; else items[current] = read();
                        render();
                        return true;
                    }

                    f.mapping_product_id.innerHTML = '<option value="">— Isi manual —</option>' +
                        DATA.PRODUCTS.map(p => `<option value="${esc(p.id)}">${esc(p.label)}</option>`).join('');
                    f.unit_core_tax.innerHTML = '<option value="">- Pilih Satuan -</option>' +
                        Object.entries(DATA.UNITS).map(([k,v]) => `<option value="${esc(k)}">${esc(k)} — ${esc(v)}</option>`).join('');
                    f.mapping_product_id.onchange = e => {
                        const p = DATA.PRODUCTS.find(p => String(p.id) === e.target.value);
                        if (!p) return;
                        f.item_name.value = p.name || p.name_external || '';
                        f.item_code.value = p.code_coretax || p.code_internal || p.code_external || '';
                    };
                    $('item_form').oninput = preview;
                    $('item_form').onsubmit = e => { e.preventDefault(); if (save()) modal.close(); };
                    $('next').onclick = () => { if (save()) openItem(current+1 < items.length ? current+1 : -1); };
                    $('cancel').onclick = () => modal.close();
                    $('add').onclick = () => openItem(-1);
                    $('del').onclick = () => { if (confirm('Hapus barang ini?')) { items.splice(current,1); render(); modal.close(); } };
                    $('dup').onclick = () => { if (save()) { items.splice(current+1, 0, {...items[current]}); render(); openItem(current+1); } };
                    $('rows').onclick = e => { const r = e.target.closest('tr[data-n]'); if (r) openItem(+r.dataset.n); };
                    $('rows').onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); e.target.click(); } };
                    $('search').oninput = render;
                    $('search').onkeydown = e => { if (e.key === 'Enter') e.preventDefault(); };
                    $('vat_rate').oninput = $('down_payment').oninput = summary;
                    $('invoice_form').onsubmit = e => {
                        if (!items.length) {
                            e.preventDefault();
                            alert('Minimal harus ada 1 barang / jasa.');
                            openItem(-1);
                            return;
                        }
                        const bad = items.findIndex(i => !complete(i));
                        if (bad >= 0) {
                            e.preventDefault();
                            openItem(bad);
                            return;
                        }
                        render();
                    };
                    render();
                </script>
            @endpush
        @else
            @push('scripts')
                <script>
                    const DATA = { PRODUCTS: [], UNITS: {}, LOCKED: true, ITEMS: @json($oldItems) };
                    const $ = id => document.getElementById(id);
                    const items = DATA.ITEMS.map(x => ({...x}));
                    const rp = n => (Number(n)||0).toLocaleString('id-ID', {minimumFractionDigits:2, maximumFractionDigits:2});
                    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => '&#'+c.charCodeAt(0)+';');
                    const gross = i => (Number(i.qty)||0) * (Number(i.unit_price)||0);
                    const complete = i => i.item_name && /^\d{6}$/.test(i.item_code) && Number(i.qty) > 0 && i.unit_core_tax;
                    function render() {
                        const q = $('search').value.toLowerCase();
                        $('rows').innerHTML = items.map((i,n) => !String(i.item_name).toLowerCase().includes(q) ? '' :
                            `<tr data-n="${n}"><td>${n+1}</td>
                             <td><b>${esc(i.item_name)}</b><small>Kode ${esc(i.item_code)}${complete(i) ? '' : ' <span class="warn">• belum lengkap</span>'}</small></td>
                             <td class="num">${esc(i.qty)} ${esc(i.unit_label)}</td><td class="num">${rp(i.unit_price)}</td>
                             <td class="num">${rp(i.discount)}</td><td class="num"><b>${rp(gross(i))}</b></td></tr>`).join('')
                            || '<tr><td colspan="6">Belum ada barang.</td></tr>';
                        $('count').textContent = items.length;
                        let sell=0, disc=0, lux=0;
                        items.forEach(i => {
                            sell += gross(i); disc += Number(i.discount)||0;
                            lux += Math.max(0, gross(i)-(i.discount||0)) * (i.ppnbm_rate||0) / 100;
                        });
                        const rate = Number($('vat_rate').value)||0;
                        const base = Math.max(0, sell - disc - (Number($('down_payment').value)||0));
                        const dpp = rate > 0 ? base*(rate-1)/rate : base;
                        const vat = dpp*rate/100;
                        [['s_sell',sell],['s_disc',disc],['s_dpp',dpp],['s_vat',vat],['s_lux',lux],['s_grand',sell-disc+vat+lux]]
                            .forEach(([id,v]) => $(id).textContent = rp(v));
                    }
                    $('search').oninput = render;
                    $('search').onkeydown = e => { if (e.key === 'Enter') e.preventDefault(); };
                    render();
                </script>
            @endpush
        @endunless
    </div>
</x-layouts.app>
