<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="{{ $pageTitle ?? 'Detail Sales' }}" description="{{ $pageDescription ?? 'Detail transaksi sales per invoice' }}">
            <x-button onclick="document.getElementById('import_sales_modal').showModal()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Import Detail Sales
            </x-button>
            <x-button onclick="document.getElementById('import_items_modal').showModal()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                </svg>
                Import Detail Product Sales
            </x-button>
            <x-button variant="destructive" onclick="document.getElementById('clear_modal').showModal()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
                Clear Data
            </x-button>
        </x-page-header>
    </x-slot>

    {{-- Tabs External / Internal --}}
    <div class="mb-4 flex gap-1 rounded-lg border border-border bg-card p-1 w-fit">
        <a href="{{ route($tabRoute ?? 'detail-sales.index', array_filter(['tab' => 'external', 'bulan' => request('bulan'), 'tahun' => request('tahun')], fn ($v) => $v !== null)) }}"
           class="rounded-md px-4 py-2 text-sm font-medium transition-colors {{ $tab === 'external' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            External
        </a>
        <a href="{{ route($tabRoute ?? 'detail-sales.index', array_filter(['tab' => 'internal', 'bulan' => request('bulan'), 'tahun' => request('tahun')], fn ($v) => $v !== null)) }}"
           class="rounded-md px-4 py-2 text-sm font-medium transition-colors {{ $tab === 'internal' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            Internal
        </a>
    </div>

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif

    <x-alert type="info" class="mb-4">
        Import <strong>Detail Sales</strong> untuk daftar invoice; import <strong>Detail Product Sales</strong> untuk item per invoice.
        Aksi <strong>Lihat Produk</strong> ada di menu titik-tiga pada kolom Aksi.
    </x-alert>

    {{-- Filter bar: Status / Nama / Bulan / Tahun (client-side DataTables, select2 multi) --}}
    <div class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-border bg-card p-3">
        <div class="w-52">
            <label for="f_status" class="mb-1 block text-xs font-medium text-muted-foreground">Status</label>
            <select id="f_status" multiple
                    class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
                <option value="match">Match</option>
                <option value="unmatch">Unmatch</option>
                <option value="no_pair">Tidak ada pasangan</option>
                @if($tab === 'internal')
                <option value="full_return">Full Retur</option>
                @endif
            </select>
        </div>
        @if($tab === 'external')
        <div class="w-40">
            <label for="f_faktur" class="mb-1 block text-xs font-medium text-muted-foreground">Faktur Pajak</label>
            <select id="f_faktur" multiple
                    class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
                <option value="ada">FP ada</option>
                <option value="belum">fp belum ada</option>
                <option value="gung_gung">Gung Gung</option>
            </select>
        </div>
        @endif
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
        <div>
            <span class="mb-1 block text-xs invisible select-none" aria-hidden="true">Terapkan</span>
            <button type="button" id="f_apply"
                    class="min-h-9 w-full rounded-md bg-primary px-3 text-sm font-medium text-primary-foreground hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                Terapkan
            </button>
        </div>
        <div class="ml-auto flex items-end gap-3">
            <div>
                <span class="mb-1 block text-xs invisible select-none" aria-hidden="true">Export</span>
                <span class="flex items-center gap-2">
                    <span id="export_count"
                          class="hidden min-h-9 items-center text-sm font-medium text-foreground">
                        0 data dipilih
                    </span>
                    <button type="button" id="clear_selection_btn"
                            class="hidden min-h-9 items-center rounded-md border border-border px-2 text-xs text-muted-foreground hover:bg-accent hover:text-foreground"
                            title="Batalkan semua pilihan">
                        ✕ Hapus pilihan
                    </button>
                </span>
            </div>
            <button type="button" id="refresh_match_btn" onclick="refreshAllMatchStatus(this)"
                    title="Hitung ulang status Match/Unmatch dari data lokal (tanpa cek Accurate) untuk baris yang dicentang; kalau tidak ada yang dicentang, semua baris yang tampil"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50">
                <svg id="refresh_match_icon" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                <span id="refresh_match_label">Refresh Status</span>
            </button>
            @if($tab === 'external')
            <button type="button" id="refresh_pelunasan_btn" onclick="syncPelunasanStatus(this)"
                    title="Ambil status pelunasan (Lunas/Belum Lunas) dari Accurate Online untuk bulan yang sedang tampil"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                <svg id="refresh_pelunasan_icon" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z" />
                </svg>
                <span id="refresh_pelunasan_label">Sync Pelunasan</span>
            </button>
            <button type="button" id="refresh_ext_btn" onclick="openRefreshModal()"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                Refresh Data
            </button>
            <div class="dropdown dropdown-end">
                <button type="button" id="bulk_btn" tabindex="0" disabled
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50">
                    Action
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <ul tabindex="0"
                    class="dropdown-content menu z-[90] mt-1 w-52 rounded-lg border border-border bg-card p-1 shadow-xl">
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-bulk="gung_gung">Ubah Status Fp</button></li>
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-bulk="clear">Kembalikan Status Fp</button></li>
                </ul>
            </div>
            @endif
            @if($tab === 'internal')
            <button type="button" id="check_ext_bulk_btn" onclick="openCheckExtModal()"
                    title="Cek keberadaan SO/DO/INV di Accurate Online untuk periode yang tampil, lalu perbarui kolom SO EXT/DO EXT/INV EXT"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                Cek Status SO/DO/INV
            </button>
            @endif
            @php
                $bulkSource = $tab === 'external' ? 'external' : 'internal';
            @endphp
            <div class="dropdown dropdown-end">
                <button type="button" id="bulk_create_btn" tabindex="0" disabled
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50">
                    Create Dokumen
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <ul tabindex="0"
                    class="dropdown-content menu z-[90] mt-1 w-56 rounded-lg border border-border bg-card p-1 shadow-xl">
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-bulk-create="so" data-source="{{ $bulkSource }}">Buat SO</button></li>
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-bulk-create="do" data-source="{{ $bulkSource }}">Buat DO</button></li>
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-bulk-create="inv" data-source="{{ $bulkSource }}">Buat INV</button></li>
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-bulk-create="chain" data-source="{{ $bulkSource }}">Buat SO &rarr; DO &rarr; INV</button></li>
                </ul>
            </div>
            <button type="button" id="bulk_delete_btn" disabled onclick="bulkDeleteExt()"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-destructive/40 bg-background px-3 text-sm font-medium text-destructive transition-colors hover:bg-destructive/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50">
                Hapus data Accurate
            </button>
            <div class="dropdown dropdown-end">
                <button type="button" id="export_btn" tabindex="0" disabled
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50">
                    Export Data
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <ul tabindex="0"
                    class="dropdown-content menu z-[90] mt-1 w-48 rounded-lg border border-border bg-card p-1 shadow-xl">
                    @if($tab === 'internal')
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-format="xml_external">XML External</button></li>
                    @else
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-format="xml">Export XML</button></li>
                    @endif
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-format="xml_coretax">XML Coretax</button></li>
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-format="csv">Export CSV</button></li>
                    <li><button type="button" class="flex w-full rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground" data-format="xls">Export XLS</button></li>
                </ul>
            </div>
        </div>
    </div>

    <x-card>
        {{-- Horizontally scrollable data table: card tetap di batas, scroll hanya di wrapper --}}
        <div class="table-container w-full overflow-x-auto overflow-y-hidden">
            <table id="detail-sales-table" class="w-full min-w-[1420px] caption-bottom text-sm whitespace-nowrap">
                <thead class="border-b border-border">
                    <tr>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Aksi</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">
                            <input type="checkbox" id="select_all_rows"
                                   class="h-4 w-4 rounded border-border text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50"
                                   aria-label="Pilih semua baris" />
                        </th>
                        @if($tab === 'internal')
                        @foreach(['so' => 'SO EXT', 'do' => 'DO EXT', 'inv' => 'INV EXT'] as $stage => $stageLabel)
                        <th class="px-2 pb-1 pt-2 text-left align-top font-medium text-muted-foreground">
                            <span class="block">{{ $stageLabel }}</span>
                            <select id="f_ext_{{ $stage }}"
                                    class="mt-1 w-full min-h-7 rounded-md border border-border bg-background px-1 py-0.5 text-xs font-normal text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
                                    aria-label="Filter {{ $stageLabel }}">
                                <option value="">Semua</option>
                                <option value="create">Create</option>
                                <option value="exists">data exists</option>
                            </select>
                        </th>
                        @endforeach
                        @endif
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Status</th>
                        @if($tab === 'external')
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tahap</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Faktur Pajak</th>
                        @endif
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Pelunasan</th>
                        <th class="px-2 pb-1 pt-2 text-left align-top font-medium text-muted-foreground">
                            <span class="block">Customer No.</span>
                            @if($tab === 'external')
                            <select id="f_cust_type"
                                    class="mt-1 w-full min-h-7 rounded-md border border-border bg-background px-1 py-0.5 text-xs font-normal text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
                                    aria-label="Filter Customer No.">
                                <option value="">Semua</option>
                                <option value="ktp">KTP</option>
                                <option value="npwp">NPWP</option>
                                <option value="tnpwp">TNPWP</option>
                                <option value="etc">ETC</option>
                            </select>
                            @endif
                        </th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Customer Name</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice No.</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">
                            {{ $tab === 'internal' ? 'Customer No. (External)' : 'Customer No. (Internal)' }}
                        </th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice Date</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Description</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice Invoice Amount</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Amount</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice Tax 1 Base Currency</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice Discount</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice Return Amount</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice Owing</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice Payment Amount</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Calculate Field 1</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- Baris dirender DataTables dari DS_DATA (deferRender) — DOM hanya baris aktif --}}
                </tbody>
            </table>
        </div>
        @if($detailSales->isEmpty())
            <div class="p-4 text-center text-sm text-muted-foreground border-t border-border">
                Belum ada data di tab {{ $tab }}. Menunggu import Excel.
            </div>
        @endif
    </x-card>

    {{-- Action menu fixed di body: tidak terpotong overflow-x-auto table --}}
    <div id="action_menu"
         class="hidden fixed z-[100] w-52 rounded-lg border border-border bg-card p-1 shadow-xl">
        <button type="button"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground"
                onclick="showProductsFromMenu()">
            <svg class="h-4 w-4 text-info" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
            </svg>
            Lihat Produk
        </button>
        <button type="button"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground"
                onclick="exportXmlCoretaxDocFromMenu()">
            <svg class="h-4 w-4 text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
            </svg>
            Export XML Coretax
        </button>
        @if($tab === 'external')
        <button type="button"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground"
                onclick="checkExtDocFromMenu()">
            <svg class="h-4 w-4 text-sky-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
            Cek Tahap Dokumen
        </button>
        <button type="button"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground"
                onclick="setGungGungFromMenu()">
            <svg class="h-4 w-4 text-blue-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span id="menu_fp_label">Ubah Status Fp</span>
        </button>
        <div class="my-1 border-t border-border"></div>
        <button type="button"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground"
                onclick="createExtFromExternalFromMenu('so')">
            <svg class="h-4 w-4 text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            Create SO
        </button>
        <button type="button"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground"
                onclick="createExtFromExternalFromMenu('do')">
            <svg class="h-4 w-4 text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            Create DO
        </button>
        <button type="button"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground"
                onclick="createExtFromExternalFromMenu('inv')">
            <svg class="h-4 w-4 text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            Create INV
        </button>
        @endif
        @if($tab === 'internal')
        <button type="button"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent hover:text-accent-foreground"
                onclick="exportXmlExternalDocFromMenu()">
            <svg class="h-4 w-4 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
            </svg>
            Export XML External
        </button>
        @endif
        <button type="button"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-destructive hover:bg-destructive/10"
                onclick="deleteDocChainFromMenu()">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3M4 7h16" />
            </svg>
            Hapus data Accurate (INV &rarr; DO &rarr; SO)
        </button>
    </div>

    {{-- Import Detail Sales Modal --}}
    <dialog id="import_sales_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Import Detail Sales {{ $tab === 'external' ? 'External' : 'Internal' }}</h3>
            <p class="py-2 text-sm text-muted-foreground">Upload export Accurate <strong>Sales By Customer Detail</strong> (.xls/.xlsx) — level invoice. Data masuk ke tab {{ $tab }}.</p>

            <form action="{{ route('detail-sales.import') }}" method="POST" enctype="multipart/form-data" class="js-import-form">
                @csrf
                <input type="hidden" name="source_type" value="{{ $tab }}">
                <input type="hidden" name="import_type" value="sales">
                <div class="py-4">
                    <label for="file_sales" class="block text-sm font-medium text-muted-foreground mb-2">File Excel</label>
                    <input type="file"
                           id="file_sales"
                           name="file"
                           accept=".xlsx,.xls"
                           required
                           class="block w-full text-sm text-muted-foreground file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary file:text-primary-foreground hover:file:bg-primary/90 cursor-pointer" />
                    @error('file')
                        <p class="mt-2 text-sm text-destructive">{{ $message }}</p>
                    @enderror
                </div>
                <div class="modal-action">
                    <button type="submit" class="btn btn-primary">Upload & Import</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('import_sales_modal').close()">Batal</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    {{-- Import Detail Product Sales Modal --}}
    <dialog id="import_items_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Import Detail Product Sales {{ $tab === 'external' ? 'External' : 'Internal' }}</h3>
            <p class="py-2 text-sm text-muted-foreground">Upload export Accurate <strong>Detail Sales Per Item</strong> (.xls/.xlsx) — item per invoice. Data masuk ke tab {{ $tab }}.</p>

            <form action="{{ route('detail-sales.import') }}" method="POST" enctype="multipart/form-data" class="js-import-form">
                @csrf
                <input type="hidden" name="source_type" value="{{ $tab }}">
                <input type="hidden" name="import_type" value="items">
                <div class="py-4">
                    <label for="file_items" class="block text-sm font-medium text-muted-foreground mb-2">File Excel</label>
                    <input type="file"
                           id="file_items"
                           name="file"
                           accept=".xlsx,.xls"
                           required
                           class="block w-full text-sm text-muted-foreground file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary file:text-primary-foreground hover:file:bg-primary/90 cursor-pointer" />
                    @error('file')
                        <p class="mt-2 text-sm text-destructive">{{ $message }}</p>
                    @enderror
                </div>
                <div class="modal-action">
                    <button type="submit" class="btn btn-primary">Upload & Import</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('import_items_modal').close()">Batal</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    {{-- Import progress (muncul otomatis saat form import disubmit) --}}
    <dialog id="import_progress_modal" class="modal">
        <div class="modal-box text-center">
            <span class="loading loading-spinner loading-lg text-primary"></span>
            <h3 class="mt-4 font-bold text-lg text-foreground">Mengimport data…</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Mohon tunggu, jangan tutup atau muat ulang halaman.<br>
                Proses import biasanya sekitar 5–30 detik tergantung ukuran file.
            </p>
        </div>
        <div class="modal-backdrop"></div>
    </dialog>

    {{-- Import result toast (auto-dismiss) --}}
    <div id="import_toast" class="fixed right-4 top-4 z-[200] hidden rounded-lg px-4 py-3 text-sm font-medium text-white shadow-xl"></div>

    {{-- Lihat Produk Modal (80% layar) --}}
    <dialog id="products_modal" class="modal">
        <div class="modal-box flex flex-col p-6 !w-[80vw] !max-w-[80vw] !h-[80vh] !max-h-[80vh]" style="width:80vw;max-width:80vw;height:80vh;max-height:80vh;">
            <div class="flex items-start justify-between gap-4 shrink-0">
                <div>
                    <h3 class="font-bold text-lg text-foreground">Detail Produk</h3>
                    <p class="py-1 text-sm text-muted-foreground">
                        Invoice: <strong id="products_doc">-</strong>
                        <span id="products_count" class="ml-2"></span>
                    </p>
                </div>
                <button type="button" class="btn btn-sm btn-ghost" onclick="document.getElementById('products_modal').close()">✕</button>
            </div>

            <div class="flex-1 overflow-auto border border-border rounded-lg mt-2 min-h-0">
                <table class="w-full text-sm whitespace-nowrap">
                    <thead class="border-b border-border bg-muted/50 sticky top-0 z-10">
                        <tr>
                            <th class="px-3 py-2 text-left font-medium text-muted-foreground">Item No.</th>
                            <th class="px-3 py-2 text-left font-medium text-muted-foreground">Description</th>
                            <th class="px-3 py-2 text-right font-medium text-muted-foreground">Unit Price</th>
                            <th class="px-3 py-2 text-right font-medium text-muted-foreground">Qty</th>
                            <th class="px-3 py-2 text-left font-medium text-muted-foreground">Unit</th>
                            <th class="px-3 py-2 text-right font-medium text-muted-foreground">Amount</th>
                            <th class="px-3 py-2 text-right font-medium text-muted-foreground">Discount</th>
                        </tr>
                    </thead>
                    <tbody id="products_body">
                        <tr>
                            <td colspan="7" class="px-3 py-6 text-center text-muted-foreground">Memuat data...</td>
                        </tr>
                    </tbody>
                    <tfoot id="products_foot" class="hidden border-t-2 border-border bg-muted/40 sticky bottom-0">
                        <tr>
                            <td colspan="5" class="px-3 py-2 text-right font-semibold text-foreground">Total</td>
                            <td id="products_total_amount" class="px-3 py-2 text-right font-bold text-foreground">Rp 0</td>
                            <td id="products_total_discount" class="px-3 py-2 text-right font-bold text-foreground">Rp 0</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="flex items-center justify-between shrink-0 pt-3">
                <div id="products_summary" class="text-sm text-muted-foreground"></div>
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('products_modal').close()">Tutup</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    {{-- Clear Data Modal: Hapus Periode + Hapus Seluruh Tab --}}
    @php
        $clearBulanNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $defaultBulan = $filterBulan[0] ?? (int) now()->month;
        $defaultTahun = $filterTahun[0] ?? (int) now()->year;
        $clearBulanOpts = collect($availableBulan)->isEmpty() ? range(1, 12) : $availableBulan->all();
        if (! in_array($defaultBulan, $clearBulanOpts, true)) {
            $clearBulanOpts[] = $defaultBulan;
            sort($clearBulanOpts);
        }
        $clearTahunOpts = collect($availableTahun)->isEmpty() ? [now()->year] : $availableTahun->all();
        if (! in_array($defaultTahun, $clearTahunOpts, true)) {
            $clearTahunOpts[] = $defaultTahun;
            sort($clearTahunOpts);
        }
    @endphp
    <dialog id="clear_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Hapus Data Detail Sales</h3>

            {{-- Bagian 1: Hapus Periode --}}
            <div class="py-3">
                <p class="text-sm font-semibold text-foreground">Hapus Periode</p>
                <p class="py-1 text-sm text-muted-foreground">
                    Hapus invoice <strong>dan item</strong> tab <strong>{{ $tab }}</strong> pada bulan–tahun terpilih saja.
                    Data bulan lain di tab ini tidak terpengaruh.
                </p>
                <form action="{{ route('detail-sales.clear-period') }}" method="POST" class="flex flex-wrap items-end gap-3">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="w-40">
                        <label for="clear_bulan" class="mb-1 block text-xs font-medium text-muted-foreground">Bulan</label>
                        <select id="clear_bulan" name="bulan"
                                class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
                            @foreach ($clearBulanOpts as $b)
                            <option value="{{ $b }}" @selected((int) $b === (int) $defaultBulan)>{{ $clearBulanNames[(int) $b] ?? $b }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="w-28">
                        <label for="clear_tahun" class="mb-1 block text-xs font-medium text-muted-foreground">Tahun</label>
                        <select id="clear_tahun" name="tahun"
                                class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring">
                            @foreach ($clearTahunOpts as $t)
                            <option value="{{ $t }}" @selected((int) $t === (int) $defaultTahun)>{{ $t }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <span class="mb-1 block text-xs invisible select-none" aria-hidden="true">Hapus</span>
                        <button type="submit" class="btn btn-error" id="clear_period_submit">Ya, Hapus Periode</button>
                    </div>
                </form>
            </div>

            <div class="my-2 border-t border-border"></div>

            {{-- Bagian 2: Hapus Seluruh Tab --}}
            <div class="py-2">
                <p class="text-sm font-semibold text-destructive">Hapus Seluruh Tab (semua periode!)</p>
                <p class="py-1 text-sm text-muted-foreground">
                    Semua data <strong>invoice</strong> dan <strong>item</strong> di tab <strong>{{ $tab }}</strong>
                    ({{ number_format($totalAll) }} invoice — seluruh tab, bukan hanya yang tampil) akan dihapus permanen.
                    Data di tab lain tidak terpengaruh.
                </p>
                <form action="{{ route('detail-sales.clear') }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <button type="submit" class="btn btn-error btn-outline">Ya, Hapus Seluruh Tab {{ $tab }}</button>
                </form>
            </div>

            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('clear_modal').close()">Tutup</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    <dialog id="ext_result_modal" class="modal">
        <div class="modal-box max-w-lg">
            <h3 id="ext_result_title" class="text-lg font-bold">Hasil</h3>
            <div id="ext_result_body" class="py-3 text-sm"></div>
            <div class="modal-action">
                <button type="button" class="btn btn-primary" onclick="closeExtResult()">Tutup</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    <dialog id="refresh_modal" class="modal">
        <div class="modal-box max-w-md">
            <h3 class="text-lg font-bold text-foreground">Refresh Data dari Accurate</h3>
            <p class="py-1 text-sm text-muted-foreground">
                Tarik dokumen <strong>SO</strong>, <strong>DO</strong>, dan <strong>Invoice</strong> pada periode ini.
                Dokumen yang sudah tercatat akan dilewati.
            </p>
            <div class="grid grid-cols-2 gap-3 py-2">
                <div>
                    <label for="refresh_from" class="mb-1 block text-xs font-medium text-muted-foreground">Dari Tanggal</label>
                    <input type="date" id="refresh_from"
                           class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
                </div>
                <div>
                    <label for="refresh_to" class="mb-1 block text-xs font-medium text-muted-foreground">Sampai Tanggal</label>
                    <input type="date" id="refresh_to"
                           class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
                </div>
            </div>
            <p id="refresh_error" class="text-sm text-destructive"></p>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('refresh_modal').close()">Batal</button>
                <button type="button" id="refresh_submit" class="btn btn-primary" onclick="startRefreshExternal()">Tarik dari Accurate</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    <dialog id="check_ext_modal" class="modal">
        <div class="modal-box max-w-md">
            <h3 class="text-lg font-bold text-foreground">Cek Status SO/DO/INV</h3>
            <p class="py-1 text-sm text-muted-foreground">
                Membaca daftar <strong>SO</strong>, <strong>DO</strong>, dan <strong>Invoice</strong> dari Accurate
                untuk periode ini, lalu memperbarui kolom <strong>SO EXT</strong> / <strong>DO EXT</strong> /
                <strong>INV EXT</strong>. Tidak membuat atau menghapus dokumen.
            </p>
            <div class="grid grid-cols-2 gap-3 py-2">
                <div>
                    <label for="check_ext_from" class="mb-1 block text-xs font-medium text-muted-foreground">Dari Tanggal</label>
                    <input type="date" id="check_ext_from"
                           class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
                </div>
                <div>
                    <label for="check_ext_to" class="mb-1 block text-xs font-medium text-muted-foreground">Sampai Tanggal</label>
                    <input type="date" id="check_ext_to"
                           class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
                </div>
            </div>
            <p class="text-xs text-tertiary">
                Invoice dengan nomor berbeda (mis. SI.2026.10.xxxx) belum terdeteksi di sini — gunakan ikon cek per baris.
            </p>
            <p id="check_ext_error" class="text-sm text-destructive"></p>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('check_ext_modal').close()">Batal</button>
                <button type="button" id="check_ext_submit" class="btn btn-primary" onclick="startCheckExtBulk()">Mulai Cek</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    <dialog id="match_check_modal" class="modal">
        <div class="modal-box max-w-sm">
            <h3 class="text-lg font-bold text-foreground">Cek Dokumen</h3>
            <p class="py-1 text-sm text-muted-foreground">
                Nomor invoice: <span id="match_check_doc" class="font-medium text-foreground"></span>
            </p>
            <ul class="mb-2 space-y-1 text-sm text-muted-foreground">
                <li><strong class="text-foreground">Cek Match saja</strong> — cepat, memakai data lokal.</li>
                <li><strong class="text-foreground">Cek + Accurate</strong> — mengecek SO/DO/INV ke Accurate (±3 request, lebih lambat).</li>
            </ul>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="closeMatchCheckModal()">Batal</button>
                <button type="button" id="match_check_local" class="btn btn-outline" onclick="runMatchCheck('local')">Cek Match saja</button>
                <button type="button" id="match_check_accurate" class="btn btn-primary" onclick="runMatchCheck('accurate')">Cek + Accurate</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    <dialog id="bulk_progress_modal" class="modal">
        <div class="modal-box max-w-xl">
            <h3 id="bulk_progress_title" class="text-lg font-bold text-foreground">Bulk Create Dokumen</h3>
            <p id="bulk_progress_text" class="py-1 text-sm text-muted-foreground">Menyiapkan...</p>
            <div id="bulk_progress_wrap" class="mb-2 h-2 w-full overflow-hidden rounded-full bg-muted" hidden>
                <div id="bulk_progress_bar" class="h-full w-0 rounded-full bg-primary transition-all duration-300"></div>
            </div>
            <div id="bulk_progress_list" class="max-h-72 space-y-1 overflow-y-auto rounded-lg border border-border p-2 text-sm"></div>
            <div class="modal-action">
                <button type="button" id="bulk_progress_stop" class="btn btn-error btn-outline" hidden onclick="cancelBulkCreate()">Stop</button>
                <button type="button" id="bulk_progress_close" class="btn btn-primary" disabled onclick="closeBulkModal()">Selesai</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    <dialog id="confirm_modal" class="modal">
        <div class="modal-box max-w-md">
            <h3 id="confirm_title" class="text-lg font-bold text-foreground">Konfirmasi</h3>
            <p id="confirm_message" class="whitespace-pre-line py-2 text-sm text-muted-foreground"></p>
            <div class="modal-action">
                <button type="button" id="confirm_cancel" class="btn btn-ghost" onclick="closeConfirmModal()">Batal</button>
                <button type="button" id="confirm_ok" class="btn btn-primary" onclick="acceptConfirmModal()">Ya, Lanjutkan</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    <dialog id="import_warning_modal" class="modal">
        <div class="modal-box max-w-lg">
            <h3 class="text-lg font-bold text-foreground">Peringatan Tanggal Import</h3>
            <p class="whitespace-pre-line py-2 text-sm text-muted-foreground">{{ session('import_warning') }}</p>
            <p class="pb-2 text-xs text-tertiary">
                Tanggal yang jauh di depan biasanya berarti tanggal dan bulan tertukar di file export
                (mis. 12/10/2026 dibaca 10 Desember 2026, padahal maksudnya 12 Oktober 2026).
            </p>
            <div class="modal-action">
                <button type="button" class="btn btn-primary" onclick="document.getElementById('import_warning_modal').close()">Mengerti</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    <dialog id="create_unit_modal" class="modal">
        <div class="modal-box max-w-md">
            <h3 class="text-lg font-bold text-foreground">Tambah Satuan ke Master Item</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Aplikasi akan menambahkan satuan <strong id="cu_unit">-</strong> ke item
                <strong id="cu_item_name">-</strong> (<span id="cu_item_code">-</span>) di Accurate.
            </p>
            <label for="cu_ratio" class="mb-1 block text-sm font-medium text-muted-foreground">Rasio (1 satuan ini = berapa satuan utama)</label>
            <input type="number" id="cu_ratio" min="2" step="1"
                   class="block w-full rounded-lg border border-border bg-input px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring" />
            <p class="mt-1 text-xs text-tertiary">Contoh: item "6PCS" &rarr; rasio 6 berarti 1 Crt = 6 PCS.</p>
            <p id="cu_error" class="mt-2 text-sm text-destructive"></p>
            <div class="modal-action">
                <button type="button" id="cu_submit" class="btn btn-primary" onclick="submitCreateUnit()">Simpan &amp; Buat Dokumen</button>
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('create_unit_modal').close()">Batal</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    @push('scripts')
    <script>
        (function () {
            document.querySelectorAll('.js-import-form').forEach(function (f) {
                f.addEventListener('submit', function () {
                    var dlg = document.getElementById('import_progress_modal');
                    if (dlg && !dlg.open) dlg.showModal();
                    f.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; });
                });
            });

            var toastTimer = null;
            window.importToast = function (type, msg) {
                var t = document.getElementById('import_toast');
                if (!t) return;
                t.className = 'fixed right-4 top-4 z-[200] rounded-lg px-4 py-3 text-sm font-medium text-white shadow-xl '
                    + (type === 'success' ? 'bg-success' : 'bg-destructive');
                t.textContent = msg;
                t.classList.remove('hidden');
                clearTimeout(toastTimer);
                toastTimer = setTimeout(function () { t.classList.add('hidden'); }, 8000);
            };

            @if(session('success'))
            importToast('success', @json(session('success')));
            @endif
            @if(session('error'))
            importToast('error', @json(session('error')));
            @endif

            @if(session('import_warning'))
            var warningModal = document.getElementById('import_warning_modal');
            if (warningModal && !warningModal.open) warningModal.showModal();
            @endif
        })();

        // Konfirmasi memakai modal aplikasi (bukan confirm() bawaan browser).
        var confirmCallback = null;

        function askConfirm(title, message, onConfirm, okLabel, danger) {
            var dlg = document.getElementById('confirm_modal');
            if (!dlg) {
                if (window.confirm(title + '\n\n' + message)) onConfirm();
                return;
            }

            confirmCallback = onConfirm;
            document.getElementById('confirm_title').textContent = title;
            document.getElementById('confirm_message').textContent = message;

            var ok = document.getElementById('confirm_ok');
            ok.textContent = okLabel || 'Ya, Lanjutkan';
            ok.className = 'btn ' + (danger ? 'btn-error' : 'btn-primary');
            dlg.showModal();
        }

        window.acceptConfirmModal = function () {
            var cb = confirmCallback;
            confirmCallback = null;
            var dlg = document.getElementById('confirm_modal');
            if (dlg && dlg.open) dlg.close();
            if (typeof cb === 'function') cb();
        };

        window.closeConfirmModal = function () {
            confirmCallback = null;
            var dlg = document.getElementById('confirm_modal');
            if (dlg && dlg.open) dlg.close();
        };

        (function () {
            var dlg = document.getElementById('confirm_modal');
            if (dlg) dlg.addEventListener('close', function () { confirmCallback = null; });
        })();

        function formatRp(value) {
            var n = Number(value || 0);
            return 'Rp ' + n.toLocaleString('id-ID', { maximumFractionDigits: 0 });
        }

        function showProducts(docNumber) {
            var modal = document.getElementById('products_modal');
            var body = document.getElementById('products_body');
            var foot = document.getElementById('products_foot');
            var docEl = document.getElementById('products_doc');
            var countEl = document.getElementById('products_count');
            var summaryEl = document.getElementById('products_summary');
            var totalAmountEl = document.getElementById('products_total_amount');
            var totalDiscountEl = document.getElementById('products_total_discount');

            docEl.textContent = docNumber;
            countEl.textContent = '';
            summaryEl.textContent = '';
            totalAmountEl.textContent = 'Rp 0';
            totalDiscountEl.textContent = 'Rp 0';
            foot.classList.add('hidden');
            body.innerHTML = '<tr><td colspan="7" class="px-3 py-6 text-center text-muted-foreground">Memuat data...</td></tr>';
            modal.showModal();

            var url = @json(route('detail-sales.items', ['docNumber' => '__DOC__'])).replace('__DOC__', encodeURIComponent(docNumber));
            url += (url.indexOf('?') >= 0 ? '&' : '?') + 'tab=' + @json($tab);

            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(function (res) {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then(function (data) {
                    countEl.textContent = '(' + data.count + ' item)';
                    if (!data.items || data.items.length === 0) {
                        body.innerHTML = '<tr><td colspan="7" class="px-3 py-6 text-center text-muted-foreground">Belum ada item untuk invoice ini. Import Detail Product Sales terlebih dahulu.</td></tr>';
                        return;
                    }

                    var html = '';
                    var totalAmount = 0;
                    var totalDiscount = 0;
                    var totalQty = 0;

                    data.items.forEach(function (item) {
                        var amount = Number(item.amount || 0);
                        var discount = Number(item.discount || 0);
                        var qty = Number(item.qty || 0);
                        totalAmount += amount;
                        totalDiscount += discount;
                        totalQty += qty;

                        html += '<tr class="border-b border-border">'
                            + '<td class="px-3 py-2 text-foreground">' + escapeHtml(item.item_no || '-') + '</td>'
                            + '<td class="px-3 py-2 text-foreground">' + escapeHtml(item.item_description || '-') + '</td>'
                            + '<td class="px-3 py-2 text-right text-foreground">' + formatRp(item.unit_price) + '</td>'
                            + '<td class="px-3 py-2 text-right text-foreground">' + qty.toLocaleString('id-ID') + '</td>'
                            + '<td class="px-3 py-2 text-muted-foreground">' + escapeHtml(item.unit || '-') + '</td>'
                            + '<td class="px-3 py-2 text-right text-foreground">' + formatRp(amount) + '</td>'
                            + '<td class="px-3 py-2 text-right text-foreground">' + formatRp(discount) + '</td>'
                            + '</tr>';
                    });
                    body.innerHTML = html;

                    totalAmountEl.textContent = formatRp(totalAmount);
                    totalDiscountEl.textContent = formatRp(totalDiscount);
                    foot.classList.remove('hidden');

                    summaryEl.innerHTML = 'Qty total: <strong class="text-foreground">'
                        + totalQty.toLocaleString('id-ID')
                        + '</strong> · Net: <strong class="text-foreground">'
                        + formatRp(totalAmount - totalDiscount)
                        + '</strong>';
                })
                .catch(function (err) {
                    body.innerHTML = '<tr><td colspan="7" class="px-3 py-6 text-center text-destructive">Gagal memuat data: ' + escapeHtml(err.message) + '</td></tr>';
                });
        }

        function escapeHtml(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        // Ubah data baris langsung di DataTables supaya filter, pencarian, dan halaman tidak reset.
        function updateDsRows(match, mutate) {
            if (!window.jQuery || !jQuery.fn.DataTable || !jQuery.fn.DataTable.isDataTable('#detail-sales-table')) return;
            var api = jQuery('#detail-sales-table').DataTable();
            var changed = false;
            api.rows().every(function () {
                var row = this.data();
                if (!row || !match(row)) return;
                mutate(row);
                this.data(row).invalidate();
                changed = true;
            });
            if (changed) api.draw(false);
        }

        // Tahap external tertinggi yang sudah tercatat pada sebuah baris (so < do < inv).
        function extStageOf(row) {
            var stage = null;
            ['so', 'do', 'inv'].forEach(function (t) {
                if (row['ext_' + t]) stage = t;
            });
            return stage;
        }

        function markExtDocState(doc, type, exists) {
            updateDsRows(function (row) {
                return String(row.doc_number || '') === String(doc || '');
            }, function (row) {
                row['ext_' + type] = !!exists;
                row.ext_stage = extStageOf(row);
            });
        }

        // Terapkan status SO/DO/INV dari server (mis. setelah dokumen ditemukan di Accurate).
        function applyExtFlags(doc, ext) {
            if (!ext) return;
            updateDsRows(function (row) {
                return String(row.doc_number || '') === String(doc || '');
            }, function (row) {
                ['so', 'do', 'inv'].forEach(function (t) {
                    if (typeof ext[t] !== 'undefined') row['ext_' + t] = !!ext[t];
                });
                row.ext_stage = extStageOf(row);
            });
        }

        function markFpStatus(docOrIds, status) {
            if (Array.isArray(docOrIds)) {
                var ids = docOrIds.map(Number);
                updateDsRows(function (row) {
                    return ids.indexOf(Number(row.id)) !== -1;
                }, function (row) {
                    row.fp_status = status;
                });
                return;
            }
            updateDsRows(function (row) {
                return String(row.doc_number || '') === String(docOrIds || '');
            }, function (row) {
                row.fp_status = status;
            });
        }

        var actionMenuDoc = null;
        var actionMenuFpStatus = '';

        function openActionMenu(btn) {
            var menu = document.getElementById('action_menu');
            actionMenuDoc = btn.getAttribute('data-doc');
            actionMenuFpStatus = btn.getAttribute('data-fp-status') || '';

            // Label tombol status FP menyesuaikan kondisi baris (toggle).
            var fpLabel = document.getElementById('menu_fp_label');
            if (fpLabel) {
                fpLabel.textContent = (actionMenuFpStatus === 'gung_gung') ? 'Kembalikan Status Fp' : 'Ubah Status Fp';
            }

            menu.classList.remove('hidden');

            var rect = btn.getBoundingClientRect();
            var menuW = menu.offsetWidth;
            var menuH = menu.offsetHeight;

            // Popup di kanan tombol; flip ke kiri jika melewati tepi kanan layar
            var left = rect.right + 6;
            if (left + menuW > window.innerWidth - 8) left = rect.left - menuW - 6;
            if (left < 8) left = 8;

            var top = rect.top;
            if (top + menuH > window.innerHeight - 8) top = window.innerHeight - menuH - 8;
            if (top < 8) top = 8;

            menu.style.left = left + 'px';
            menu.style.top = top + 'px';
        }

        function closeActionMenu() {
            document.getElementById('action_menu').classList.add('hidden');
            actionMenuDoc = null;
        }

        function showProductsFromMenu() {
            var doc = actionMenuDoc;
            closeActionMenu();
            if (doc) showProducts(doc);
        }

        var CHECK_EXT_URL = @json(route('detail-sales.check-ext'));

        // Tandai baris sedang dicek (spinner di kolom Tahap).
        function setExtChecking(doc, checking) {
            updateDsRows(function (row) {
                return String(row.doc_number || '') === String(doc || '');
            }, function (row) {
                row.ext_checking = !!checking;
            });
        }

        function checkExtDocFromMenu() {
            var doc = actionMenuDoc;
            closeActionMenu();
            if (doc) checkExtDocRequest(doc);
        }

        function checkExtDoc(btn) {
            if (!btn || btn.disabled) return;
            checkExtDocRequest(btn.getAttribute('data-doc'));
        }

        // Cek SO/DO/INV satu dokumen langsung ke Accurate, lalu update kolom Tahap.
        function checkExtDocRequest(doc) {
            if (!doc) return Promise.resolve();

            setExtChecking(doc, true);

            return fetch(CHECK_EXT_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': EXPORT_XML_CSRF
                },
                body: JSON.stringify({ doc_number: doc, tab: MATCH_TAB })
            })
                .then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                })
                .then(function (r) {
                    if (!r.ok || !r.body.ok) {
                        importToast('error', (r.body && r.body.message) || 'Gagal cek dokumen di Accurate.');
                        return;
                    }

                    if (r.body.ext) applyExtFlags(doc, r.body.ext);
                    if (r.body.match_status) applyMatchStatus(doc, r.body.match_status);
                    importToast('success', r.body.message || 'Status dokumen diperbarui.');
                })
                .catch(function () {
                    importToast('error', 'Gagal menghubungi server.');
                })
                .then(function () {
                    setExtChecking(doc, false);
                });
        }

        var MATCH_STATUS_URL = @json(route('detail-sales.match-status'));
        var MATCH_STATUS_BULK_URL = @json(route('detail-sales.match-status-bulk'));
        var MATCH_TAB = @json($tab);

        // Tandai baris sedang dihitung ulang statusnya (spinner di kolom Status).
        function setMatchChecking(doc, checking) {
            updateDsRows(function (row) {
                return String(row.doc_number || '') === String(doc || '');
            }, function (row) {
                row.match_checking = !!checking;
            });
        }

        function applyMatchStatus(doc, status) {
            if (!status) return;
            updateDsRows(function (row) {
                return String(row.doc_number || '') === String(doc || '');
            }, function (row) {
                row.status = status;
            });
        }

        // Hitung ulang status Match/Unmatch satu baris tanpa reload halaman.
        // Klik tombol refresh: pengguna pilih cek match saja (cepat) atau cek ke Accurate.
        var matchCheckDoc = null;
        var matchCheckRunning = false;

        function refreshMatchStatus(btn) {
            if (!btn || btn.disabled) return;
            var doc = btn.getAttribute('data-doc');
            if (!doc) return;

            matchCheckDoc = doc;

            var label = document.getElementById('match_check_doc');
            if (label) label.textContent = doc;

            var dlg = document.getElementById('match_check_modal');
            if (!dlg) {
                runMatchCheck('local');
                return;
            }
            if (!dlg.open) dlg.showModal();
        }

        function closeMatchCheckModal() {
            var dlg = document.getElementById('match_check_modal');
            if (dlg && dlg.open) dlg.close();
        }

        function setMatchCheckBusy(busy) {
            matchCheckRunning = !!busy;
            ['match_check_local', 'match_check_accurate'].forEach(function (id) {
                var b = document.getElementById(id);
                if (b) b.disabled = !!busy;
            });
        }

        // mode: 'local' = hitung match dari data lokal, 'accurate' = cek SO/DO/INV ke Accurate.
        function runMatchCheck(mode) {
            if (matchCheckRunning) return;
            var doc = matchCheckDoc;
            if (!doc) return;

            closeMatchCheckModal();
            setMatchChecking(doc, true);
            setMatchCheckBusy(true);

            var url = mode === 'accurate' ? CHECK_EXT_URL : MATCH_STATUS_URL;

            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': EXPORT_XML_CSRF
                },
                body: JSON.stringify({ doc_number: doc, tab: MATCH_TAB })
            })
                .then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                })
                .then(function (r) {
                    if (!r.ok || !r.body.ok) {
                        importToast('error', (r.body && r.body.message) || 'Gagal memperbarui status.');
                        return;
                    }

                    if (mode === 'accurate' && r.body.ext) applyExtFlags(doc, r.body.ext);

                    var status = mode === 'accurate' ? r.body.match_status : r.body.status;
                    applyMatchStatus(doc, status);

                    importToast('success', mode === 'accurate'
                        ? (r.body.message || 'Status dokumen diperbarui.')
                        : 'Status match ' + doc + ' diperbarui.');
                })
                .catch(function () {
                    importToast('error', 'Gagal menghubungi server.');
                })
                .then(function () {
                    setMatchChecking(doc, false);
                    setMatchCheckBusy(false);
                    matchCheckDoc = null;
                });
        }

        // Hitung ulang status semua baris yang tampil (hasil filter bulan/tahun).
        function refreshAllMatchStatus(btn) {
            if (!btn || btn.disabled) return;
            if (!window.jQuery || !jQuery.fn.DataTable || !jQuery.fn.DataTable.isDataTable('#detail-sales-table')) return;

            var api = jQuery('#detail-sales-table').DataTable();

            // Baris yang dicentang diprioritaskan; kalau tidak ada, pakai semua baris
            // yang tampil (hasil filter bulan/tahun).
            var docs = window.dsSelectedDocNumbers ? window.dsSelectedDocNumbers() : [];
            var onlySelected = docs.length > 0;

            if (!onlySelected) {
                api.rows().every(function () {
                    var row = this.data();
                    if (row && row.doc_number) docs.push(String(row.doc_number));
                });
            }

            if (!docs.length) {
                return;
            }

            var chunkSize = 800;
            var chunks = [];
            for (var i = 0; i < docs.length; i += chunkSize) {
                chunks.push(docs.slice(i, i + chunkSize));
            }

            var icon = document.getElementById('refresh_match_icon');
            var label = document.getElementById('refresh_match_label');
            btn.disabled = true;
            if (icon) icon.classList.add('animate-spin');
            if (label) label.textContent = 'Memperbarui...';

            function postBulk(chunk) {
                return fetch(MATCH_STATUS_BULK_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': EXPORT_XML_CSRF
                    },
                    body: JSON.stringify({ docs: chunk, tab: MATCH_TAB })
                }).then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                });
            }

            var applied = 0;
            var chain = Promise.resolve();

            chunks.forEach(function (chunk, index) {
                chain = chain.then(function () {
                    if (label) label.textContent = 'Memperbarui ' + (index + 1) + '/' + chunks.length + '...';

                    return postBulk(chunk).then(function (r) {
                        if (!r.ok || !r.body.ok) {
                            var msg = (r.body && r.body.message)
                                || ((r.body && r.body.errors && r.body.errors[0]) || 'Gagal memperbarui status.');
                            throw new Error(msg);
                        }

                        var statuses = r.body.statuses || {};
                        updateDsRows(function (row) {
                            return Object.prototype.hasOwnProperty.call(statuses, String(row.doc_number || ''));
                        }, function (row) {
                            row.status = statuses[String(row.doc_number || '')];
                        });

                        applied += Object.keys(statuses).length;
                    });
                });
            });

            chain
                .then(function () {
                    importToast('success', applied + ' status dokumen diperbarui'
                        + (onlySelected ? ' (hanya yang dipilih)' : '') + '.');
                })
                .catch(function (err) {
                    importToast('error', (err && err.message) || 'Gagal menghubungi server.');
                })
                .then(function () {
                    btn.disabled = false;
                    if (icon) icon.classList.remove('animate-spin');
                    if (label) label.textContent = 'Refresh Status';
                });
        }

        var FP_STATUS_URL = @json(route('detail-sales.fp-status'));
        var FP_STATUS_CSRF = @json(csrf_token());

        // Aksi status FP (toggle): set 'gung_gung' (FP memang tidak dibuat) atau kembalikan ke NULL.
        function setGungGungFromMenu() {
            var doc = actionMenuDoc;
            var newStatus = (actionMenuFpStatus === 'gung_gung') ? '' : 'gung_gung';
            closeActionMenu();
            if (!doc) return;
            fetch(FP_STATUS_URL, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': FP_STATUS_CSRF
                },
                body: JSON.stringify({ doc_number: doc, status: newStatus })
            })
                .then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                })
                .then(function (r) {
                    if (!r.ok) {
                        importToast('error', (r.body && r.body.message) || 'Gagal mengubah status faktur pajak.');
                        return;
                    }
                    importToast('success', newStatus === 'gung_gung'
                        ? 'Status faktur pajak diubah ke Gung Gung.'
                        : 'Status faktur pajak dikembalikan ke "fp belum ada".');
                    markFpStatus(doc, newStatus);
                })
                .catch(function () {
                    importToast('error', 'Gagal mengubah status faktur pajak.');
                });
        }

        var EXPORT_XML_URL = @json(route('detail-sales.export-xml-external'));
        var EXPORT_XML_CSRF = @json(csrf_token());
        var ACCURATE_ALIAS = @json($accurateAlias ?? null);

        // Label database Accurate untuk ditampilkan di konfirmasi/toast (mencegah salah company).
        function accurateLabel() {
            return ACCURATE_ALIAS ? ' (' + ACCURATE_ALIAS + ')' : '';
        }

        // Unduh 3 file XML External (Sales Order, Delivery Order, Sales Invoice).
        function downloadExternalXml(payload) {
            fetch(EXPORT_XML_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': EXPORT_XML_CSRF
                },
                body: JSON.stringify(payload)
            })
                .then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                })
                .then(function (r) {
                    if (!r.ok || !r.body.ok) {
                        importToast('error', (r.body && r.body.message) || 'Gagal membuat XML External.');
                        return;
                    }
                    r.body.files.forEach(function (f, i) {
                        setTimeout(function () {
                            var blob = new Blob([f.content], { type: 'text/xml' });
                            var url = URL.createObjectURL(blob);
                            var a = document.createElement('a');
                            a.href = url;
                            a.download = f.name;
                            document.body.appendChild(a);
                            a.click();
                            document.body.removeChild(a);
                            URL.revokeObjectURL(url);
                        }, i * 350);
                    });
                    importToast('success', r.body.count + ' invoice → 3 file XML External diunduh.');
                })
                .catch(function () {
                    importToast('error', 'Gagal membuat XML External.');
                });
        }

        function exportXmlExternalDocFromMenu() {
            var doc = actionMenuDoc;
            closeActionMenu();
            if (doc) downloadExternalXml({ doc_number: doc });
        }

        var CREATE_EXT_URL = @json(route('detail-sales.create-ext'));
        var CREATE_EXT_EXTERNAL_URL = @json(route('detail-sales.create-ext-external'));
        var CREATE_EXT_BULK_URL = @json(route('detail-sales.create-ext-bulk'));

        function showExtResult(title, items, type) {
            var dlg = document.getElementById('ext_result_modal');
            var head = document.getElementById('ext_result_title');
            var body = document.getElementById('ext_result_body');
            head.textContent = title;
            var tone = type === 'error'
                ? 'text-destructive'
                : (type === 'warning' ? 'text-warning' : 'text-success');
            head.className = 'text-lg font-bold ' + tone;
            if (items && items.length) {
                body.innerHTML = '<ul class="list-disc space-y-1 pl-5">'
                    + items.map(function (t) { return '<li>' + escapeHtml(t) + '</li>'; }).join('')
                    + '</ul>';
            } else {
                body.textContent = '';
            }
            if (dlg && !dlg.open) dlg.showModal();
        }

        // Tutup modal hasil tanpa reload halaman (filter & posisi tabel dipertahankan).
        function closeExtResult() {
            var dlg = document.getElementById('ext_result_modal');
            if (dlg && dlg.open) dlg.close();
        }

        var CREATE_UNIT_URL = @json(route('detail-sales.create-item-unit'));
        var pendingUnitIssues = [];
        var pendingUnitContext = { doc: null, type: null };
        var currentUnitIssue = null;

        function createExtDoc(btn) {
            if (!btn || btn.disabled) return;
            createExtDocRequest(btn.getAttribute('data-doc'), btn.getAttribute('data-type'), btn);
        }

        function createExtDocRequest(doc, type, btn, opts) {
            if (!doc) return Promise.resolve({ ok: false, message: 'Nomor dokumen kosong.' });

            opts = opts || {};
            var silent = !!opts.silent;

            var label = type ? type.toUpperCase() : 'Dokumen';
            var original = btn ? btn.textContent : '';
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Proses...';
            }

            function restoreBtn() {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = original;
                }
            }

            return fetch(CREATE_EXT_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': EXPORT_XML_CSRF
                },
                body: JSON.stringify({ doc_number: doc, type: type })
            })
                .then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                })
                .then(function (r) {
                    if (!r.ok || !r.body.ok) {
                        restoreBtn();
                        var reasons = (r.body && r.body.errors && r.body.errors.length)
                            ? r.body.errors
                            : [(r.body && r.body.message) || 'Gagal membuat dokumen di Accurate.'];
                        var issues = (r.body && Array.isArray(r.body.unit_issues)) ? r.body.unit_issues : [];

                        if (!silent) {
                            if (issues.length) {
                                showUnitIssues('Tidak bisa membuat ' + label + ' External', issues, doc, type);
                                return { ok: false, message: reasons[0], unit_issues: issues };
                            }
                            showExtResult('Tidak bisa membuat ' + label + ' External', reasons, 'error');
                        }

                        return {
                            ok: false,
                            message: reasons[0],
                            errors: reasons,
                            unit_issues: issues,
                            doc: doc,
                            type: type
                        };
                    }
                    if (btn) {
                        btn.textContent = 'Terkirim';
                        btn.className = 'inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold bg-success/10 text-success ring-1 ring-success/40 cursor-default';
                    }
                    var notes = (r.body && r.body.notes) ? r.body.notes.slice() : [];

                    // Tandai baris sebagai sudah punya dokumen tanpa reload halaman.
                    markExtDocState(doc, type, true);

                    if (!silent) {
                        showExtResult(label + ' ' + (r.body.number || doc) + ' berhasil',
                            [(r.body.message || 'Dokumen dibuat di Accurate.')].concat(notes), 'success');
                    }

                    return {
                        ok: true,
                        already: !!r.body.already,
                        number: r.body.number || doc,
                        message: r.body.message || 'Dokumen dibuat di Accurate.',
                        notes: notes,
                        doc: doc,
                        type: type
                    };
                })
                .catch(function () {
                    restoreBtn();
                    if (!silent) showExtResult('Gagal', ['Gagal menghubungi server.'], 'error');
                    return { ok: false, message: 'Gagal menghubungi server.', doc: doc, type: type };
                });
        }

        // ==== Create SO/DO/INV dari data tab external ====
        function createExtFromExternalFromMenu(type) {
            var doc = actionMenuDoc;
            closeActionMenu();
            if (doc) createExtFromExternalRequest(doc, type);
        }

        function createExtFromExternalRequest(doc, type) {
            if (!doc) return;

            var label = String(type || '').toUpperCase();

            fetch(CREATE_EXT_EXTERNAL_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': EXPORT_XML_CSRF
                },
                body: JSON.stringify({ doc_number: doc, type: type })
            })
                .then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                })
                .then(function (r) {
                    if (!r.ok || !r.body.ok) {
                        var reasons = (r.body && r.body.errors && r.body.errors.length)
                            ? r.body.errors
                            : [(r.body && r.body.message) || 'Gagal membuat dokumen di Accurate.'];
                        showExtResult('Tidak bisa membuat ' + label + ' External', reasons, 'error');
                        return;
                    }

                    markExtDocState(doc, type, true);
                    showExtResult(
                        label + ' ' + (r.body.number || doc) + ' berhasil',
                        [r.body.message || 'Dokumen dibuat di Accurate.'],
                        'success'
                    );
                })
                .catch(function () {
                    showExtResult('Gagal', ['Gagal menghubungi server.'], 'error');
                });
        }

        function showUnitIssues(title, issues, doc, type) {
            pendingUnitIssues = issues.slice();
            pendingUnitContext = { doc: doc, type: type };

            var dlg = document.getElementById('ext_result_modal');
            var head = document.getElementById('ext_result_title');
            var body = document.getElementById('ext_result_body');
            head.textContent = title;
            head.className = 'text-lg font-bold text-destructive';
            body.innerHTML = '<p class="mb-2 text-muted-foreground">Satuan berikut belum terdaftar pada master item Accurate. Tambahkan dulu, lalu dokumen dibuat otomatis.</p>'
                + '<ul class="space-y-2">'
                + issues.map(function (it, idx) {
                    var hint = it.suggested_ratio ? ' &middot; saran rasio ' + it.suggested_ratio : '';
                    return '<li class="rounded-lg border border-border p-2">'
                        + '<div class="font-medium text-foreground">' + escapeHtml(it.item_name) + '</div>'
                        + '<div class="text-xs text-muted-foreground">Satuan "' + escapeHtml(it.unit) + '" belum ada &middot; kode ' + escapeHtml(it.item_no) + hint + '</div>'
                        + '<button type="button" class="btn btn-primary btn-sm mt-2" onclick="openCreateUnitModal(' + idx + ')">Create Satuan</button>'
                        + '</li>';
                }).join('')
                + '</ul>';
            if (dlg && !dlg.open) dlg.showModal();
        }

        function openCreateUnitModal(idx) {
            var it = pendingUnitIssues[idx];
            if (!it) return;

            currentUnitIssue = it;

            var resultDlg = document.getElementById('ext_result_modal');
            if (resultDlg && resultDlg.open) resultDlg.close();

            document.getElementById('cu_item_name').textContent = it.item_name;
            document.getElementById('cu_item_code').textContent = it.item_no;
            document.getElementById('cu_unit').textContent = it.unit;
            document.getElementById('cu_error').textContent = '';

            var input = document.getElementById('cu_ratio');
            input.value = it.suggested_ratio || 6;

            document.getElementById('create_unit_modal').showModal();
            setTimeout(function () { input.focus(); input.select(); }, 60);
        }

        function submitCreateUnit() {
            if (!currentUnitIssue) return;

            var input = document.getElementById('cu_ratio');
            var error = document.getElementById('cu_error');
            var ratio = parseFloat(input.value);

            if (!(ratio > 1)) {
                error.textContent = 'Rasio harus lebih besar dari 1.';
                return;
            }

            var btn = document.getElementById('cu_submit');
            var original = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Menyimpan...';
            error.textContent = '';

            fetch(CREATE_UNIT_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': EXPORT_XML_CSRF
                },
                body: JSON.stringify({
                    doc_number: pendingUnitContext.doc,
                    item_no: currentUnitIssue.item_no,
                    item_name: currentUnitIssue.item_name,
                    unit: currentUnitIssue.unit,
                    ratio: ratio,
                    price: 0
                })
            })
                .then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                })
                .then(function (r) {
                    btn.disabled = false;
                    btn.textContent = original;

                    if (!r.ok || !r.body.ok) {
                        error.textContent = (r.body && r.body.message) || 'Gagal menambah satuan.';
                        return;
                    }

                    var dlg = document.getElementById('create_unit_modal');
                    if (dlg && dlg.open) dlg.close();

                    importToast('success', r.body.message || 'Satuan ditambahkan.');
                    currentUnitIssue = null;

                    if (pendingUnitContext.doc) {
                        setTimeout(function () {
                            createExtDocRequest(pendingUnitContext.doc, pendingUnitContext.type, null);
                        }, 250);
                    }
                })
                .catch(function () {
                    btn.disabled = false;
                    btn.textContent = original;
                    error.textContent = 'Gagal menghubungi server.';
                });
        }

        var DELETE_EXT_URL = @json(route('detail-sales.delete-ext'));
        var DELETE_EXT_CHAIN_URL = @json(route('detail-sales.delete-ext-chain'));

        function deleteExtDoc(btn) {
            if (!btn || btn.disabled) return;
            var doc = btn.getAttribute('data-doc');
            var type = btn.getAttribute('data-type');
            if (!doc || !type) return;

            var label = type.toUpperCase();
            askConfirm('Hapus ' + label,
                'Hapus ' + label + ' ' + doc + ' di Accurate?\nData di tab External tidak dihapus.',
                function () {
                    btn.disabled = true;
                    fetch(DELETE_EXT_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': EXPORT_XML_CSRF
                        },
                        body: JSON.stringify({ doc_number: doc, type: type })
                    })
                        .then(function (res) {
                            return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                        })
                        .then(function (r) {
                            // Status terbaru dari Accurate (mis. DO/INV ditemukan -> tombol hapus muncul).
                            if (r.body && r.body.ext) applyExtFlags(doc, r.body.ext);

                            if (!r.ok || !r.body.ok) {
                                btn.disabled = false;
                                importToast('error', (r.body && r.body.message) || 'Gagal menghapus dokumen di Accurate.');
                                return;
                            }

                            markExtDocState(doc, type, false);
                            importToast('success', r.body.message || 'Dokumen dihapus dari Accurate.');
                        })
                        .catch(function () {
                            btn.disabled = false;
                            importToast('error', 'Gagal menghubungi server.');
                        });
                },
                'Ya, Hapus',
                true
            );
        }

        // Hapus dokumen lengkap dari menu Action: INV -> DO -> SO.
        function deleteDocChainFromMenu() {
            var doc = actionMenuDoc;
            closeActionMenu();
            if (!doc) return;

            askConfirm('Hapus data Accurate',
                'Hapus data ' + doc + ' di Accurate' + accurateLabel() + '?\nUrutan: INV → DO → SO.\nData di tab External tidak dihapus.',
                function () {
                    fetch(DELETE_EXT_CHAIN_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': EXPORT_XML_CSRF
                        },
                        body: JSON.stringify({ doc_number: doc })
                    })
                        .then(function (res) {
                            return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                        })
                        .then(function (r) {
                            if (r.body && r.body.ext) applyExtFlags(doc, r.body.ext);

                            if (!r.ok || !r.body.ok) {
                                importToast('error', (r.body && r.body.message) || 'Gagal menghapus dokumen di Accurate.');
                                return;
                            }

                            importToast('success', r.body.message || 'Dokumen dihapus dari Accurate.');
                        })
                        .catch(function () {
                            importToast('error', 'Gagal menghubungi server.');
                        });
                },
                'Ya, Hapus',
                true
            );
        }

        var EXPORT_CORETAX_URL = @json(route('detail-sales.export-xml-coretax'));
        var EXPORT_CORETAX_TAB = @json($tab);

        // Unduh 1 file XML Coretax (TaxInvoiceBulk) dari invoice terpilih.
        function downloadCoretaxXml(payload) {
            payload = payload || {};
            payload.tab = EXPORT_CORETAX_TAB;
            fetch(EXPORT_CORETAX_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': EXPORT_XML_CSRF
                },
                body: JSON.stringify(payload)
            })
                .then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                })
                .then(function (r) {
                    if (!r.ok || !r.body.ok) {
                        if (r.body && Array.isArray(r.body.errors) && r.body.errors.length) {
                            showExtResult('Tidak bisa export XML Coretax', r.body.errors, 'error');
                            return;
                        }
                        importToast('error', (r.body && r.body.message) || 'Gagal membuat XML Coretax.');
                        return;
                    }
                    r.body.files.forEach(function (f, i) {
                        setTimeout(function () {
                            var blob = new Blob([f.content], { type: 'text/xml' });
                            var url = URL.createObjectURL(blob);
                            var a = document.createElement('a');
                            a.href = url;
                            a.download = f.name;
                            document.body.appendChild(a);
                            a.click();
                            document.body.removeChild(a);
                            URL.revokeObjectURL(url);
                        }, i * 350);
                    });

                    var skipped = Array.isArray(r.body.skipped) ? r.body.skipped : [];
                    var unmapped = Array.isArray(r.body.unmapped) ? r.body.unmapped : [];
                    var unmappedDefault = r.body.unmapped_default || '';

                    if (skipped.length || unmapped.length) {
                        var notices = skipped.slice();

                        if (unmapped.length) {
                            unmapped.forEach(function (u) {
                                notices.push('Unit "' + u + '" belum dipetakan → dipakai default ' + (unmappedDefault || '-') + '.');
                            });
                            notices.push('Lengkapi pemetaannya di menu Mapping Unit agar tidak memakai unit default.');
                        }

                        var title = r.body.count + ' invoice diexport';
                        if (skipped.length) title += ', ' + skipped.length + ' dokumen dilewati';
                        if (unmapped.length) title += ', ' + unmapped.length + ' unit belum dipetakan';

                        showExtResult(title, notices, 'warning');
                    }

                    importToast('success', r.body.count + ' invoice → XML Coretax diunduh.');
                })
                .catch(function () {
                    importToast('error', 'Gagal membuat XML Coretax.');
                });
        }

        function exportXmlCoretaxDocFromMenu() {
            var doc = actionMenuDoc;
            closeActionMenu();
            if (doc) downloadCoretaxXml({ doc_number: doc });
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.addEventListener('click', function(e) {
                var btn = e.target.closest('[data-doc][onclick*="openActionMenu"]');
                if (btn) {
                    e.stopPropagation();
                    openActionMenu(btn);
                    return;
                }
                if (!e.target.closest('#action_menu')) closeActionMenu();
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') closeActionMenu();
            });
            window.addEventListener('scroll', closeActionMenu, true);
            window.addEventListener('resize', closeActionMenu);

            // ==== Data source: payload JSON dari server, dirender DataTables (deferRender) ====
            var DS_DATA = @json($payload);

            var selectedIds = new Set();

            // Nomor dokumen yang dicentang, dipakai tombol Refresh Status.
            window.dsSelectedDocNumbers = function () {
                if (!selectedIds.size) return [];
                if (!window.jQuery || !jQuery.fn.DataTable || !jQuery.fn.DataTable.isDataTable('#detail-sales-table')) return [];

                var docs = [];
                jQuery('#detail-sales-table').DataTable().rows().every(function () {
                    var row = this.data();
                    if (row && selectedIds.has(Number(row.id)) && row.doc_number) {
                        docs.push(String(row.doc_number));
                    }
                });

                return docs;
            };

            // ==== Mark Pelunasan (tab external) dari Accurate Online ====
            var PELUNASAN_STATUS_URL = @json(route('detail-sales.pelunasan-status'));
            var IS_EXTERNAL_TAB = @json($tab === 'external');
            var DS_FILTER_BULAN = @json($filterBulan);
            var DS_FILTER_TAHUN = @json($filterTahun);
            var pelunasanSynced = false;

            window.syncPelunasanStatus = function (btn, refresh) {
                if (!IS_EXTERNAL_TAB) return;
                if (!DS_FILTER_BULAN || DS_FILTER_BULAN.length !== 1 || !DS_FILTER_TAHUN || DS_FILTER_TAHUN.length !== 1) {
                    if (refresh) alert('Pilih tepat satu bulan dan satu tahun dulu untuk sync pelunasan.');
                    return;
                }

                var icon = document.getElementById('refresh_pelunasan_icon');
                var label = document.getElementById('refresh_pelunasan_label');
                var oldLabel = label ? label.textContent : '';
                if (btn) btn.disabled = true;
                if (icon) icon.classList.add('animate-spin');
                if (label) label.textContent = 'Memuat...';

                var url = PELUNASAN_STATUS_URL + '?bulan=' + encodeURIComponent(DS_FILTER_BULAN[0])
                    + '&tahun=' + encodeURIComponent(DS_FILTER_TAHUN[0])
                    + (refresh ? '&refresh=1' : '');

                fetch(url, { headers: { 'Accept': 'application/json' } })
                    .then(function (res) { return res.json(); })
                    .then(function (j) {
                        if (!j.ok) throw new Error(j.message || 'Gagal memuat status pelunasan.');
                        var marks = j.marks || {};
                        updateDsRows(function () { return true; }, function (row) {
                            var st = marks[row.doc_number];
                            row.pelunasan = st ? { status: st } : null;
                        });
                        pelunasanSynced = true;
                        if (label) label.textContent = 'Pelunasan: ' + (j.count || 0);
                    })
                    .catch(function (e) {
                        if (refresh) alert('Sync pelunasan gagal: ' + e.message);
                        if (label) label.textContent = oldLabel || 'Sync Pelunasan';
                    })
                    .finally(function () {
                        if (btn) btn.disabled = false;
                        if (icon) icon.classList.remove('animate-spin');
                    });
            };

            // Muat otomatis sekali saat halaman external dibuka (hasil di-cache 30 menit di server).
            if (IS_EXTERNAL_TAB) {
                setTimeout(function () {
                    if (!pelunasanSynced) window.syncPelunasanStatus(null, false);
                }, 400);
            }

            var BADGE_BASE = 'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ';
            function badgeHtml(status) {
                if (status === 'match') return '<span class="' + BADGE_BASE + 'bg-success/10 text-success">Match</span>';
                if (status === 'unmatch') return '<span class="' + BADGE_BASE + 'bg-info/10 text-info">Unmatch</span>';
                if (status === 'full_return') return '<span class="' + BADGE_BASE + 'bg-warning/10 text-warning">Full Retur</span>';
                return '<span class="' + BADGE_BASE + 'border border-border text-foreground">Tidak ada pasangan</span>';
            }

            // Kolom Faktur Pajak: hanya tab external (doc_number vs reference faktur_pajak).
            var HAS_FP = @json($tab === 'external');
            var FP_COL = {
                data: 'fp_number',
                className: 'px-2 py-1.5',
                render: function (v, type, row) {
                    if (row.fp_status === 'gung_gung') {
                        if (type !== 'display') return 'Gung Gung';
                        return '<span class="' + BADGE_BASE + 'bg-blue-900 text-blue-300">Gung Gung</span>';
                    }
                    if (v) {
                        if (type !== 'display') return 'FP ada ' + v;
                        return '<span class="' + BADGE_BASE + 'bg-success/10 text-success">FP ada</span> '
                            + '<span class="text-foreground">' + escapeHtml(v) + '</span>';
                    }
                    if (row.fp_draft) {
                        if (type !== 'display') return 'fp draft';
                        return '<span class="' + BADGE_BASE + 'bg-warning/10 text-warning">FP draft</span>';
                    }
                    if (type !== 'display') return 'fp belum ada';
                    return '<span class="' + BADGE_BASE + 'bg-error/10 text-error">fp belum ada</span>';
                }
            };

            var HAS_STAGE = @json($tab === 'external');
            var STAGE_LABEL = { so: 'SO', do: 'SO \u2192 DO', inv: 'SO \u2192 DO \u2192 INV' };
            var STAGE_CLASS = { so: 'bg-info/10 text-info', do: 'bg-info/15 text-info', inv: 'bg-success/10 text-success' };
            // Rank untuk sorting kolom Tahap: belum ada -> 0, SO -> 1, DO -> 2, INV -> 3.
            var STAGE_RANK = { so: 1, do: 2, inv: 3 };
            var TAHAP_COL = {
                data: 'ext_stage',
                orderable: true,
                searchable: false,
                className: 'px-2 py-1.5',
                render: function (v, type, row) {
                    if (type !== 'display') return STAGE_RANK[v] || 0;

                    var badge = (v && STAGE_LABEL[v])
                        ? '<span class="' + BADGE_BASE + (STAGE_CLASS[v] || 'border border-border text-foreground') + '">' + STAGE_LABEL[v] + '</span>'
                        : '<span class="text-muted-foreground">-</span>';

                    var checking = !!row.ext_checking;
                    var icon = checking
                        ? '<svg class="h-3.5 w-3.5 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="12" cy="12" r="9" stroke-width="3" stroke-opacity="0.3" /><path stroke-linecap="round" stroke-width="3" d="M21 12a9 9 0 00-9-9" /></svg>'
                        : '<svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>';

                    return '<span class="inline-flex items-center gap-1.5">' + badge
                        + '<button type="button" class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-info/10 text-info ring-1 ring-info/30 hover:bg-info/20 disabled:opacity-60 disabled:cursor-wait"'
                        + ' data-doc="' + escapeHtml(row.doc_number || '') + '"'
                        + (checking ? ' disabled' : '')
                        + ' onclick="checkExtDoc(this)" title="Cek tahap SO/DO/INV di Accurate" aria-label="Cek tahap dokumen">'
                        + icon + '</button></span>';
                }
            };

            var HAS_EXT = @json($tab === 'internal');
            // Tombol refresh per baris di kolom Status (tab external sudah punya tombol cek sendiri).
            var HAS_MATCH_REFRESH = @json($tab === 'internal');
            function extCol(type) {
                return {
                    data: 'ext_' + type,
                    orderable: false,
                    searchable: false,
                    className: 'px-2 py-1.5',
                    render: function (v, t, row) {
                        if (t !== 'display') return v ? 'data exists' : 'Create';
                        if (v) {
                            return '<span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold bg-success/10 text-success ring-1 ring-success/40">data exists</span>'
                                + '<button type="button" class="ml-1 inline-flex h-6 w-6 items-center justify-center rounded-md bg-error/10 text-error ring-1 ring-error/40 hover:bg-error/20" data-doc="'
                                + escapeHtml(row.doc_number || '') + '" data-type="' + type + '" onclick="deleteExtDoc(this)" title="Hapus ' + type.toUpperCase() + ' di Accurate" aria-label="Hapus ' + type.toUpperCase() + '">'
                                + '<svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3M4 7h16" /></svg>'
                                + '</button>';
                        }
                        return '<button type="button" class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold bg-error/10 text-error ring-1 ring-error/40 hover:bg-error/20" data-doc="'
                            + escapeHtml(row.doc_number || '') + '" data-type="' + type + '" onclick="createExtDoc(this)">Create</button>';
                    }
                };
            }

            $('#detail-sales-table').DataTable({
                data: DS_DATA,
                deferRender: true,
                pageLength: 25,
                order: [],
                columns: (function () {
                    var cols = [
                    { data: null, orderable: false, searchable: false, className: 'px-2 py-1.5 sticky left-0 bg-card z-10',
                        render: function (d, type) {
                            if (type !== 'display') return '';
                            return '<button type="button" class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-info/15 text-info ring-1 ring-info/40 hover:bg-info/30 hover:text-info" data-doc="' + escapeHtml(d.doc_number || '') + '" data-fp-status="' + escapeHtml(d.fp_status || '') + '" onclick="openActionMenu(this)" aria-label="Action">'
                                + '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z" /></svg></button>';
                        } },
                    { data: null, orderable: false, searchable: false, className: 'px-2 py-1.5',
                        render: function (d, type) {
                            if (type !== 'display') return '';
                            return '<input type="checkbox" class="row-check h-4 w-4 rounded border-border text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" value="' + d.id + '"'
                                + (selectedIds.has(d.id) ? ' checked' : '')
                                + ' aria-label="Pilih baris ' + escapeHtml(d.doc_number || d.id) + '" />';
                        } },
                    { data: 'status', className: 'px-2 py-1.5',
                        render: function (v, type, row) {
                            if (type !== 'display') return (v || '');
                            var badge = badgeHtml(v);
                            if (!HAS_MATCH_REFRESH) return badge;

                            var checking = !!row.match_checking;
                            var icon = checking
                                ? '<svg class="h-3.5 w-3.5 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="12" cy="12" r="9" stroke-width="3" stroke-opacity="0.3" /><path stroke-linecap="round" stroke-width="3" d="M21 12a9 9 0 00-9-9" /></svg>'
                                : '<svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>';

                            return '<span class="inline-flex items-center gap-1.5">' + badge
                                + '<button type="button" class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-info/10 text-info ring-1 ring-info/30 hover:bg-info/20 disabled:opacity-60 disabled:cursor-wait"'
                                + ' data-doc="' + escapeHtml(row.doc_number || '') + '"'
                                + (checking ? ' disabled' : '')
                                + ' onclick="refreshMatchStatus(this)" title="Klik untuk pilih: cek match saja atau cek + Accurate" aria-label="Cek status dokumen">'
                                + icon + '</button></span>';
                        } },
                    { data: 'pelunasan', orderable: false, className: 'px-2 py-1.5',
                        render: function (v, type) {
                            if (type !== 'display') return v && v.status ? v.status : '';
                            if (!v) return '<span class="text-muted-foreground">-</span>';

                            if (IS_EXTERNAL_TAB) {
                                var s = String(v.status || '').toLowerCase();
                                var cls = s === 'lunas'
                                    ? 'bg-success/10 text-success ring-success/30'
                                    : (s.indexOf('sebagian') !== -1
                                        ? 'bg-warning/10 text-warning ring-warning/30'
                                        : 'bg-muted text-muted-foreground ring-border');
                                return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ' + cls + '">'
                                    + escapeHtml(v.status || '-') + '</span>';
                            }

                            var label = v.no || '-';
                            if ((v.count || 1) > 1) label += ' (+' + ((v.count || 1) - 1) + ')';
                            var title = (v.status === 'sent' ? 'Terkirim ke Accurate' : 'Siap dikirim')
                                + (v.all_no && v.all_no.length > 1 ? ' · ' + v.all_no.join(' + ') : '')
                                + (v.amount ? ' · Dibayar ' + formatRp(v.amount) : '')
                                + (v.invoice_amount ? ' dari ' + formatRp(v.invoice_amount) : '')
                                + (v.partial ? ' (sebagian)' : '');
                            var cls = v.partial
                                ? 'bg-warning/10 text-warning ring-warning/30'
                                : 'bg-success/10 text-success ring-success/30';
                            return '<span title="' + escapeHtml(title) + '" class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ' + cls + '">'
                                + escapeHtml(label) + '</span>';
                        } },
                    { data: 'customer_code', className: 'px-2 py-1.5 text-foreground',
                        render: function (v, type) { if (type !== 'display') return v || ''; return escapeHtml(v || '-'); } },
                    { data: 'customer_name', className: 'px-2 py-1.5 font-medium text-foreground max-w-[160px] truncate',
                        render: function (v, type) { v = v || ''; if (type !== 'display') return v; return v === '' ? '-' : '<span title="' + escapeHtml(v) + '">' + escapeHtml(v) + '</span>'; } },
                    { data: 'doc_number', className: 'px-2 py-1.5 text-foreground',
                        render: function (v, type) { if (type !== 'display') return v || ''; return escapeHtml(v || '-'); } },
                    { data: 'transaction_date', className: 'px-2 py-1.5 text-muted-foreground',
                        render: function (v, type) {
                            if (!v) return type === 'display' ? '-' : '';
                            if (type !== 'display') return v;
                            var p = v.split('-');
                            return p[2] + '/' + p[1] + '/' + p[0];
                        } },
                    { data: 'description', className: 'px-2 py-1.5 text-muted-foreground max-w-[160px] truncate',
                        render: function (v, type) { v = v || ''; if (type !== 'display') return v; return v === '' ? '-' : '<span title="' + escapeHtml(v) + '">' + escapeHtml(v) + '</span>'; } },
                    { data: 'invoice_amount', className: 'px-2 py-1.5 text-foreground', render: function (v, type) { return type === 'display' ? formatRp(v) : v; } },
                    { data: 'amount', className: 'px-2 py-1.5 text-foreground', render: function (v, type) { return type === 'display' ? formatRp(v) : v; } },
                    { data: 'tax_base', className: 'px-2 py-1.5 text-foreground', render: function (v, type) { return type === 'display' ? formatRp(v) : v; } },
                    { data: 'discount', className: 'px-2 py-1.5 text-foreground', render: function (v, type) { return type === 'display' ? formatRp(v) : v; } },
                    { data: 'return_amount', className: 'px-2 py-1.5 text-foreground', render: function (v, type) { return type === 'display' ? formatRp(v) : v; } },
                    { data: 'owing', className: 'px-2 py-1.5 text-foreground', render: function (v, type) { return type === 'display' ? formatRp(v) : v; } },
                    { data: 'payment_amount', className: 'px-2 py-1.5 text-foreground', render: function (v, type) { return type === 'display' ? formatRp(v) : v; } },
                    { data: 'calculate_field', className: 'px-2 py-1.5 text-foreground', render: function (v, type) { return type === 'display' ? formatRp(v) : v; } }
                    ];
                    if (HAS_EXT) cols.splice(2, 0, extCol('so'), extCol('do'), extCol('inv'));
                    if (HAS_STAGE) cols.splice(3, 0, TAHAP_COL);
                    if (HAS_FP) cols.splice(4, 0, FP_COL);

                    // Kolom "Customer No." pasangan: tab internal -> kode external,
                    // tab external -> kode internal. Disisipkan tepat setelah Invoice No.
                    var docIdx = cols.findIndex(function (c) { return c.data === 'doc_number'; });
                    if (docIdx !== -1) {
                        cols.splice(docIdx + 1, 0, {
                            data: HAS_EXT ? 'customer_code_external' : 'customer_code_internal',
                            className: 'px-2 py-1.5 text-foreground',
                            render: function (v, type) {
                                if (type !== 'display') return v || '';
                                return v ? escapeHtml(v) : '<span class="text-muted-foreground">-</span>';
                            }
                        });
                    }

                    return cols;
                })(),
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

            var filterTable = $('#detail-sales-table').DataTable();
            var BULAN = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

            function uniqueAttr(key) {
                var seen = {};
                DS_DATA.forEach(function (r) {
                    var v = r[key] || '';
                    if (v) seen[v] = true;
                });
                return Object.keys(seen).sort(function (a, b) {
                    return a.toLowerCase().localeCompare(b.toLowerCase());
                });
            }

            function fillSelect(id, values, labelFn, selected) {
                var sel = document.getElementById(id);
                sel.innerHTML = '';
                selected = (selected || []).map(Number);
                values.forEach(function(v) {
                    var o = document.createElement('option');
                    o.value = v;
                    o.textContent = labelFn ? labelFn(v) : v;
                    if (selected.indexOf(Number(v)) !== -1) o.selected = true;
                    sel.appendChild(o);
                });
            }

            // Opsi Bulan/Tahun & nilai terpilih datang dari server (default: bulan terakhir berdata).
            fillSelect('f_bulan', @json($availableBulan), function(v) {
                return BULAN[parseInt(v, 10) - 1] || v;
            }, @json($filterBulan));
            fillSelect('f_tahun', @json($availableTahun), null, @json($filterTahun));
            fillSelect('f_nama', uniqueAttr('customer_name'));

            var MAX_SEL = { f_bulan: 12, f_tahun: 4 };
            var FILTER_IDS = ['f_status', 'f_nama', 'f_bulan', 'f_tahun'];
            if (HAS_FP) FILTER_IDS.push('f_faktur');
            FILTER_IDS.forEach(function(id) {
                $('#' + id).select2({
                    width: '100%',
                    placeholder: 'Semua',
                    minimumResultsForSearch: 0,
                    maximumSelectionLength: MAX_SEL[id] || 0
                });
            });

            $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
                if (settings.nTable.id !== 'detail-sales-table') return true;
                var row = filterTable.row(dataIndex).data();
                if (!row) return true;
                var s = $('#f_status').val() || [];
                var n = $('#f_nama').val() || [];
                var fp = $('#f_faktur').val() || [];
                var d1 = $('#f_tgl_dari').val() || '';
                var d2 = $('#f_tgl_sampai').val() || '';
                if (s.length && s.indexOf(row.status || '') === -1) return false;
                // Filter di header kolom SO/DO/INV EXT: create = belum ada, exists = sudah ada.
                var extFilters = { so: $('#f_ext_so').val() || '', do: $('#f_ext_do').val() || '', inv: $('#f_ext_inv').val() || '' };
                for (var stage in extFilters) {
                    var want = extFilters[stage];
                    if (!want) continue;
                    var has = !!row['ext_' + stage];
                    if (want === 'create' && has) return false;
                    if (want === 'exists' && !has) return false;
                }
                // Filter Customer No. (tab external): KTP / NPWP / TNPWP / ETC.
                var custType = $('#f_cust_type').val() || '';
                if (custType) {
                    var code = (row.customer_code || '').toUpperCase();
                    var isTnpwp = code.indexOf('TNPWP') !== -1;
                    var isKtp = !isTnpwp && code.indexOf('KTP') !== -1;
                    var isNpwp = !isTnpwp && code.indexOf('NPWP') !== -1;
                    var isEtc = !isTnpwp && !isKtp && !isNpwp;

                    if ((custType === 'ktp' && !isKtp)
                        || (custType === 'npwp' && !isNpwp)
                        || (custType === 'tnpwp' && !isTnpwp)
                        || (custType === 'etc' && !isEtc)) return false;
                }
                if (fp.length) {
                    var hasFp = !!row.fp_number;
                    var isGung = row.fp_status === 'gung_gung';
                    // "belum" = belum ada FP sama sekali — baris gung_gung
                    // (sengaja tidak dibuat) punya kategori sendiri.
                    if (!((fp.indexOf('ada') !== -1 && hasFp && !isGung)
                        || (fp.indexOf('belum') !== -1 && !hasFp && !isGung)
                        || (fp.indexOf('gung_gung') !== -1 && isGung))) return false;
                }
                if (n.length && !n.some(function(x) {
                    return x.toLowerCase() === (row.customer_name || '').toLowerCase();
                })) return false;
                var d = row.transaction_date || '';
                if (d1 && (!d || d < d1)) return false;
                if (d2 && (!d || d > d2)) return false;
                return true;
            });

            // Semua filter baru berlaku setelah tombol Terapkan diklik, supaya
            // mengganti periode tidak memicu reload + calculate berulang kali.
            function applyFilters() {
                var params = new URLSearchParams(window.location.search);
                var b = $('#f_bulan').val() || [];
                var t = $('#f_tahun').val() || [];
                if (b.length) params.set('bulan', b.join(',')); else params.delete('bulan');
                if (t.length) params.set('tahun', t.join(',')); else params.delete('tahun');
                params.set('tab', @json($tab));

                var target = params.toString();
                var current = window.location.search.replace(/^\?/, '');

                if (target !== current) {
                    window.location.search = target; // reload hanya bila periode berubah
                } else {
                    filterTable.draw();
                }
            }

            $('#f_apply').on('click', applyFilters);

            $('#f_reset').on('click', function() {
                $('#f_status, #f_nama, #f_faktur').val([]);
                $('#f_ext_so, #f_ext_do, #f_ext_inv').val('');
                $('#f_tgl_dari, #f_tgl_sampai').val('');
                var params = new URLSearchParams(window.location.search);
                params.delete('bulan');
                params.delete('tahun');
                params.set('tab', @json($tab));
                var target = params.toString();
                if (target !== window.location.search.replace(/^\?/, '')) {
                    window.location.search = target;
                } else {
                    filterTable.draw();
                }
            });

            // ==== Selection checkbox + Export ====
            var EXPORT_URL = @json(route('detail-sales.export'));
            var EXPORT_CSRF = @json(csrf_token());
            var EXPORT_TAB = @json($tab);

            // Baris yang sedang tampil di halaman pagination aktif (bukan seluruh hasil filter).
            // Dipakai agar "Check All" hanya menyeleksi halaman aktif.
            function currentPageRows() {
                return filterTable.rows({ page: 'current', search: 'applied' });
            }

            function syncVisibleChecks() {
                currentPageRows().every(function() {
                    var node = this.node();
                    if (!node) return;
                    var cb = node.querySelector('.row-check');
                    if (cb) cb.checked = selectedIds.has(Number(cb.value));
                });
            }

            function syncSelectAll() {
                var all = document.getElementById('select_all_rows');
                var total = 0, checked = 0;
                currentPageRows().every(function() {
                    var d = this.data();
                    if (!d) return;
                    total++;
                    if (selectedIds.has(d.id)) checked++;
                });
                if (total === 0) {
                    all.checked = false;
                    all.indeterminate = false;
                } else {
                    all.checked = checked === total;
                    all.indeterminate = checked > 0 && checked < total;
                }
            }

            function updateExportUI() {
                var count = selectedIds.size;
                var countEl = document.getElementById('export_count');
                var btn = document.getElementById('export_btn');
                var bulkBtn = document.getElementById('bulk_btn');
                var bulkCreateBtn = document.getElementById('bulk_create_btn');
                var bulkDeleteBtn = document.getElementById('bulk_delete_btn');
                var clearBtn = document.getElementById('clear_selection_btn');
                if (count > 0) {
                    countEl.classList.remove('hidden');
                    countEl.classList.add('flex');
                    countEl.textContent = count + ' data dipilih';
                    btn.disabled = false;
                    if (bulkBtn) bulkBtn.disabled = false;
                    if (bulkCreateBtn) bulkCreateBtn.disabled = false;
                    if (bulkDeleteBtn) bulkDeleteBtn.disabled = false;
                    if (clearBtn) {
                        clearBtn.classList.remove('hidden');
                        clearBtn.classList.add('inline-flex');
                    }
                } else {
                    countEl.classList.add('hidden');
                    countEl.classList.remove('flex');
                    btn.disabled = true;
                    if (bulkBtn) bulkBtn.disabled = true;
                    if (bulkCreateBtn) bulkCreateBtn.disabled = true;
                    if (bulkDeleteBtn) bulkDeleteBtn.disabled = true;
                    if (clearBtn) {
                        clearBtn.classList.add('hidden');
                        clearBtn.classList.remove('inline-flex');
                    }
                }
                syncSelectAll();
            }

            // Kosongkan semua pilihan tanpa reload.
            function clearSelection() {
                selectedIds.clear();
                syncVisibleChecks();
                updateExportUI();
            }

            var clearSelectionBtn = document.getElementById('clear_selection_btn');
            if (clearSelectionBtn) {
                clearSelectionBtn.addEventListener('click', clearSelection);
            }

            // Sinkronkan status header & checkbox tiap kali tabel digambar ulang
            // (pindah halaman, sorting, pencarian/filter, ubah jumlah per halaman).
            filterTable.on('draw.dt', function () {
                syncVisibleChecks();
                updateExportUI();
            });

            document.addEventListener('change', function(e) {
                var t = e.target;
                if (t.id === 'select_all_rows') {
                    // Hanya baris pada halaman aktif - halaman lain tidak terpengaruh.
                    currentPageRows().every(function() {
                        var d = this.data();
                        if (!d) return;
                        if (t.checked) selectedIds.add(d.id);
                        else selectedIds.delete(d.id);
                    });
                    syncVisibleChecks();
                    updateExportUI();
                    return;
                }
                if (t.classList && t.classList.contains('row-check')) {
                    var id = Number(t.value);
                    if (t.checked) selectedIds.add(id);
                    else selectedIds.delete(id);
                    updateExportUI();
                }
            });

            document.querySelectorAll('#export_btn ~ ul [data-format]').forEach(function(item) {
                item.addEventListener('click', function() {
                    var ids = Array.from(selectedIds);
                    if (!ids.length) return;

                    if (item.getAttribute('data-format') === 'xml_external') {
                        downloadExternalXml({ ids: ids });
                        return;
                    }

                    if (item.getAttribute('data-format') === 'xml_coretax') {
                        downloadCoretaxXml({ ids: ids });
                        return;
                    }

                    var form = document.createElement('form');
                    form.method = 'POST';
                    form.action = EXPORT_URL;
                    var add = function(name, value) {
                        var input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = name;
                        input.value = value;
                        form.appendChild(input);
                    };
                    add('_token', EXPORT_CSRF);
                    add('tab', EXPORT_TAB);
                    add('format', item.getAttribute('data-format'));
                    ids.forEach(function(id) { add('ids[]', id); });

                    if (document.activeElement && document.activeElement.blur) document.activeElement.blur();
                    document.body.appendChild(form);
                    form.submit();
                    form.remove();
                });
            });

            // ==== Bulk create SO / DO / INV untuk baris tab Internal yang dicentang ====
            var BULK_TYPE_LABEL = { so: 'SO', do: 'DO', inv: 'INV', chain: 'SO \u2192 DO \u2192 INV' };
            var BULK_TYPE_SEQ = { so: ['so'], do: ['do'], inv: ['inv'], chain: ['so', 'do', 'inv'] };
            var BULK_CREATE_CHUNK = 20;
            var bulkRunning = false;
            var bulkCancelRequested = false;

            function bulkSelectedDocs() {
                var api = filterTable;
                var seen = {};
                var docs = [];
                api.rows().every(function () {
                    var row = this.data();
                    if (!row || !selectedIds.has(Number(row.id))) return;
                    var doc = String(row.doc_number || '');
                    if (doc === '' || seen[doc]) return;
                    seen[doc] = true;
                    docs.push(doc);
                });
                return docs;
            }

            function bulkAddResult(icon, text) {
                var list = document.getElementById('bulk_progress_list');
                if (!list) return;
                var div = document.createElement('div');
                div.className = 'flex items-start gap-2';
                div.innerHTML = '<span>' + icon + '</span><span class="flex-1">' + escapeHtml(text) + '</span>';
                list.appendChild(div);
                list.scrollTop = list.scrollHeight;
            }

            window.closeBulkModal = function () {
                var dlg = document.getElementById('bulk_progress_modal');
                if (dlg && dlg.open) dlg.close();

                var wrap = document.getElementById('bulk_progress_wrap');
                if (wrap) wrap.hidden = true;
                var bar = document.getElementById('bulk_progress_bar');
                if (bar) bar.style.width = '0%';
                var stopBtn = document.getElementById('bulk_progress_stop');
                if (stopBtn) {
                    stopBtn.hidden = true;
                    stopBtn.disabled = false;
                    stopBtn.textContent = 'Stop';
                }
            };

            window.cancelBulkCreate = function () {
                bulkCancelRequested = true;
                var stopBtn = document.getElementById('bulk_progress_stop');
                if (stopBtn) {
                    stopBtn.disabled = true;
                    stopBtn.textContent = 'Menghentikan...';
                }
            };

            function bulkCreateExt(kind, source) {
                if (bulkRunning) return;
                var types = BULK_TYPE_SEQ[kind];
                if (!types) return;

                var docs = bulkSelectedDocs();
                if (!docs.length) {
                    importToast('error', 'Pilih minimal satu baris dulu.');
                    return;
                }

                var label = BULK_TYPE_LABEL[kind];
                askConfirm('Buat ' + label,
                    'Buat ' + label + ' untuk ' + docs.length + ' dokumen di Accurate?',
                    function () { runBulkCreate(docs, types, label, source); },
                    'Ya, Buat'
                );
            }

            function runBulkCreate(docs, types, label, source) {
                source = source || 'internal';
                bulkRunning = true;
                bulkCancelRequested = false;
                var dlg = document.getElementById('bulk_progress_modal');
                var list = document.getElementById('bulk_progress_list');
                var title = document.getElementById('bulk_progress_title');
                var text = document.getElementById('bulk_progress_text');
                var closeBtn = document.getElementById('bulk_progress_close');
                var stopBtn = document.getElementById('bulk_progress_stop');
                var wrap = document.getElementById('bulk_progress_wrap');
                var bar = document.getElementById('bulk_progress_bar');

                list.innerHTML = '';
                title.textContent = 'Bulk Create ' + label;
                text.textContent = 'Menyiapkan ' + docs.length + ' dokumen...';
                closeBtn.disabled = true;
                closeBtn.textContent = 'Selesai';
                if (wrap) wrap.hidden = false;
                if (bar) bar.style.width = '0%';
                if (stopBtn) {
                    stopBtn.hidden = false;
                    stopBtn.disabled = false;
                    stopBtn.textContent = 'Stop';
                }
                if (dlg && !dlg.open) dlg.showModal();

                var ok = 0, skipped = 0, failed = 0;
                var unitIssueFail = null;
                var timings = {};
                var current = docs.slice();
                var stopped = false;
                var stageLabel = '';
                var stageText = '';
                var stageStart = 0;
                var stageDone = 0;
                var stageTotal = 0;

                function stageLine() {
                    var sec = Math.round((Date.now() - stageStart) / 1000);
                    var pct = stageTotal ? Math.round((stageDone / stageTotal) * 100) : 0;
                    return stageText + ': ' + stageDone + '/' + stageTotal + ' dokumen (' + pct + '%) \u2014 ' + sec + ' dtk';
                }

                var stageTimer = setInterval(function () {
                    if (!stageText) return;
                    text.textContent = stageLine();
                }, 1000);

                function markChunkFailed(chunkDocs, reason) {
                    chunkDocs.forEach(function (doc) {
                        failed++;
                        bulkAddResult('\u274c', doc + ' ' + stageLabel + ': ' + reason);
                    });
                }

                // Kirim per BULK_CREATE_CHUNK dokumen supaya satu request tidak
                // berjalan menit-menitan (server dev hanya satu worker).
                async function runStage(i) {
                    if (i >= types.length || !current.length || stopped) return;

                    var type = types[i];
                    stageLabel = type.toUpperCase();
                    stageText = (types.length > 1 ? 'Tahap ' + (i + 1) + '/' + types.length + ' \u2014 ' : '')
                        + stageLabel;
                    stageStart = Date.now();
                    stageDone = 0;
                    stageTotal = current.length;
                    text.textContent = stageLine();
                    if (bar) bar.style.width = '0%';

                    var next = [];
                    var stageFailed = false;

                    for (var start = 0; start < current.length; start += BULK_CREATE_CHUNK) {
                        if (bulkCancelRequested) {
                            stopped = true;
                            break;
                        }

                        var chunkDocs = current.slice(start, start + BULK_CREATE_CHUNK);
                        var body = null;
                        var requestOk = false;

                        try {
                            var res = await fetch(CREATE_EXT_BULK_URL, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': EXPORT_XML_CSRF
                                },
                                body: JSON.stringify({ docs: chunkDocs, types: [type], source: source })
                            });
                            body = await res.json();
                            requestOk = res.ok && body && body.ok;
                        } catch (e) {
                            body = null;
                            requestOk = false;
                        }

                        if (!requestOk) {
                            markChunkFailed(chunkDocs, (body && body.message) || 'Gagal menghubungi server.');
                            stageFailed = true;
                            break;
                        }

                        timings[type] = (timings[type] || 0) + Number((body.timings && body.timings[type]) || 0);

                        var results = body.results || [];
                        var returned = {};

                        results.forEach(function (item) {
                            returned[item.doc] = true;

                            if (item.ok) {
                                if (item.already) {
                                    skipped++;
                                    bulkAddResult('\u23ed', item.doc + ' ' + stageLabel + ': sudah ada (' + item.number + ')');
                                } else {
                                    ok++;
                                    bulkAddResult('\u2705', item.doc + ' ' + stageLabel + ': ' + (item.number || '') + ' dibuat');
                                }

                                (item.notes || []).forEach(function (n) {
                                    bulkAddResult('\u2022', n);
                                });

                                next.push(item.doc);
                                markExtDocState(item.doc, type, true);
                            } else {
                                failed++;
                                bulkAddResult('\u274c', item.doc + ' ' + stageLabel + ': ' + (item.message || 'gagal'));

                                if (item.unit_issues && item.unit_issues.length && !unitIssueFail) {
                                    unitIssueFail = { doc: item.doc, type: type, issues: item.unit_issues };
                                }
                            }
                        });

                        // Dokumen yang tidak muncul di respons dihitung gagal agar tidak hilang.
                        chunkDocs.forEach(function (doc) {
                            if (!returned[doc]) {
                                failed++;
                                bulkAddResult('\u274c', doc + ' ' + stageLabel + ': respons Accurate tidak memuat dokumen ini.');
                            }
                        });

                        stageDone += chunkDocs.length;
                        if (bar) bar.style.width = Math.round((stageDone / stageTotal) * 100) + '%';
                        text.textContent = stageLine();

                        if (bulkCancelRequested) {
                            stopped = true;
                            break;
                        }

                        if (start + BULK_CREATE_CHUNK < current.length) await sleep(300);
                    }

                    if (stageFailed) {
                        current = [];
                        return;
                    }

                    // Hanya dokumen yang berhasil di tahap ini yang dilanjutkan.
                    current = next;
                    if (stopped) return;
                    await runStage(i + 1);
                }

                runStage(0).then(function () {
                    bulkRunning = false;
                    clearInterval(stageTimer);
                    stageText = '';
                    if (stopBtn) {
                        stopBtn.hidden = true;
                        stopBtn.disabled = false;
                        stopBtn.textContent = 'Stop';
                    }

                    var timingText = Object.keys(timings).map(function (t) {
                        return t.toUpperCase() + ' ' + ((timings[t] || 0) / 1000).toFixed(1) + 's';
                    }).join(', ');

                    text.textContent = (stopped ? 'Dihentikan. ' : 'Selesai: ')
                        + ok + ' berhasil, ' + skipped + ' sudah ada, ' + failed + ' gagal.'
                        + (stopped ? ' Sisa dokumen tidak diproses.' : '')
                        + (timingText ? ' (' + timingText + ')' : '');
                    closeBtn.disabled = false;
                    importToast((failed > 0 || stopped) ? 'error' : 'success',
                        'Bulk ' + label + ': ' + ok + ' berhasil, ' + skipped + ' sudah ada, ' + failed + ' gagal.'
                        + (stopped ? ' (dihentikan)' : ''));

                    // Semua sukses: bersihkan pilihan supaya tidak "nyangkut".
                    // Kalau ada yang gagal, pilihan disimpan untuk diulang.
                    if (!stopped && failed === 0) clearSelection();

                    if (unitIssueFail) {
                        closeBulkModal();
                        showUnitIssues('Satuan belum ada saat bulk ' + label, unitIssueFail.issues, unitIssueFail.doc, unitIssueFail.type);
                    }
                });
            }

            // ==== Bulk hapus data Accurate (INV -> DO -> SO) untuk baris terpilih ====
            window.bulkDeleteExt = function () {
                if (bulkRunning) return;

                var docs = bulkSelectedDocs();
                if (!docs.length) {
                    importToast('error', 'Pilih minimal satu baris dulu.');
                    return;
                }

                var shown = docs.slice(0, 5).join(', ');
                var rest = docs.length > 5 ? ' dan ' + (docs.length - 5) + ' lainnya' : '';

                askConfirm('Hapus data Accurate',
                    'Hapus data Accurate untuk ' + docs.length + ' dokumen' + accurateLabel() + '?\n'
                        + shown + rest
                        + '\n\nUrutan: INV → DO → SO. Penghapusan di Accurate tidak bisa dibatalkan; data di tab External tidak dihapus.',
                    function () { runBulkDelete(docs); },
                    'Ya, Hapus',
                    true
                );
            };

            function runBulkDelete(docs) {
                bulkRunning = true;
                var dlg = document.getElementById('bulk_progress_modal');
                var list = document.getElementById('bulk_progress_list');
                var title = document.getElementById('bulk_progress_title');
                var text = document.getElementById('bulk_progress_text');
                var closeBtn = document.getElementById('bulk_progress_close');

                list.innerHTML = '';
                title.textContent = 'Bulk Hapus data Accurate';
                text.textContent = 'Menyiapkan ' + docs.length + ' dokumen...';
                closeBtn.disabled = true;
                closeBtn.textContent = 'Selesai';
                if (dlg && !dlg.open) dlg.showModal();

                var ok = 0, skipped = 0, failed = 0;
                var total = docs.length;
                var step = 0;

                function nextDoc(i) {
                    if (i >= docs.length) return Promise.resolve();

                    var doc = docs[i];
                    step++;
                    text.textContent = 'Menghapus data Accurate ' + step + '/' + total + ' \u2014 ' + doc;

                    return fetch(DELETE_EXT_CHAIN_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': EXPORT_XML_CSRF
                        },
                        body: JSON.stringify({ doc_number: doc })
                    })
                        .then(function (res) {
                            return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                        })
                        .then(function (r) {
                            if (r.body && r.body.ext) applyExtFlags(doc, r.body.ext);

                            if (r.ok && r.body.ok) {
                                var removed = (r.body.results || [])
                                    .filter(function (x) { return !x.skipped; })
                                    .map(function (x) { return String(x.type || '').toUpperCase(); });

                                if (removed.length) {
                                    ok++;
                                    bulkAddResult('\u2705', doc + ': ' + removed.join(' + ') + ' dihapus');
                                } else {
                                    skipped++;
                                    bulkAddResult('\u23ed', doc + ': tidak ada dokumen');
                                }
                                return;
                            }

                            failed++;
                            bulkAddResult('\u274c', doc + ': ' + ((r.body && r.body.message) || 'gagal'));
                        })
                        .catch(function () {
                            failed++;
                            bulkAddResult('\u274c', doc + ': gagal menghubungi server');
                        })
                        .then(function () { return new Promise(function (resolve) { setTimeout(resolve, 300); }); })
                        .then(function () { return nextDoc(i + 1); });
                }

                nextDoc(0).then(function () {
                    bulkRunning = false;
                    text.textContent = 'Selesai: ' + ok + ' dihapus di Accurate, ' + skipped + ' tidak ada, ' + failed + ' gagal. Data tab External tidak diubah.';
                    closeBtn.disabled = false;
                    importToast(failed > 0 ? 'error' : 'success',
                        'Bulk Hapus Accurate: ' + ok + ' dihapus, ' + skipped + ' tidak ada, ' + failed + ' gagal.');

                    if (failed === 0) clearSelection();
                });
            }

            document.querySelectorAll('#bulk_create_btn ~ ul [data-bulk-create]').forEach(function (item) {
                item.addEventListener('click', function () {
                    bulkCreateExt(item.getAttribute('data-bulk-create'), item.getAttribute('data-source'));
                });
            });

            // Aksi massal "Action" (external): ubah/kembalikan status FP utk baris terpilih.
            document.querySelectorAll('#bulk_btn ~ ul [data-bulk]').forEach(function(item) {
                item.addEventListener('click', function() {
                    var ids = Array.from(selectedIds);
                    if (!ids.length) return;
                    var mode = item.getAttribute('data-bulk');
                    var status = (mode === 'clear') ? '' : 'gung_gung';
                    fetch(FP_STATUS_URL, {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': EXPORT_CSRF
                        },
                        body: JSON.stringify({ ids: ids, status: status })
                    })
                        .then(function (res) {
                            return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                        })
                        .then(function (r) {
                            if (!r.ok) {
                                importToast('error', (r.body && r.body.message) || 'Gagal mengubah status faktur pajak.');
                                return;
                            }
                            importToast('success', mode === 'clear'
                                ? ids.length + ' baris: status FP dikembalikan ke "fp belum ada".'
                                : ids.length + ' baris: status FP diubah ke Gung Gung.');
                            markFpStatus(ids, status);
                        })
                        .catch(function () {
                            importToast('error', 'Gagal mengubah status faktur pajak.');
                        });
                });
            });

            // ==== Refresh tab External: tarik SO/DO/INV dari Accurate per periode ====
            var REFRESH_PREPARE_URL = @json(route('detail-sales.refresh-ext.prepare'));
            var REFRESH_CHUNK_URL = @json(route('detail-sales.refresh-ext.chunk'));

            function formatCount(value) {
                return new Intl.NumberFormat('id-ID').format(Number(value || 0));
            }

            function sleep(ms) {
                return new Promise(function (resolve) { setTimeout(resolve, ms); });
            }

            function refreshPost(url, payload) {
                return fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': EXPORT_XML_CSRF
                    },
                    body: JSON.stringify(payload)
                }).then(function (res) {
                    return res.json().then(function (j) { return { ok: res.ok, body: j }; });
                });
            }

            function toIsoDate(date) {
                var m = String(date.getMonth() + 1).padStart(2, '0');
                var d = String(date.getDate()).padStart(2, '0');
                return date.getFullYear() + '-' + m + '-' + d;
            }

            window.openRefreshModal = function () {
                var now = new Date();
                var from = document.getElementById('refresh_from');
                var to = document.getElementById('refresh_to');
                if (from && !from.value) from.value = toIsoDate(new Date(now.getFullYear(), now.getMonth(), 1));
                if (to && !to.value) to.value = toIsoDate(now);
                document.getElementById('refresh_error').textContent = '';
                document.getElementById('refresh_modal').showModal();
            };

            function updateRefreshProgress(el, done, total) {
                var pct = total > 0 ? Math.min(100, Math.round(done * 100 / total)) : 0;
                el.textContent = formatCount(done) + ' data dari ' + formatCount(total) + ' data (' + pct + '%)';
            }

            // Setelah refresh, buka tab external dengan filter bulan/tahun periode yang ditarik
            // supaya data baru langsung terlihat.
            function refreshReloadUrl(from, to) {
                var params = new URLSearchParams(window.location.search);
                params.set('tab', 'external');

                var start = new Date(from + 'T00:00:00');
                var end = new Date(to + 'T00:00:00');
                var months = [];
                var years = [];
                var cur = new Date(start.getFullYear(), start.getMonth(), 1);
                var last = new Date(end.getFullYear(), end.getMonth(), 1);

                while (cur <= last && months.length < 240) {
                    var m = cur.getMonth() + 1;
                    var y = cur.getFullYear();
                    if (months.indexOf(m) === -1) months.push(m);
                    if (years.indexOf(y) === -1) years.push(y);
                    cur.setMonth(cur.getMonth() + 1);
                }

                if (months.length) {
                    params.set('bulan', months.join(','));
                    params.set('tahun', years.join(','));
                } else {
                    params.delete('bulan');
                    params.delete('tahun');
                }

                return window.location.pathname + '?' + params.toString();
            }

            window.startRefreshExternal = async function () {
                if (bulkRunning) return;

                var from = document.getElementById('refresh_from').value;
                var to = document.getElementById('refresh_to').value;
                var err = document.getElementById('refresh_error');

                if (!from || !to) {
                    err.textContent = 'Isi tanggal mulai dan tanggal sampai.';
                    return;
                }
                if (from > to) {
                    err.textContent = 'Tanggal mulai tidak boleh melebihi tanggal sampai.';
                    return;
                }

                var submit = document.getElementById('refresh_submit');
                submit.disabled = true;
                err.textContent = '';

                var dlg = document.getElementById('bulk_progress_modal');
                var list = document.getElementById('bulk_progress_list');
                var title = document.getElementById('bulk_progress_title');
                var text = document.getElementById('bulk_progress_text');
                var closeBtn = document.getElementById('bulk_progress_close');

                document.getElementById('refresh_modal').close();
                bulkRunning = true;
                list.innerHTML = '';
                title.textContent = 'Refresh Data Accurate';
                text.textContent = 'Menghitung total data di Accurate...';
                closeBtn.disabled = true;
                closeBtn.textContent = 'Selesai';
                if (dlg && !dlg.open) dlg.showModal();

                try {
                    var prep = await refreshPost(REFRESH_PREPARE_URL, { date_from: from, date_to: to });
                    if (!prep.ok || !prep.body.ok) {
                        throw new Error((prep.body && prep.body.message) || 'Gagal menghitung data di Accurate.');
                    }

                    var counts = prep.body.counts || {};
                    var total = Number(prep.body.total || 0);
                    var done = 0, imported = 0, skipped = 0, failed = 0;

                    if (total === 0) {
                        text.textContent = 'Tidak ada dokumen pada periode ini.';
                        closeBtn.disabled = false;
                        importToast('success', 'Tidak ada dokumen di Accurate pada periode tersebut.');
                        return;
                    }

                    var types = [['so', 'SO'], ['do', 'DO'], ['inv', 'INV']];

                    for (var t = 0; t < types.length; t++) {
                        var type = types[t][0];
                        var label = types[t][1];
                        var typeTotal = Number(counts[type] || 0);
                        if (!typeTotal) continue;

                        bulkAddResult('\u23f3', label + ': ' + formatCount(typeTotal) + ' dokumen akan dicek');
                        var page = 1;

                        while (true) {
                            var res = await refreshPost(REFRESH_CHUNK_URL, {
                                date_from: from,
                                date_to: to,
                                type: type,
                                page: page
                            });

                            if (!res.ok || !res.body.ok) {
                                throw new Error((res.body && res.body.message) || ('Gagal mengambil ' + label + ' halaman ' + page + '.'));
                            }

                            var b = res.body;
                            done += Number(b.processed || 0);
                            imported += Number(b.imported || 0);
                            skipped += Number(b.skipped || 0);
                            failed += Number(b.failed || 0);
                            updateRefreshProgress(text, Math.min(done, total), total);

                            var summary = label + ' hal. ' + page + ': ' + formatCount(b.imported) + ' baru, '
                                + formatCount(b.skipped) + ' sudah tercatat';
                            if (b.failed) summary += ', ' + formatCount(b.failed) + ' gagal';
                            bulkAddResult(b.imported ? '\u2705' : '\u23ed', summary);
                            (b.errors || []).forEach(function (e) { bulkAddResult('\u274c', e); });

                            if (!b.has_more) break;
                            page++;
                            await sleep(300);
                        }
                    }

                    text.textContent = 'Selesai: ' + formatCount(imported) + ' baru, ' + formatCount(skipped)
                        + ' sudah tercatat, ' + formatCount(failed) + ' gagal dari ' + formatCount(total) + ' data.';
                    closeBtn.disabled = false;
                    closeBtn.textContent = 'Selesai';
                    importToast(failed > 0 ? 'error' : 'success',
                        'Refresh: ' + formatCount(imported) + ' baru, ' + formatCount(skipped)
                        + ' sudah tercatat, ' + formatCount(failed) + ' gagal.');

                    setTimeout(function () { window.location.href = refreshReloadUrl(from, to); }, 2000);
                } catch (e) {
                    text.textContent = 'Gagal: ' + e.message;
                    closeBtn.disabled = false;
                    closeBtn.textContent = 'Tutup';
                    importToast('error', e.message);
                } finally {
                    bulkRunning = false;
                    submit.disabled = false;
                }
            };

            // ==== Cek massal status SO/DO/INV (tab internal) ====
            var CHECK_EXT_CHUNK_URL = @json(route('detail-sales.check-ext.chunk'));
            var CHECK_EXT_FILTER_BULAN = @json(array_values($filterBulan));
            var CHECK_EXT_FILTER_TAHUN = @json(array_values($filterTahun));

            function checkExtDefaultRange() {
                var bulan = CHECK_EXT_FILTER_BULAN || [];
                var tahun = CHECK_EXT_FILTER_TAHUN || [];
                if (bulan.length === 1 && tahun.length === 1) {
                    var y = Number(tahun[0]);
                    var m = Number(bulan[0]);
                    return [
                        toIsoDate(new Date(y, m - 1, 1)),
                        toIsoDate(new Date(y, m, 0))
                    ];
                }
                var now = new Date();
                return [
                    toIsoDate(new Date(now.getFullYear(), now.getMonth(), 1)),
                    toIsoDate(new Date(now.getFullYear(), now.getMonth() + 1, 0))
                ];
            }

            window.openCheckExtModal = function () {
                var f = document.getElementById('check_ext_from');
                var t = document.getElementById('check_ext_to');
                var range = checkExtDefaultRange();
                if (f && !f.value) f.value = range[0];
                if (t && !t.value) t.value = range[1];
                document.getElementById('check_ext_error').textContent = '';
                document.getElementById('check_ext_modal').showModal();
            };

            function checkExtReloadUrl(from, to) {
                var params = new URLSearchParams(window.location.search);
                params.set('tab', 'internal');

                var start = new Date(from + 'T00:00:00');
                var end = new Date(to + 'T00:00:00');
                var months = [];
                var years = [];
                var cur = new Date(start.getFullYear(), start.getMonth(), 1);
                var last = new Date(end.getFullYear(), end.getMonth(), 1);

                while (cur <= last && months.length < 240) {
                    var m = cur.getMonth() + 1;
                    var y = cur.getFullYear();
                    if (months.indexOf(m) === -1) months.push(m);
                    if (years.indexOf(y) === -1) years.push(y);
                    cur.setMonth(cur.getMonth() + 1);
                }

                if (months.length) {
                    params.set('bulan', months.join(','));
                    params.set('tahun', years.join(','));
                } else {
                    params.delete('bulan');
                    params.delete('tahun');
                }

                return window.location.pathname + '?' + params.toString();
            }

            window.startCheckExtBulk = async function () {
                if (bulkRunning) return;

                var from = document.getElementById('check_ext_from').value;
                var to = document.getElementById('check_ext_to').value;
                var err = document.getElementById('check_ext_error');

                if (!from || !to) {
                    err.textContent = 'Isi tanggal mulai dan tanggal sampai.';
                    return;
                }
                if (from > to) {
                    err.textContent = 'Tanggal mulai tidak boleh melebihi tanggal sampai.';
                    return;
                }

                var submit = document.getElementById('check_ext_submit');
                submit.disabled = true;
                err.textContent = '';

                var dlg = document.getElementById('bulk_progress_modal');
                var list = document.getElementById('bulk_progress_list');
                var title = document.getElementById('bulk_progress_title');
                var text = document.getElementById('bulk_progress_text');
                var closeBtn = document.getElementById('bulk_progress_close');

                document.getElementById('check_ext_modal').close();
                bulkRunning = true;
                list.innerHTML = '';
                title.textContent = 'Cek Status SO/DO/INV';
                text.textContent = 'Menghitung total data di Accurate...';
                closeBtn.disabled = true;
                closeBtn.textContent = 'Selesai';
                if (dlg && !dlg.open) dlg.showModal();

                try {
                    var prep = await refreshPost(REFRESH_PREPARE_URL, { date_from: from, date_to: to });
                    if (!prep.ok || !prep.body.ok) {
                        throw new Error((prep.body && prep.body.message) || 'Gagal menghitung data di Accurate.');
                    }

                    var counts = prep.body.counts || {};
                    var total = Number(prep.body.total || 0);
                    var done = 0;
                    var matched = 0, created = 0, updated = 0, unchanged = 0;

                    if (total === 0) {
                        text.textContent = 'Tidak ada dokumen pada periode ini.';
                        closeBtn.disabled = false;
                        importToast('success', 'Tidak ada dokumen di Accurate pada periode tersebut.');
                        return;
                    }

                    var types = [['so', 'SO'], ['do', 'DO'], ['inv', 'INV']];

                    for (var t = 0; t < types.length; t++) {
                        var type = types[t][0];
                        var label = types[t][1];
                        var typeTotal = Number(counts[type] || 0);

                        if (!typeTotal) {
                            bulkAddResult('\u23ed', label + ': tidak ada dokumen di Accurate');
                            continue;
                        }

                        bulkAddResult('\u23f3', label + ': ' + formatCount(typeTotal) + ' dokumen akan dicek');
                        var page = 1;

                        while (true) {
                            var res = await refreshPost(CHECK_EXT_CHUNK_URL, {
                                date_from: from,
                                date_to: to,
                                type: type,
                                page: page
                            });

                            if (!res.ok || !res.body.ok) {
                                throw new Error((res.body && res.body.message) || ('Gagal mengambil ' + label + ' halaman ' + page + '.'));
                            }

                            var b = res.body;
                            done += Number(b.processed || 0);
                            matched += Number(b.matched || 0);
                            created += Number(b.created || 0);
                            updated += Number(b.updated || 0);
                            unchanged += Number(b.unchanged || 0);
                            updateRefreshProgress(text, Math.min(done, total), total);

                            var summary = label + ' hal. ' + page + ': ' + formatCount(b.matched) + ' cocok';
                            if (b.created) summary += ', ' + formatCount(b.created) + ' baru';
                            if (b.updated) summary += ', ' + formatCount(b.updated) + ' diperbarui';
                            if (b.unchanged) summary += ', ' + formatCount(b.unchanged) + ' tetap';
                            bulkAddResult((b.created || b.updated) ? '\u2705' : '\u23ed', summary);

                            if (!b.has_more) break;
                            page++;
                            await sleep(150);
                        }
                    }

                    text.textContent = 'Selesai: ' + formatCount(matched) + ' cocok dari ' + formatCount(total)
                        + ' dokumen Accurate (' + formatCount(created) + ' baru, '
                        + formatCount(updated) + ' diperbarui, ' + formatCount(unchanged) + ' tetap).';
                    closeBtn.disabled = false;
                    closeBtn.textContent = 'Selesai';
                    importToast((created + updated) > 0 ? 'success' : 'warning',
                        'Cek status: ' + formatCount(created) + ' baru, ' + formatCount(updated)
                        + ' diperbarui, ' + formatCount(unchanged) + ' tetap.');

                    setTimeout(function () { window.location.href = checkExtReloadUrl(from, to); }, 2000);
                } catch (e) {
                    text.textContent = 'Gagal: ' + e.message;
                    closeBtn.disabled = false;
                    closeBtn.textContent = 'Tutup';
                    importToast('error', e.message);
                } finally {
                    bulkRunning = false;
                    submit.disabled = false;
                }
            };

            // Tutup action menu saat DataTable redraw + sinkronkan checkbox dgn Set
            $('#detail-sales-table').on('draw.dt', function() {
                closeActionMenu();
                syncVisibleChecks();
                syncSelectAll();
            });
        });
    </script>
    @endpush
</x-layouts.app>
