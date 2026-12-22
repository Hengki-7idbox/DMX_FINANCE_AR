<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Faktur Pajak" description="Faktur pajak transaksi sales">
            <x-button onclick="document.getElementById('import_modal').showModal()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Import
            </x-button>
            <x-button variant="destructive" onclick="document.getElementById('clear_modal').showModal(); if (window.updateClearPreview) window.updateClearPreview();">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
                Clear Data
            </x-button>
        </x-page-header>
    </x-slot>

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif

    @if ($payload->isEmpty())
        <x-alert type="info" class="mb-4">
            Belum ada data Faktur Pajak. Klik <strong>Import</strong> lalu upload file CSV dari e-Faktur (delimiter koma).
        </x-alert>
    @endif

    {{-- Tab: Data | Double (reference ganda) --}}
    <div class="mb-4 flex flex-wrap items-center gap-2 border-b border-border">
        <button type="button" id="tab_btn_data" data-tab="data"
                class="fp-tab-btn -mb-px border-b-2 px-4 py-2 text-sm font-medium">
            Data
        </button>
        <button type="button" id="tab_btn_double" data-tab="double"
                class="fp-tab-btn -mb-px inline-flex items-center gap-2 border-b-2 px-4 py-2 text-sm font-medium">
            Double
            <span class="inline-flex min-w-[1.5rem] justify-center rounded-full px-1.5 py-0.5 text-xs font-semibold {{ $doubleCount > 0 ? 'bg-destructive text-white' : 'bg-muted text-muted-foreground' }}">{{ $doubleCount }}</span>
        </button>
    </div>

    <div id="tab_panel_data">
    {{-- Filter bar: Status / Nama / Bulan / Tahun --}}
    <div class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-border bg-card p-3">
        <div class="w-52">
            <label for="f_status" class="mb-1 block text-xs font-medium text-muted-foreground">Status</label>
            <select id="f_status" multiple
                    class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
            </select>
        </div>
        <div class="w-44">
            <label for="f_balance" class="mb-1 block text-xs font-medium text-muted-foreground">Balance</label>
            <select id="f_balance" multiple
                    class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
            </select>
        </div>
        <div class="w-40">
            <label for="f_unique" class="mb-1 block text-xs font-medium text-muted-foreground">Unique</label>
            <select id="f_unique" multiple
                    class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
            </select>
        </div>
        <div class="w-64">
            <label for="f_nama" class="mb-1 block text-xs font-medium text-muted-foreground">Nama</label>
            <select id="f_nama" multiple
                    class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
            </select>
        </div>
        <div class="w-40">
            <label for="f_bulan" class="mb-1 block text-xs font-medium text-muted-foreground">Bulan</label>
            <select id="f_bulan" multiple
                    class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
            </select>
        </div>
        <div class="w-28">
            <label for="f_tahun" class="mb-1 block text-xs font-medium text-muted-foreground">Tahun</label>
            <select id="f_tahun" multiple
                    class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
            </select>
        </div>
        <div class="w-40">
            <label for="f_tgl_dari" class="mb-1 block text-xs font-medium text-muted-foreground">Tanggal Dari</label>
            <input type="date" id="f_tgl_dari"
                   class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
        </div>
        <div class="w-40">
            <label for="f_tgl_sampai" class="mb-1 block text-xs font-medium text-muted-foreground">Tanggal Sampai</label>
            <input type="date" id="f_tgl_sampai"
                   class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
        </div>
        <div>
            <span class="mb-1 block text-xs invisible select-none" aria-hidden="true">Reset</span>
            <button type="button" id="f_reset"
                    class="min-h-9 w-full rounded-md border border-border bg-background px-3 text-sm text-muted-foreground hover:bg-accent hover:text-foreground">
                Reset
            </button>
        </div>
    </div>

    <x-card>
        <div class="table-container w-full overflow-x-auto overflow-y-hidden">
            <table id="faktur-pajak-table" class="w-full min-w-[1800px] caption-bottom text-sm whitespace-nowrap">
                <thead class="border-b border-border">
                    <tr>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Status</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Balance</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Unique</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Buyer Tin</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Display Name</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tax Invoice Code</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tax Invoice Number</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tax Invoice Date</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tax Invoice Period</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tax Invoice Year</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tax Invoice Status</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">E Sign Status</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Selling Price</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Other Tax Base</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Vat</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Signer</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Reference</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Reported By Seller</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Reported By Vat Collector</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- Baris dirender DataTables dari FP_DATA (deferRender) --}}
                </tbody>
            </table>
        </div>
    </x-card>
    </div>

    <div id="tab_panel_double" class="hidden">
        @if(empty($doubles))
            <x-alert type="info">Tidak ada reference double. Semua reference unik.</x-alert>
        @else
            <x-card>
                <div class="border-b border-border px-4 py-3 text-xs text-muted-foreground">
                    Reference yang dipakai oleh lebih dari satu Faktur Pajak (nomor FP berbeda).
                    Klik 2x pada reference untuk mengubahnya, lalu muat ulang halaman.
                </div>
                <div class="table-container w-full overflow-x-auto overflow-y-hidden">
                    <table id="double-table" class="w-full min-w-[1300px] caption-bottom text-sm whitespace-nowrap">
                        <thead class="border-b border-border">
                            <tr>
                                <th class="h-10 px-2 text-left font-medium text-muted-foreground">Reference</th>
                                <th class="h-10 px-2 text-left font-medium text-muted-foreground">No. Faktur Pajak</th>
                                <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tanggal</th>
                                <th class="h-10 px-2 text-left font-medium text-muted-foreground">Periode</th>
                                <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tahun</th>
                                <th class="h-10 px-2 text-left font-medium text-muted-foreground">Nama</th>
                                <th class="h-10 px-2 text-left font-medium text-muted-foreground">Buyer Tin</th>
                                <th class="h-10 px-2 text-right font-medium text-muted-foreground">DPP</th>
                                <th class="h-10 px-2 text-right font-medium text-muted-foreground">PPN</th>
                                <th class="h-10 px-2 text-left font-medium text-muted-foreground">Status FP</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($doubles as $group)
                                @php
                                    $rowspan = count($group['rows']);
                                    $badgeClass = $group['differs']
                                        ? 'bg-destructive text-white'
                                        : 'bg-warning/15 text-warning ring-1 ring-warning/40';
                                    $badgeLabel = $group['differs'] ? 'Perlu dicek' : 'Kemungkinan pengganti';
                                @endphp
                                @foreach($group['rows'] as $i => $row)
                                    <tr class="border-t border-border align-top">
                                        @if($i === 0)
                                            <td rowspan="{{ $rowspan }}" class="px-2 py-2 align-top">
                                                <span class="reference-cell cursor-pointer select-none font-semibold text-foreground decoration-dotted underline-offset-2 hover:underline"
                                                      data-id="{{ $row['id'] }}" data-ref="{{ $row['reference'] }}"
                                                      title="Klik 2x untuk edit reference">{{ $group['reference'] }}</span>
                                                <div class="mt-1 text-xs text-muted-foreground">{{ $group['count'] }} baris</div>
                                                <div class="mt-1">
                                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $badgeClass }}">{{ $badgeLabel }}</span>
                                                </div>
                                                <div class="mt-2 text-xs text-muted-foreground">
                                                    DPP Rp {{ number_format($group['total_dpp'], 0, ',', '.') }}<br>
                                                    PPN Rp {{ number_format($group['total_ppn'], 0, ',', '.') }}
                                                </div>
                                                <button type="button"
                                                        class="btn-open-data mt-2 inline-flex items-center rounded-md border border-border bg-background px-2 py-1 text-[11px] font-medium text-foreground hover:bg-accent"
                                                        data-ref="{{ $group['reference'] }}">
                                                    Buka di tab Data
                                                </button>
                                            </td>
                                        @endif
                                        <td class="px-2 py-2 font-medium text-foreground">{{ $row['tax_invoice_number'] ?: 'Belum terbit' }}</td>
                                        <td class="px-2 py-2 text-muted-foreground">{{ $row['date'] ? \Illuminate\Support\Carbon::parse($row['date'])->format('d/m/Y') : '-' }}</td>
                                        <td class="px-2 py-2 text-muted-foreground">{{ $row['period'] ?: '-' }}</td>
                                        <td class="px-2 py-2 text-muted-foreground">{{ $row['tahun'] ?: '-' }}</td>
                                        <td class="px-2 py-2 text-foreground">{{ $row['display_name'] ?: '-' }}</td>
                                        <td class="px-2 py-2 text-muted-foreground">{{ $row['buyer_tin'] ?: '-' }}</td>
                                        <td class="px-2 py-2 text-right text-foreground">Rp {{ number_format($row['selling_price'], 0, ',', '.') }}</td>
                                        <td class="px-2 py-2 text-right text-foreground">Rp {{ number_format($row['vat'], 0, ',', '.') }}</td>
                                        <td class="px-2 py-2 text-muted-foreground">{{ $row['tax_invoice_status'] ?: '-' }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        @endif
    </div>

    {{-- Import Modal --}}
    <dialog id="import_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Import Faktur Pajak</h3>
            <p class="py-2 text-sm text-muted-foreground">Upload file <strong>CSV</strong> dari e-Faktur (delimiter koma). Data dengan nomor faktur yang sama akan di-update.</p>

            <form action="{{ route('faktur-pajak.import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="py-4">
                    <label for="file" class="block text-sm font-medium text-muted-foreground mb-2">File CSV</label>
                    <input type="file"
                           id="file"
                           name="file"
                           accept=".csv"
                           required
                           class="block w-full text-sm text-muted-foreground file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary file:text-primary-foreground hover:file:bg-primary/90 cursor-pointer" />
                    @error('file')
                        <p class="mt-2 text-sm text-destructive">{{ $message }}</p>
                    @enderror
                </div>
                <div class="modal-action">
                    <button type="submit" class="btn btn-primary">Upload & Import</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('import_modal').close()">Batal</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    {{-- Clear Data Modal: hapus per periode (bulan) atau rentang tanggal --}}
    <dialog id="clear_modal" class="modal">
        <div class="modal-box max-w-lg">
            <h3 class="font-bold text-lg text-foreground">Hapus Data Faktur Pajak</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Pilih periode yang ingin dihapus. Data yang sudah dihapus tidak bisa dikembalikan
                kecuali di-import ulang dari CSV e-Faktur.
            </p>

            <form id="clear_form" action="{{ route('faktur-pajak.clear') }}" method="POST" class="space-y-4">
                @csrf
                @method('DELETE')

                <div class="flex flex-wrap items-center gap-4 text-sm text-foreground">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="mode" value="bulan" class="radio radio-sm" checked>
                        <span>Per Bulan <span class="text-xs text-muted-foreground">(periode FP)</span></span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="mode" value="tanggal" class="radio radio-sm">
                        <span>Per Tanggal <span class="text-xs text-muted-foreground">(tanggal FP)</span></span>
                    </label>
                </div>

                <div id="clear_mode_bulan" class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="clear_bulan" class="mb-1 block text-xs font-medium text-muted-foreground">Bulan</label>
                        <select id="clear_bulan" name="bulan"
                                class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
                            @foreach ($bulanNames as $num => $nama)
                                <option value="{{ $num }}" @selected((int) $defaultBulan === (int) $num)>{{ $nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="clear_tahun" class="mb-1 block text-xs font-medium text-muted-foreground">Tahun</label>
                        <select id="clear_tahun" name="tahun"
                                class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
                            @foreach ($tahunOptions as $th)
                                <option value="{{ $th }}" @selected((string) $defaultTahun === (string) $th)>{{ $th }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div id="clear_mode_tanggal" class="grid grid-cols-2 gap-3" style="display: none;">
                    <div>
                        <label for="clear_dari" class="mb-1 block text-xs font-medium text-muted-foreground">Tanggal Dari</label>
                        <input type="date" id="clear_dari" name="dari" value="{{ $defaultDari }}"
                               class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
                    </div>
                    <div>
                        <label for="clear_sampai" class="mb-1 block text-xs font-medium text-muted-foreground">Tanggal Sampai</label>
                        <input type="date" id="clear_sampai" name="sampai" value="{{ $defaultSampai }}"
                               class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
                    </div>
                </div>

                <div class="rounded-md border border-border bg-background px-3 py-2">
                    <div class="text-xs text-muted-foreground">Akan dihapus</div>
                    <div id="clear_preview_count" class="text-lg font-semibold text-foreground">0 baris</div>
                    <div id="clear_preview_dpp" class="text-xs text-muted-foreground">Total DPP: Rp 0</div>
                </div>

                <div class="modal-action">
                    <button type="submit" id="clear_submit" class="btn btn-error" disabled>Ya, Hapus</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('clear_modal').close()">Batal</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    {{-- Edit Reference Modal (klik 2x pada kolom Reference) --}}
    <dialog id="edit_ref_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Edit Reference</h3>
            <p class="py-2 text-sm text-muted-foreground">Ubah nilai reference (mis. hapus suffix tambahan customer). Maks. 50 karakter.</p>
            <div class="py-2">
                <label for="edit_ref_value" class="block text-sm font-medium text-muted-foreground mb-2">Reference</label>
                <input type="text" id="edit_ref_value" maxlength="50"
                       placeholder="DMXB26090411"
                       class="block w-full rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
            </div>
            <div class="modal-action">
                <button type="button" id="edit_ref_save" class="btn btn-primary">Simpan</button>
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('edit_ref_modal').close()">Batal</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    {{-- Toast feedback --}}
    <div id="fp_toast" class="fixed right-4 bottom-4 z-[200] hidden rounded-lg px-4 py-2 text-sm font-medium text-white shadow-xl"></div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var FP_DATA = @json($payload);

            function escapeHtml(str) {
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function formatRp(value) {
                var n = Number(value || 0);
                return 'Rp ' + n.toLocaleString('id-ID', { maximumFractionDigits: 0 });
            }

            function boolCell(v) {
                if (v === null || v === undefined) return '-';
                return v ? 'TRUE' : 'FALSE';
            }

            var table = $('#faktur-pajak-table').DataTable({
                data: FP_DATA,
                deferRender: true,
                pageLength: 25,
                order: [],
                columns: [
                    { data: 'status', orderable: false, searchable: false, className: 'px-2 py-1.5',
                        render: function (v, type) {
                            if (type !== 'display') return v || '';
                            var match = v === 'match';
                            return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold text-white '
                                + (match ? 'bg-green-800' : 'bg-red-800') + '">'
                                + (match ? 'Match' : 'Unmatch') + '</span>';
                        } },
                    { data: 'balance', orderable: false, searchable: false, className: 'px-2 py-1.5',
                        render: function (v, type) {
                            if (type !== 'display') return (v === null || v === undefined) ? '' : String(v);
                            if (v === null || v === undefined) return '-';
                            return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold text-white '
                                + (v ? 'bg-green-800' : 'bg-red-800') + '">'
                                + (v ? 'Balance' : 'Tidak Balance') + '</span>';
                        } },
                    { data: 'is_unique', orderable: false, searchable: false, className: 'px-2 py-1.5',
                        render: function (v, type) {
                            if (type !== 'display') return v ? '1' : '0';
                            return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold text-white '
                                + (v ? 'bg-green-800' : 'bg-red-800') + '">'
                                + (v ? 'Unique' : 'Double') + '</span>';
                        } },
                    { data: 'buyer_tin', className: 'px-2 py-1.5 text-muted-foreground',
                        render: function (v, type) { if (type !== 'display') return v || ''; return v ? escapeHtml(v) : '-'; } },
                    { data: 'display_name', className: 'px-2 py-1.5 text-foreground',
                        render: function (v, type) { if (type !== 'display') return v || ''; return v ? escapeHtml(v) : '-'; } },
                    { data: 'tax_invoice_code', className: 'px-2 py-1.5 max-w-[280px] truncate text-foreground',
                        render: function (v, type) { v = v || ''; if (type !== 'display') return v; return v === '' ? '-' : '<span title="' + escapeHtml(v) + '">' + escapeHtml(v) + '</span>'; } },
                    { data: 'tax_invoice_number', className: 'px-2 py-1.5 font-medium text-foreground',
                        render: function (v, type) {
                            if (type !== 'display') return v || '';
                            if (v) return escapeHtml(v);
                            return '<span class="inline-flex items-center rounded-full bg-warning/10 px-2 py-0.5 text-xs font-semibold text-warning ring-1 ring-warning/40">Belum terbit</span>';
                        } },
                    { data: 'date', className: 'px-2 py-1.5 text-muted-foreground',
                        render: function (v, type) {
                            if (type !== 'display') return v || '';
                            if (!v) return '-';
                            var p = String(v).split('-');
                            return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : escapeHtml(v);
                        } },
                    { data: 'period', className: 'px-2 py-1.5 text-muted-foreground',
                        render: function (v, type) { if (type !== 'display') return v || ''; return v ? escapeHtml(v) : '-'; } },
                    { data: 'tahun', className: 'px-2 py-1.5 text-muted-foreground',
                        render: function (v, type) { if (type !== 'display') return v || ''; return v ? escapeHtml(v) : '-'; } },
                    { data: 'tax_invoice_status', className: 'px-2 py-1.5 text-foreground',
                        render: function (v, type) { if (type !== 'display') return v || ''; return v ? escapeHtml(v) : '-'; } },
                    { data: 'e_sign_status', className: 'px-2 py-1.5 text-foreground',
                        render: function (v, type) { if (type !== 'display') return v || ''; return v ? escapeHtml(v) : '-'; } },
                    { data: 'selling_price', className: 'px-2 py-1.5 text-right text-foreground',
                        render: function (v, type) { if (type !== 'display') return v; return formatRp(v); } },
                    { data: 'other_tax_base', className: 'px-2 py-1.5 text-right text-foreground',
                        render: function (v, type) { if (type !== 'display') return v; return formatRp(v); } },
                    { data: 'vat', className: 'px-2 py-1.5 text-right text-foreground',
                        render: function (v, type) { if (type !== 'display') return v; return formatRp(v); } },
                    { data: 'signer', className: 'px-2 py-1.5 text-foreground',
                        render: function (v, type) { if (type !== 'display') return v || ''; return v ? escapeHtml(v) : '-'; } },
                    { data: 'reference', className: 'px-2 py-1.5 text-foreground',
                        render: function (v, type, row) {
                            if (type !== 'display') return v || '';
                            var label = v ? escapeHtml(v) : '-';
                            return '<span class="reference-cell cursor-pointer select-none decoration-dotted underline-offset-2 hover:underline" '
                                + 'data-id="' + row.id + '" title="Klik 2x untuk edit reference">' + label + '</span>';
                        } },
                    { data: 'reported_by_seller', className: 'px-2 py-1.5 text-muted-foreground',
                        render: function (v, type) { if (type !== 'display') return v; return boolCell(v); } },
                    { data: 'reported_by_vat_collector', className: 'px-2 py-1.5 text-muted-foreground',
                        render: function (v, type) { if (type !== 'display') return v; return boolCell(v); } }
                ],
                layout: {
                    topStart: 'search',
                    topEnd: 'pageLength',
                    bottomStart: 'info',
                    bottomEnd: 'paging'
                },
                language: {
                    search: 'Cari:',
                    lengthMenu: 'Tampilkan _MENU_ data',
                    info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                    infoEmpty: 'Tidak ada data',
                    infoFiltered: '(disaring dari _MAX_ total data)',
                    paginate: {
                        first: 'Pertama',
                        last: 'Terakhir',
                        next: 'Selanjutnya',
                        previous: 'Sebelumnya'
                    }
                }
            });

            // ==== Tab: Data | Double ====
            var ACTIVE_TAB = @json($activeTab);
            var tabBtns = document.querySelectorAll('.fp-tab-btn');
            var panelData = document.getElementById('tab_panel_data');
            var panelDouble = document.getElementById('tab_panel_double');

            function setTab(name, updateUrl) {
                var isDouble = name === 'double';
                panelData.classList.toggle('hidden', isDouble);
                panelDouble.classList.toggle('hidden', !isDouble);
                tabBtns.forEach(function (btn) {
                    var active = btn.getAttribute('data-tab') === name;
                    btn.classList.toggle('border-primary', active);
                    btn.classList.toggle('text-foreground', active);
                    btn.classList.toggle('border-transparent', !active);
                    btn.classList.toggle('text-muted-foreground', !active);
                });
                if (updateUrl && window.history && window.history.replaceState) {
                    var url = new URL(window.location.href);
                    if (isDouble) url.searchParams.set('tab', 'double');
                    else url.searchParams.delete('tab');
                    window.history.replaceState(null, '', url.toString());
                }
            }

            tabBtns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    setTab(btn.getAttribute('data-tab'), true);
                });
            });

            setTab(ACTIVE_TAB === 'double' ? 'double' : 'data', false);

            // Tombol "Buka di tab Data": filter Unique=Double + cari reference.
            document.querySelectorAll('.btn-open-data').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var ref = btn.getAttribute('data-ref') || '';
                    setTab('data', true);
                    $('#f_unique').val(['false']).trigger('change');
                    table.search(ref).draw();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                });
            });

            function uniqueAttr(key) {
                var seen = {};
                FP_DATA.forEach(function (r) {
                    var v = r[key] || '';
                    if (v) seen[v] = true;
                });
                return Object.keys(seen).sort(function (a, b) {
                    return a.toLowerCase().localeCompare(b.toLowerCase());
                });
            }

            function fillSelect(id, values, labelFn) {
                var sel = document.getElementById(id);
                sel.innerHTML = '';
                values.forEach(function(v) {
                    var o = document.createElement('option');
                    o.value = v;
                    o.textContent = labelFn ? labelFn(v) : v;
                    sel.appendChild(o);
                });
            }

            fillSelect('f_status', uniqueAttr('status'), function(v) {
                return v === 'match' ? 'Match' : v === 'unmatch' ? 'Unmatch' : v;
            });
            fillSelect('f_balance', ['true', 'false', 'null'], function(v) {
                return v === 'true' ? 'Balance' : v === 'false' ? 'Tidak Balance' : '–';
            });
            fillSelect('f_unique', ['true', 'false'], function(v) {
                return v === 'true' ? 'Unique' : 'Double';
            });
            fillSelect('f_nama', uniqueAttr('display_name'));
            fillSelect('f_bulan', uniqueAttr('period'));
            fillSelect('f_tahun', uniqueAttr('tahun'));

            var MAX_SEL = { f_bulan: 12, f_tahun: 4 };
            ['f_status', 'f_balance', 'f_unique', 'f_nama', 'f_bulan', 'f_tahun'].forEach(function(id) {
                $('#' + id).select2({
                    width: '100%',
                    placeholder: 'Semua',
                    minimumResultsForSearch: 0,
                    maximumSelectionLength: MAX_SEL[id] || 0
                });
            });

            $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
                if (settings.nTable.id !== 'faktur-pajak-table') return true;
                var row = table.row(dataIndex).data();
                if (!row) return true;
                var s = $('#f_status').val() || [];
                var bal = $('#f_balance').val() || [];
                var uni = $('#f_unique').val() || [];
                var n = $('#f_nama').val() || [];
                var b = $('#f_bulan').val() || [];
                var t = $('#f_tahun').val() || [];
                var d1 = $('#f_tgl_dari').val() || '';
                var d2 = $('#f_tgl_sampai').val() || '';
                if (s.length && s.indexOf(row.status || '') === -1) return false;
                if (bal.length && bal.indexOf(String(row.balance)) === -1) return false;
                if (uni.length && uni.indexOf(String(row.is_unique)) === -1) return false;
                if (b.length && b.indexOf(row.period || '') === -1) return false;
                if (t.length && t.indexOf(row.tahun || '') === -1) return false;
                if (n.length && n.indexOf(row.display_name || '') === -1) return false;
                var d = row.date || '';
                if (d1 && (!d || d < d1)) return false;
                if (d2 && (!d || d > d2)) return false;
                return true;
            });

            $('#f_status, #f_balance, #f_unique, #f_nama, #f_bulan, #f_tahun').on('change', function() {
                table.draw();
            });

            $('#f_tgl_dari, #f_tgl_sampai').on('change', function() {
                if ($('#f_tgl_dari').val() || $('#f_tgl_sampai').val()) {
                    // Tanggal menimpa bulan/tahun — kosongkan lalu draw via handler change
                    $('#f_bulan, #f_tahun').val([]).trigger('change');
                    return;
                }
                table.draw();
            });

            $('#f_reset').on('click', function() {
                $('#f_status, #f_balance, #f_unique, #f_nama, #f_bulan, #f_tahun').val([]).trigger('change');
                $('#f_tgl_dari, #f_tgl_sampai').val('');
            });

            // ==== Edit reference via klik 2x ====
            var EDIT_REF_URL = @json(route('faktur-pajak.reference'));
            var EDIT_REF_CSRF = @json(csrf_token());
            var editRefId = null;
            var fpToastTimer = null;

            function showFpToast(message, ok) {
                var t = document.getElementById('fp_toast');
                t.textContent = message;
                t.className = 'fixed right-4 bottom-4 z-[200] rounded-lg px-4 py-2 text-sm font-medium text-white shadow-xl '
                    + (ok ? 'bg-success' : 'bg-destructive');
                t.classList.remove('hidden');
                if (fpToastTimer) clearTimeout(fpToastTimer);
                fpToastTimer = setTimeout(function () { t.classList.add('hidden'); }, 2500);
            }

            $('#faktur-pajak-table, #double-table').on('dblclick', '.reference-cell', function () {
                var id = Number(this.getAttribute('data-id'));
                var row = null;
                for (var i = 0; i < FP_DATA.length; i++) {
                    if (FP_DATA[i].id === id) { row = FP_DATA[i]; break; }
                }
                if (!row) return;
                editRefId = id;
                var input = document.getElementById('edit_ref_value');
                input.value = row.reference || '';
                document.getElementById('edit_ref_modal').showModal();
                input.focus();
                input.select();
            });

            document.getElementById('edit_ref_save').addEventListener('click', function () {
                if (editRefId === null) return;
                var value = document.getElementById('edit_ref_value').value;
                fetch(EDIT_REF_URL, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': EDIT_REF_CSRF
                    },
                    body: JSON.stringify({ id: editRefId, reference: value })
                })
                    .then(function (res) {
                        if (!res.ok) throw new Error('HTTP ' + res.status);
                        return res.json();
                    })
                    .then(function () {
                        document.getElementById('edit_ref_modal').close();
                        showFpToast('Tersimpan — memuat ulang...', true);
                        setTimeout(function () { window.location.reload(); }, 600);
                    })
                    .catch(function () {
                        showFpToast('Gagal menyimpan', false);
                    });
            });

            // ==== Clear Data: pilih periode + preview instan ====
            var CLEAR_BULAN = @json($bulanNames);
            var clearForm = document.getElementById('clear_form');
            var clearSubmit = document.getElementById('clear_submit');

            function clearMode() {
                var el = clearForm.querySelector('input[name="mode"]:checked');
                return el ? el.value : 'bulan';
            }

            window.updateClearPreview = function () {
                if (!clearForm) return;

                var mode = clearMode();
                document.getElementById('clear_mode_bulan').style.display = mode === 'bulan' ? '' : 'none';
                document.getElementById('clear_mode_tanggal').style.display = mode === 'tanggal' ? '' : 'none';

                var rows;

                if (mode === 'bulan') {
                    var nama = CLEAR_BULAN[String(document.getElementById('clear_bulan').value)] || '';
                    var tahun = String(document.getElementById('clear_tahun').value || '');
                    rows = FP_DATA.filter(function (r) {
                        return String(r.period || '') === nama && String(r.tahun || '') === tahun;
                    });
                } else {
                    var d1 = document.getElementById('clear_dari').value || '';
                    var d2 = document.getElementById('clear_sampai').value || '';

                    if (d1 && d2 && d1 > d2) {
                        document.getElementById('clear_preview_count').textContent = 'Rentang tanggal terbalik';
                        document.getElementById('clear_preview_dpp').textContent = '';
                        clearSubmit.disabled = true;
                        return;
                    }

                    rows = FP_DATA.filter(function (r) {
                        var d = r.date || '';
                        if (!d) return false;
                        if (!d1 && !d2) return false;
                        if (d1 && d < d1) return false;
                        if (d2 && d > d2) return false;
                        return true;
                    });
                }

                var dpp = rows.reduce(function (sum, r) {
                    return sum + Number(r.selling_price || 0);
                }, 0);

                document.getElementById('clear_preview_count').textContent = rows.length + ' baris';
                document.getElementById('clear_preview_dpp').textContent = 'Total DPP: ' + formatRp(dpp);
                clearSubmit.disabled = rows.length === 0;
            };

            ['clear_bulan', 'clear_tahun', 'clear_dari', 'clear_sampai'].forEach(function (id) {
                document.getElementById(id).addEventListener('change', window.updateClearPreview);
            });

            clearForm.querySelectorAll('input[name="mode"]').forEach(function (el) {
                el.addEventListener('change', window.updateClearPreview);
            });
        });
    </script>
    @endpush
</x-layouts.app>
