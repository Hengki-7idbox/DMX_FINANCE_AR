<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Supplier / Vendor" description="Manage your suppliers and vendors">
            <x-button variant="outline" onclick="openSupplierModal('xml')">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M9 19l3 3m0 0l3-3m-3 3V10" />
                </svg>
                Import XML
            </x-button>
            <x-button variant="outline" onclick="openSupplierModal('excel')">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Import Excel
            </x-button>
            @if($tab === 'external')
                <x-button variant="outline" onclick="openSupplierSync()">
                    <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    Update dari Accurate
                </x-button>
            @endif
            <x-button href="{{ route('suppliers.create', ['tab' => $tab]) }}">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Tambah Supplier
            </x-button>
            <x-button variant="destructive" onclick="document.getElementById('clear_modal').showModal()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
                Clear Data
            </x-button>
        </x-page-header>
    </x-slot>

    {{-- Tabs Internal / External --}}
    <div class="mb-4 flex gap-1 rounded-lg border border-border bg-card p-1 w-fit">
        <a href="{{ route('suppliers.index', ['tab' => 'internal']) }}"
           class="rounded-md px-4 py-2 text-sm font-medium transition-colors {{ $tab === 'internal' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            Supplier Internal
        </a>
        <a href="{{ route('suppliers.index', ['tab' => 'external']) }}"
           class="rounded-md px-4 py-2 text-sm font-medium transition-colors {{ $tab === 'external' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            Supplier External
        </a>
    </div>

    @if(session('success'))
        <x-alert type="success" class="mb-4">
            {{ session('success') }}
        </x-alert>
    @endif

    @if(session('error'))
        <x-alert type="error" class="mb-4">
            {{ session('error') }}
        </x-alert>
    @endif

    @unless($tab === 'external')
        <x-alert type="info" class="mb-4">
            Tombol <strong>Update dari Accurate</strong> hanya tersedia di tab External.
            Untuk tab Internal, gunakan Import Excel atau Import XML.
        </x-alert>
    @endunless

    {{-- Table --}}
    <x-card>
        <div class="relative w-full overflow-auto">
            <table id="suppliers-table" class="w-full caption-bottom text-sm">
                <thead class="border-b border-border">
                    <tr>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Source</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Kategori</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Kode</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Nama</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Mata Uang</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Termin</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Saldo</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Status</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($suppliers as $supplier)
                        <tr class="border-b border-border transition-colors hover:bg-accent/50">
                            <td class="p-4">
                                <x-badge :type="$supplier->source_type === 'external' ? 'info' : 'warning'">
                                    {{ strtoupper($supplier->source_type) }}
                                </x-badge>
                            </td>
                            <td class="p-4 text-muted-foreground">
                                {{ $supplier->category ?? '-' }}
                                @if($supplier->accurate_category)
                                    <div class="text-xs text-tertiary">{{ $supplier->accurate_category }}</div>
                                @endif
                            </td>
                            <td class="p-4 text-foreground">{{ $supplier->supplier_code }}</td>
                            <td class="p-4">
                                <div>
                                    <div class="font-medium text-foreground">{{ $supplier->supplier_name }}</div>
                                    <div class="text-sm text-muted-foreground">
                                        {{ $supplier->contact ?: $supplier->email }}
                                    </div>
                                </div>
                            </td>
                            <td class="p-4 text-muted-foreground">{{ $supplier->currency }}</td>
                            <td class="p-4 text-muted-foreground">{{ $supplier->paymentTerm->term_name ?? '-' }}</td>
                            <td class="p-4 font-medium text-foreground">
                                {{ $supplier->currency === 'IDR' ? 'Rp ' : '' }}{{ number_format((float) $supplier->balance, 0, ',', '.') }}
                            </td>
                            <td class="p-4">
                                <x-badge :type="$supplier->status === 'ACTIVE' ? 'success' : 'secondary'">
                                    {{ $supplier->status }}
                                </x-badge>
                            </td>
                            <td class="p-4">
                                <div class="flex items-center gap-2">
                                    <x-button href="{{ route('suppliers.show', ['supplier' => $supplier, 'tab' => $tab]) }}" variant="ghost" size="icon">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </x-button>
                                    <x-button href="{{ route('suppliers.edit', ['supplier' => $supplier, 'tab' => $tab]) }}" variant="ghost" size="icon">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </x-button>
                                    <x-button onclick="openDeleteModal('{{ route('suppliers.destroy', ['supplier' => $supplier, 'tab' => $tab]) }}')" variant="ghost" size="icon">
                                        <svg class="h-4 w-4 text-destructive" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </x-button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-card>

    {{-- Import XML Modal --}}
    <dialog id="import_xml_modal" class="modal">
        <div class="modal-box max-w-2xl">
            <h3 class="font-bold text-lg text-foreground">Import Supplier dari XML</h3>

            <div id="xml_step_form">
                <p class="py-2 text-sm text-muted-foreground">
                    Upload file XML vendor hasil export Accurate Desktop. Data yang berbeda akan
                    <strong>ditimpa dengan data XML</strong>; supplier yang tidak ada di XML tidak dihapus.
                </p>

                <div class="mb-3">
                    <p class="mb-2 text-xs font-medium uppercase tracking-wide text-tertiary">Tab tujuan import</p>
                    <div class="flex gap-1 rounded-lg border border-border bg-background p-1 w-fit">
                        <button type="button" id="xml_tab_internal" onclick="setSourceType('xml', 'internal')"
                                class="rounded-md px-4 py-1.5 text-sm font-medium transition-colors">Internal</button>
                        <button type="button" id="xml_tab_external" onclick="setSourceType('xml', 'external')"
                                class="rounded-md px-4 py-1.5 text-sm font-medium transition-colors">External</button>
                    </div>
                </div>

                <div class="py-2">
                    <label for="xml_file" class="block text-sm font-medium text-muted-foreground mb-2">File XML</label>
                    <input type="file" id="xml_file" accept=".xml,application/xml,text/xml"
                           class="block w-full text-sm text-muted-foreground file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary file:text-primary-foreground hover:file:bg-primary/90 cursor-pointer" />
                    <p class="mt-3 text-xs text-tertiary">
                        Target aktif: <strong id="xml_target_label" class="uppercase">INTERNAL</strong>.
                        Contoh: <code>Vendor supplier.xml</code> (internal) / <code>Vendor.xml</code> (external).
                    </p>
                </div>

                <div class="modal-action">
                    <button type="button" class="btn btn-primary" id="xml_start_btn" onclick="startFileImport('xml')">Upload &amp; Import</button>
                    <button type="button" class="btn btn-ghost" onclick="closeSupplierModal('xml')">Batal</button>
                </div>
            </div>

            @include('suppliers._progress', ['prefix' => 'xml'])
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    {{-- Import Excel Modal --}}
    <dialog id="import_excel_modal" class="modal">
        <div class="modal-box max-w-2xl">
            <h3 class="font-bold text-lg text-foreground">Import Supplier dari Excel</h3>

            <div id="excel_step_form">
                <p class="py-2 text-sm text-muted-foreground">
                    Upload file <strong>Daftar Pemasok</strong> hasil download Accurate Online (.xlsx).
                    Header dibaca berdasarkan nama kolom, jadi urutan kolom boleh berubah.
                    Data yang berbeda akan ditimpa; supplier yang tidak ada di file tidak dihapus.
                </p>

                <div class="mb-3">
                    <p class="mb-2 text-xs font-medium uppercase tracking-wide text-tertiary">Tab tujuan import</p>
                    <div class="flex gap-1 rounded-lg border border-border bg-background p-1 w-fit">
                        <button type="button" id="excel_tab_internal" onclick="setSourceType('excel', 'internal')"
                                class="rounded-md px-4 py-1.5 text-sm font-medium transition-colors">Internal</button>
                        <button type="button" id="excel_tab_external" onclick="setSourceType('excel', 'external')"
                                class="rounded-md px-4 py-1.5 text-sm font-medium transition-colors">External</button>
                    </div>
                </div>

                <div class="py-2">
                    <label for="excel_file" class="block text-sm font-medium text-muted-foreground mb-2">File Excel</label>
                    <input type="file" id="excel_file" accept=".xlsx,.xls"
                           class="block w-full text-sm text-muted-foreground file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary file:text-primary-foreground hover:file:bg-primary/90 cursor-pointer" />
                    <p class="mt-3 text-xs text-tertiary">
                        Target aktif: <strong id="excel_target_label" class="uppercase">INTERNAL</strong>.
                        Format: sheet <code>Daftar Pemasok</code> dari Accurate Online.
                    </p>
                </div>

                <div class="modal-action">
                    <button type="button" class="btn btn-primary" onclick="startFileImport('excel')">Upload &amp; Import</button>
                    <button type="button" class="btn btn-ghost" onclick="closeSupplierModal('excel')">Batal</button>
                </div>
            </div>

            @include('suppliers._progress', ['prefix' => 'excel'])
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    {{-- Sync Accurate Modal (hanya tab External) --}}
    @if($tab === 'external')
    <dialog id="sync_modal" class="modal">
        <div class="modal-box max-w-2xl">
            <h3 class="font-bold text-lg text-foreground">Update Supplier External dari Accurate</h3>

            <div id="sync_step_intro">
                <p class="py-2 text-sm text-muted-foreground">
                    Menarik seluruh vendor dari Accurate Online ke tab <strong>External</strong>.
                    Proses membaca daftar lalu detail tiap vendor; perkiraan 40–60 detik untuk
                    sekitar 535 vendor. Data lokal yang sudah ada akan diperbarui, dan vendor
                    yang tidak ada di Accurate tidak dihapus.
                </p>
                <div class="modal-action">
                    <button type="button" class="btn btn-primary" id="sync_start_btn" onclick="startAccurateSync()">Mulai Update</button>
                    <button type="button" class="btn btn-ghost" onclick="closeSupplierModal('sync')">Batal</button>
                </div>
            </div>

            @include('suppliers._progress', ['prefix' => 'sync', 'failed' => true])
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>
    @endif

    {{-- Clear Data Modal --}}
    <dialog id="clear_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Hapus Semua Data?</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Semua supplier di tab <strong>{{ $tab }}</strong> ({{ number_format($suppliers->count()) }} baris)
                akan dihapus permanen. Data di tab lain tidak terpengaruh.
            </p>
            <div class="modal-action">
                <form action="{{ route('suppliers.clear') }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <button type="submit" class="btn btn-error">Ya, Hapus</button>
                </form>
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('clear_modal').close()">Batal</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    {{-- Delete Modal --}}
    <dialog id="delete_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Konfirmasi Hapus</h3>
            <p class="py-4 text-muted-foreground">Apakah Anda yakin ingin menghapus data ini? Tindakan ini tidak dapat dibatalkan.</p>
            <div class="modal-action">
                <form id="delete-form" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-error">Hapus</button>
                </form>
                <button class="btn btn-ghost" onclick="document.getElementById('delete_modal').close()">Batal</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            $('#suppliers-table').DataTable({
                pageLength: 25,
                order: [],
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
        });

        function openDeleteModal(url) {
            document.getElementById('delete-form').action = url;
            document.getElementById('delete_modal').showModal();
        }

        var SUPPLIER_TAB = @json($tab);

        var IMPORTS = {
            xml: {
                modal: 'import_xml_modal',
                initUrl: @json(route('suppliers.import-xml.init')),
                chunkUrl: @json(route('suppliers.import-xml.chunk')),
                finishUrl: @json(route('suppliers.import-xml.finish')),
                itemLabel: 'vendor',
                sourceType: SUPPLIER_TAB,
                token: null,
                busy: false
            },
            excel: {
                modal: 'import_excel_modal',
                initUrl: @json(route('suppliers.import-excel.init')),
                chunkUrl: @json(route('suppliers.import-excel.chunk')),
                finishUrl: @json(route('suppliers.import-excel.finish')),
                itemLabel: 'vendor',
                sourceType: SUPPLIER_TAB,
                token: null,
                busy: false
            }
        };

        var SYNC = {
            initUrl: @json(route('suppliers.sync-accurate.init')),
            chunkUrl: @json(route('suppliers.sync-accurate.chunk')),
            finishUrl: @json(route('suppliers.sync-accurate.finish')),
            token: null,
            busy: false
        };

        function supplierCsrf() {
            var meta = document.querySelector('meta[name="csrf-token"]');

            return meta ? meta.getAttribute('content') : '';
        }

        function supplierModal(id) {
            return document.getElementById(id);
        }

        function setSourceType(kind, type) {
            var state = IMPORTS[kind];
            if (!state || state.busy) return;

            state.sourceType = type === 'external' ? 'external' : 'internal';

            var active = 'rounded-md px-4 py-1.5 text-sm font-medium transition-colors bg-primary text-primary-foreground';
            var idle = 'rounded-md px-4 py-1.5 text-sm font-medium transition-colors text-muted-foreground hover:bg-accent hover:text-foreground';

            var internalBtn = document.getElementById(kind + '_tab_internal');
            var externalBtn = document.getElementById(kind + '_tab_external');
            var label = document.getElementById(kind + '_target_label');

            if (internalBtn) internalBtn.className = state.sourceType === 'internal' ? active : idle;
            if (externalBtn) externalBtn.className = state.sourceType === 'external' ? active : idle;
            if (label) label.textContent = state.sourceType.toUpperCase();
        }

        function showStep(prefix, step) {
            ['form', 'progress', 'result', 'error'].forEach(function (name) {
                var el = document.getElementById(prefix + '_step_' + name);
                if (el) el.classList.toggle('hidden', name !== step);
            });
            if (prefix === 'sync') {
                var intro = document.getElementById('sync_step_intro');
                if (intro) intro.classList.toggle('hidden', step !== 'intro');
            }
        }

        function setBusy(state, busy) {
            state.busy = busy;

            var backdrop = document.querySelector('#' + state.modal + ' > form.modal-backdrop');
            if (backdrop) backdrop.style.display = busy ? 'none' : '';
        }

        function setProgress(prefix, percent, phase) {
            percent = Math.max(0, Math.min(100, Math.round(percent)));

            var bar = document.getElementById(prefix + '_bar');
            var label = document.getElementById(prefix + '_percent');
            var phaseEl = document.getElementById(prefix + '_phase');

            if (bar) bar.style.width = percent + '%';
            if (label) label.textContent = percent + '%';
            if (phaseEl && phase) phaseEl.textContent = phase;
        }

        function setCounts(prefix, counts) {
            counts = counts || {};

            ['created', 'updated', 'unchanged', 'skipped', 'failed'].forEach(function (key) {
                var el = document.getElementById(prefix + '_count_' + key);
                if (el) el.textContent = counts[key] || 0;
            });
        }

        function failImport(prefix, message) {
            var el = document.getElementById(prefix + '_error_text');
            if (el) {
                el.textContent = message + ' Data yang sudah diproses tetap tersimpan; aman mengulang file yang sama.';
            }
            showStep(prefix, 'error');
        }

        function openSupplierModal(kind) {
            var state = IMPORTS[kind];
            if (!state) return;

            state.token = null;
            var file = document.getElementById(kind + '_file');
            if (file) file.value = '';

            setCounts(kind, {});
            setProgress(kind, 0, kind === 'xml' ? 'Mengunggah file...' : 'Membaca file Excel...');
            showStep(kind, 'form');
            setSourceType(kind, SUPPLIER_TAB);
            supplierModal(state.modal).showModal();
        }

        function closeSupplierModal(kind) {
            if (kind === 'sync') {
                if (SYNC.busy) return;
                supplierModal('sync_modal').close();
                return;
            }

            var state = IMPORTS[kind];
            if (!state || state.busy) return;

            supplierModal(state.modal).close();
        }

        function uploadFile(url, formData, onProgress) {
            return new Promise(function (resolve, reject) {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', url);
                xhr.setRequestHeader('X-CSRF-TOKEN', supplierCsrf());
                xhr.setRequestHeader('Accept', 'application/json');

                xhr.upload.onprogress = function (event) {
                    if (event.lengthComputable && onProgress) onProgress(event.loaded / event.total);
                };

                xhr.onload = function () {
                    var data = {};
                    try { data = JSON.parse(xhr.responseText || '{}'); } catch (e) { /* ignore */ }

                    if (xhr.status >= 200 && xhr.status < 300) {
                        resolve(data);
                    } else {
                        reject(new Error(data.message || ('Upload gagal (HTTP ' + xhr.status + ').')));
                    }
                };

                xhr.onerror = function () {
                    reject(new Error('Tidak bisa menghubungi server.'));
                };

                xhr.send(formData);
            });
        }

        async function postJson(url, payload) {
            var response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': supplierCsrf()
                },
                body: JSON.stringify(payload)
            });

            var data = {};
            try { data = await response.json(); } catch (e) { /* ignore */ }

            if (!response.ok) {
                throw new Error(data.message || ('Permintaan gagal (HTTP ' + response.status + ').'));
            }

            return data;
        }

        function renderResult(prefix, summary, itemLabel) {
            var counts = summary.counts || {};
            var created = counts.created || 0;
            var updated = counts.updated || 0;
            var unchanged = counts.unchanged || 0;
            var skipped = counts.skipped || 0;
            var failed = counts.failed || 0;
            var changed = created + updated;

            ['created', 'updated', 'unchanged', 'skipped', 'failed'].forEach(function (key) {
                var el = document.getElementById(prefix + '_result_' + key);
                if (el) el.textContent = counts[key] || 0;
            });

            var alert = document.getElementById(prefix + '_result_alert');
            if (alert) {
                if (changed === 0 && failed === 0) {
                    alert.className = 'mt-2 rounded-lg border p-3 text-sm bg-info/10 text-info border-info/30';
                    alert.textContent = 'Tidak ada perubahan data. Semua ' + itemLabel + ' sudah sama dengan database.';
                } else {
                    alert.className = 'mt-2 rounded-lg border p-3 text-sm bg-success/10 text-success border-success/30';
                    alert.textContent = 'Selesai: ' + created + ' dibuat, ' + updated + ' diperbarui, '
                        + unchanged + ' tidak berubah'
                        + (skipped > 0 ? ', ' + skipped + ' dilewati' : '')
                        + (failed > 0 ? ', ' + failed + ' gagal' : '') + '.';
                }
            }

            var fileEl = document.getElementById(prefix + '_result_file');
            if (fileEl) {
                if (summary.file_name) {
                    fileEl.textContent = 'File: ' + summary.file_name + ' • '
                        + (summary.total || 0) + ' ' + itemLabel + ' dibaca • tab '
                        + String(summary.source_type || '').toUpperCase()
                        + (summary.sheet ? ' • sheet ' + summary.sheet : '');
                } else {
                    fileEl.textContent = (summary.total || 0) + ' ' + itemLabel + ' ditarik dari Accurate'
                        + (summary.row_count ? ' (rowCount ' + summary.row_count + ')' : '')
                        + (summary.branches && summary.branches.length ? ' • ' + summary.branches.join(', ') : '');
                }
            }

            var warnings = (summary.warnings || []).slice();
            (summary.duplicate_codes || []).forEach(function (code) {
                warnings.push('Kode ganda di file: ' + code);
            });

            var wrap = document.getElementById(prefix + '_result_warnings_wrap');
            var list = document.getElementById(prefix + '_result_warnings');

            if (list) list.innerHTML = '';

            if (warnings.length > 0 && wrap && list) {
                warnings.forEach(function (message) {
                    var li = document.createElement('li');
                    li.textContent = message;
                    list.appendChild(li);
                });
                wrap.classList.remove('hidden');
            } else if (wrap) {
                wrap.classList.add('hidden');
            }

            showStep(prefix, 'result');
        }

        async function startFileImport(kind) {
            var state = IMPORTS[kind];
            if (!state || state.busy) return;

            var input = document.getElementById(kind + '_file');
            if (!input || !input.files || !input.files[0]) {
                failImport(kind, 'Pilih file terlebih dahulu.');
                return;
            }

            setBusy(state, true);
            state.token = null;
            setCounts(kind, {});
            setProgress(kind, 2, 'Mengunggah file...');
            showStep(kind, 'progress');

            try {
                var formData = new FormData();
                formData.append('file', input.files[0]);
                formData.append('source_type', state.sourceType);

                var init = await uploadFile(state.initUrl, formData, function (ratio) {
                    setProgress(kind, ratio * 8, 'Mengunggah file...');
                });

                state.token = init.token;

                var warning = init.tab_warning || init.branch_warning;
                if (warning) {
                    var lanjut = window.confirm(warning + '\n\nLanjutkan import?');
                    if (!lanjut) {
                        await postJson(state.finishUrl, { token: state.token }).catch(function () {});
                        state.token = null;
                        showStep(kind, 'form');
                        setProgress(kind, 0, 'Mengunggah file...');
                        setBusy(state, false);
                        return;
                    }
                }

                var total = Number(init.total || 0);
                setProgress(kind, 10, 'Memproses 0 / ' + total + ' ' + state.itemLabel + '...');

                var processed = 0;
                while (processed < total) {
                    var chunk = await postJson(state.chunkUrl, { token: state.token, offset: processed });
                    processed = Number(chunk.processed || 0);
                    setCounts(kind, chunk.counts);

                    var percent = total > 0 ? 10 + (processed / total) * 88 : 98;
                    setProgress(kind, percent, 'Memproses ' + processed + ' / ' + total + ' ' + state.itemLabel + '...');

                    if (chunk.done) break;
                }

                var summary = await postJson(state.finishUrl, { token: state.token });
                state.token = null;

                setProgress(kind, 100, 'Selesai');
                renderResult(kind, summary, state.itemLabel);
            } catch (error) {
                if (state.token) {
                    await postJson(state.finishUrl, { token: state.token }).catch(function () {});
                    state.token = null;
                }
                failImport(kind, error && error.message ? error.message : 'Import gagal.');
            } finally {
                setBusy(state, false);
            }
        }

        function openSupplierSync() {
            SYNC.token = null;
            setCounts('sync', {});
            setProgress('sync', 0, 'Menyiapkan...');
            showStep('sync', 'intro');
            supplierModal('sync_modal').showModal();
        }

        async function startAccurateSync() {
            if (SYNC.busy) return;

            SYNC.busy = true;
            var backdrop = document.querySelector('#sync_modal > form.modal-backdrop');
            if (backdrop) backdrop.style.display = 'none';

            showStep('sync', 'progress');
            setProgress('sync', 1, 'Mengambil daftar vendor...');

            try {
                var init = await postJson(SYNC.initUrl, { source_type: 'external' });
                SYNC.token = init.token;

                var total = Number(init.total || 0);
                setProgress('sync', 5, 'Menarik 0 / ' + total + ' vendor...');
                setCounts('sync', {});

                var processed = 0;
                while (processed < total) {
                    var chunk = await postJson(SYNC.chunkUrl, { token: SYNC.token, offset: processed });
                    processed = Number(chunk.processed || 0);
                    setCounts('sync', chunk.counts);

                    var percent = total > 0 ? 5 + (processed / total) * 93 : 98;
                    setProgress('sync', percent, 'Menarik ' + processed + ' / ' + total + ' vendor...');

                    if (chunk.done) break;
                }

                var summary = await postJson(SYNC.finishUrl, { token: SYNC.token });
                SYNC.token = null;

                setProgress('sync', 100, 'Selesai');
                renderResult('sync', summary, 'vendor');
            } catch (error) {
                if (SYNC.token) {
                    await postJson(SYNC.finishUrl, { token: SYNC.token }).catch(function () {});
                    SYNC.token = null;
                }
                var el = document.getElementById('sync_error_text');
                if (el) el.textContent = error && error.message ? error.message : 'Sinkron gagal.';
                showStep('sync', 'error');
            } finally {
                SYNC.busy = false;
                if (backdrop) backdrop.style.display = '';
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            ['xml', 'excel'].forEach(function (kind) {
                var modal = document.getElementById('import_' + kind + '_modal');
                if (modal) {
                    modal.addEventListener('cancel', function (event) {
                        if (IMPORTS[kind].busy) event.preventDefault();
                    });
                }
                setSourceType(kind, SUPPLIER_TAB);
            });

            var syncModal = document.getElementById('sync_modal');
            if (syncModal) {
                syncModal.addEventListener('cancel', function (event) {
                    if (SYNC.busy) event.preventDefault();
                });
            }
        });
    </script>
    @endpush
</x-layouts.app>
