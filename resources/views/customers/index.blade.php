<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Customer" description="Manage your customers">
            <x-button href="{{ route('customers.import.template') }}" variant="outline">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                Template
            </x-button>
            <x-button onclick="document.getElementById('import_modal').showModal()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Import Customer
            </x-button>
            <x-button variant="outline" onclick="openXmlImport()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M9 19l3 3m0 0l3-3m-3 3V10" />
                </svg>
                Import XML
            </x-button>
            @if($tab === 'external')
                <x-button variant="outline" onclick="openCustomerSyncModal()">
                    <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    Update Accurate Online
                </x-button>
            @endif
            <x-button variant="outline" onclick="document.getElementById('import_tax_modal').showModal()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Import NPWP
            </x-button>
            <x-button href="{{ route('customers.create', ['tab' => $tab]) }}">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Tambah Customer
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
        <a href="{{ route('customers.index', ['tab' => 'external']) }}"
           class="rounded-md px-4 py-2 text-sm font-medium transition-colors {{ $tab === 'external' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            Customer External
        </a>
        <a href="{{ route('customers.index', ['tab' => 'internal']) }}"
           class="rounded-md px-4 py-2 text-sm font-medium transition-colors {{ $tab === 'internal' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            Customer Internal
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

    {{-- Table --}}
    <x-card>
        <div class="relative w-full overflow-auto">
            <table id="customers-table" class="w-full caption-bottom text-sm">
                <thead class="border-b border-border">
                    <tr>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Source</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Group</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Type</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Kode</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Nama</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Outstanding</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Status</th>
                        <th class="h-10 px-4 text-left font-medium text-muted-foreground">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($customers as $customer)
                        <tr class="border-b border-border transition-colors hover:bg-accent/50">
                            <td class="p-4">
                                <x-badge :type="$customer->source_type === 'external' ? 'info' : 'warning'">
                                    {{ strtoupper($customer->source_type) }}
                                </x-badge>
                            </td>
                            <td class="p-4 text-muted-foreground">{{ $customer->customerGroup->group_name ?? '-' }}</td>
                            <td class="p-4 text-muted-foreground">{{ $customer->customer_type }}</td>
                            <td class="p-4 text-foreground">{{ $customer->customer_code }}</td>
                            <td class="p-4">
                                <div>
                                    <div class="font-medium text-foreground">{{ $customer->customer_name }}</div>
                                    <div class="text-sm text-muted-foreground">{{ $customer->email }}</div>
                                </div>
                            </td>
                            <td class="p-4 font-medium text-foreground">Rp {{ number_format($customer->invoices_sum_outstanding_amount ?? 0, 0, ',', '.') }}</td>
                            <td class="p-4">
                                <x-badge :type="$customer->status === 'ACTIVE' ? 'success' : 'secondary'">
                                    {{ $customer->status }}
                                </x-badge>
                            </td>
                            <td class="p-4">
                                <div class="flex items-center gap-2">
                                    <x-button href="{{ route('customers.show', ['customer' => $customer, 'tab' => $tab]) }}" variant="ghost" size="icon">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </x-button>
                                    <x-button href="{{ route('customers.edit', ['customer' => $customer, 'tab' => $tab]) }}" variant="ghost" size="icon">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </x-button>
                                    <x-button onclick="openDeleteModal('{{ route('customers.destroy', ['customer' => $customer, 'tab' => $tab]) }}')" variant="ghost" size="icon">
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

    {{-- Import Modal --}}
    <dialog id="import_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Import Customer {{ $tab === 'external' ? 'External' : 'Internal' }}</h3>
            <p class="py-2 text-sm text-muted-foreground">Upload file Excel export Accurate (.xls/.xlsx) atau template hasil download. Jika Customer No. sudah ada, data akan ditimpa (update).</p>

            <form action="{{ route('customers.import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="source_type" value="{{ $tab }}">
                <div class="py-4">
                    <label for="file" class="block text-sm font-medium text-muted-foreground mb-2">File Excel</label>
                    <input type="file"
                           id="file"
                           name="file"
                           accept=".xlsx,.xls"
                           required
                           class="block w-full text-sm text-muted-foreground file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary file:text-primary-foreground hover:file:bg-primary/90 cursor-pointer" />
                    @error('file')
                        <p class="mt-2 text-sm text-destructive">{{ $message }}</p>
                    @enderror
                    <p class="mt-3 text-xs text-tertiary">
                        Format sama dengan export Accurate: Customer No., Customer Name, Customer Type Name,
                        Phone, Contact Name, Address 1/2, City, E-mail, Credit Limit.
                        <a href="{{ route('customers.import.template') }}" class="text-info underline">Download template</a>
                    </p>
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

    {{-- Import XML Modal --}}
    <dialog id="import_xml_modal" class="modal">
        <div class="modal-box max-w-2xl">
            <h3 class="font-bold text-lg text-foreground">
                Import Customer dari XML {{ $tab === 'external' ? 'External' : 'Internal' }}
            </h3>

            <div id="xml_step_form">
                <p class="py-2 text-sm text-muted-foreground">
                    Upload file XML customer hasil export Accurate. Data yang berbeda akan
                    <strong>ditimpa dengan data XML</strong>; customer yang tidak ada di XML tidak dihapus.
                </p>

                <div class="py-2">
                    <label for="xml_file" class="block text-sm font-medium text-muted-foreground mb-2">File XML</label>
                    <input type="file"
                           id="xml_file"
                           accept=".xml,application/xml,text/xml"
                           class="block w-full text-sm text-muted-foreground file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary file:text-primary-foreground hover:file:bg-primary/90 cursor-pointer" />
                    <p class="mt-3 text-xs text-tertiary">
                        Tab aktif: <strong>{{ strtoupper($tab) }}</strong>.
                        Contoh file: <code>Customer {{ $tab === 'external' ? 'External' : 'Internal' }} - JKT.xml</code>.
                    </p>
                </div>

                <div class="modal-action">
                    <button type="button" class="btn btn-primary" id="xml_start_btn">Upload &amp; Import</button>
                    <button type="button" class="btn btn-ghost" onclick="closeXmlImport()">Batal</button>
                </div>
            </div>

            <div id="xml_step_progress" class="hidden">
                <div class="flex items-center justify-between text-sm text-muted-foreground">
                    <span id="xml_phase">Mengunggah file...</span>
                    <span id="xml_percent" class="font-medium text-foreground">0%</span>
                </div>
                <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-accent">
                    <div id="xml_bar" class="h-full w-0 rounded-full bg-primary transition-all duration-150"></div>
                </div>
                <p class="mt-2 text-xs text-tertiary">
                    Jangan tutup jendela ini sampai proses selesai. Import bersifat idempotent,
                    jadi aman diulang bila terputus.
                </p>

                <div class="mt-4 grid grid-cols-2 gap-2 text-center sm:grid-cols-4">
                    <div class="rounded-lg border border-border p-2">
                        <div class="text-xs text-muted-foreground">Dibuat</div>
                        <div id="xml_count_created" class="text-lg font-semibold text-foreground">0</div>
                    </div>
                    <div class="rounded-lg border border-border p-2">
                        <div class="text-xs text-muted-foreground">Diperbarui</div>
                        <div id="xml_count_updated" class="text-lg font-semibold text-foreground">0</div>
                    </div>
                    <div class="rounded-lg border border-border p-2">
                        <div class="text-xs text-muted-foreground">Tidak berubah</div>
                        <div id="xml_count_unchanged" class="text-lg font-semibold text-foreground">0</div>
                    </div>
                    <div class="rounded-lg border border-border p-2">
                        <div class="text-xs text-muted-foreground">Dilewati</div>
                        <div id="xml_count_skipped" class="text-lg font-semibold text-foreground">0</div>
                    </div>
                </div>
            </div>

            <div id="xml_step_result" class="hidden">
                <div id="xml_result_alert" class="mt-2 rounded-lg border p-3 text-sm"></div>

                <p id="xml_result_file" class="mt-3 text-xs text-muted-foreground"></p>

                <div class="mt-3 grid grid-cols-2 gap-2 text-center sm:grid-cols-4">
                    <div class="rounded-lg border border-border p-2">
                        <div class="text-xs text-muted-foreground">Dibuat</div>
                        <div id="xml_result_created" class="text-lg font-semibold text-foreground">0</div>
                    </div>
                    <div class="rounded-lg border border-border p-2">
                        <div class="text-xs text-muted-foreground">Diperbarui</div>
                        <div id="xml_result_updated" class="text-lg font-semibold text-foreground">0</div>
                    </div>
                    <div class="rounded-lg border border-border p-2">
                        <div class="text-xs text-muted-foreground">Tidak berubah</div>
                        <div id="xml_result_unchanged" class="text-lg font-semibold text-foreground">0</div>
                    </div>
                    <div class="rounded-lg border border-border p-2">
                        <div class="text-xs text-muted-foreground">Dilewati</div>
                        <div id="xml_result_skipped" class="text-lg font-semibold text-foreground">0</div>
                    </div>
                </div>

                <div id="xml_result_warnings_wrap" class="mt-3 hidden rounded-lg border border-warning/30 bg-warning/10 p-3">
                    <p class="text-sm font-medium text-foreground">Perlu perhatian</p>
                    <ul id="xml_result_warnings" class="mt-1 max-h-40 list-disc space-y-1 overflow-auto pl-4 text-xs text-muted-foreground"></ul>
                </div>

                <div class="modal-action">
                    <button type="button" class="btn btn-primary" onclick="window.location.reload()">Muat ulang data</button>
                    <button type="button" class="btn btn-ghost" onclick="closeXmlImport()">Tutup</button>
                </div>
            </div>

            <div id="xml_step_error" class="hidden">
                <div class="mt-2 rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive">
                    <p id="xml_error_text"></p>
                </div>
                <div class="modal-action">
                    <button type="button" class="btn btn-primary" onclick="resetXmlImport()">Coba lagi</button>
                    <button type="button" class="btn btn-ghost" onclick="closeXmlImport()">Tutup</button>
                </div>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    {{-- Import NPWP Modal --}}
    <dialog id="import_tax_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Import NPWP Customer {{ $tab === 'external' ? 'External' : 'Internal' }}</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Upload file converter (<em>Hky - Faktur Pajak - Converter ...xlsx</em>). Dibaca sheet
                <strong>Customer {{ $tab === 'external' ? 'eksternal' : 'internal' }}</strong>:
                kolom <em>PERSONNO</em> dicocokkan ke Customer No., lalu <em>TAX1EXEMPTIONNO</em> (16 digit) disimpan sebagai NPWP.
            </p>

            <form action="{{ route('customers.import-tax-numbers') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="source_type" value="{{ $tab }}">
                <div class="py-4">
                    <label for="tax_file" class="block text-sm font-medium text-muted-foreground mb-2">File Excel</label>
                    <input type="file"
                           id="tax_file"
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
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('import_tax_modal').close()">Batal</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    {{-- Clear Data Modal --}}
    <dialog id="clear_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Hapus Semua Data?</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Semua customer di tab <strong>{{ $tab }}</strong> ({{ number_format($customers->count()) }} baris)
                akan dihapus permanen (termasuk invoice terkait).
                Data di tab lain tidak terpengaruh.
            </p>
            <div class="modal-action">
                <form action="{{ route('customers.clear') }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <button type="submit" class="btn btn-error">Ya, Hapus</button>
                </form>
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('clear_modal').close()">Batal</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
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
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>

    {{-- Sync Accurate Online Modal --}}
    @if($tab === 'external')
    <dialog id="sync_accurate_modal" class="modal">
        <div class="modal-box max-w-lg">
            <h3 class="font-bold text-lg text-foreground">Update Customer dari Accurate Online</h3>
            <p class="mt-1 text-sm text-muted-foreground">
                Data diambil langsung dari Accurate Online (database DMX EXT).
                Customer yang sudah ada akan diperbarui, customer baru akan ditambahkan.
                Data yang tidak ada di Accurate <strong>tidak dihapus</strong>.
            </p>

            <div class="mt-4 space-y-2 text-sm text-foreground">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="radio" name="sync_mode" value="fast" class="mt-1 h-4 w-4" checked />
                    <span>
                        <strong>Cepat</strong> — nama, kontak, NPWP/NITKU, status.
                        Alamat dan termin yang sudah ada tidak diubah. Selesai dalam hitungan detik.
                    </span>
                </label>
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="radio" name="sync_mode" value="full" class="mt-1 h-4 w-4" />
                    <span>
                        <strong>Lengkap</strong> — termasuk alamat dan termin.
                        Diproses bertahap (20 customer per permintaan), bisa beberapa menit.
                    </span>
                </label>
            </div>

            <div id="sync_progress_wrap" class="mt-4 hidden">
                <div class="h-3 w-full overflow-hidden rounded-full bg-secondary">
                    <div id="sync_bar" class="h-full bg-primary transition-all" style="width:0%"></div>
                </div>
                <div class="mt-2 flex items-center justify-between text-xs text-muted-foreground">
                    <span id="sync_status">Menyiapkan…</span>
                    <span id="sync_percent">0%</span>
                </div>
                <div id="sync_summary" class="mt-2 text-sm text-foreground"></div>
                <div id="sync_error" class="mt-2 hidden rounded border border-destructive/40 bg-destructive/10 p-2 text-xs text-destructive"></div>
                <div id="sync_log" class="mt-2 max-h-32 overflow-auto text-xs text-muted-foreground"></div>
            </div>

            <div class="modal-action">
                <button id="sync_start" type="button" class="btn btn-primary" onclick="startCustomerSync()">Mulai Sync</button>
                <button id="sync_stop" type="button" class="btn btn-error hidden" onclick="stopCustomerSync()">Stop</button>
                <button id="sync_close" type="button" class="btn btn-ghost" onclick="closeCustomerSync()">Tutup</button>
                <button id="sync_reload" type="button" class="btn btn-primary hidden" onclick="location.reload()">Muat Ulang</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button>close</button>
        </form>
    </dialog>
    @endif

    @push('scripts')
    <script>
        const CUSTOMER_SYNC_URL = @json(route('customers.sync-external'));
        let customerSyncRunning = false;
        let customerSyncStop = false;

        function openCustomerSyncModal() {
            if (customerSyncRunning) return;

            document.querySelectorAll('input[name="sync_mode"]').forEach(function (el, i) {
                el.checked = i === 0;
            });
            document.getElementById('sync_progress_wrap').classList.add('hidden');
            document.getElementById('sync_summary').textContent = '';
            document.getElementById('sync_log').innerHTML = '';
            document.getElementById('sync_bar').style.width = '0%';
            document.getElementById('sync_percent').textContent = '0%';
            document.getElementById('sync_status').textContent = '';
            document.getElementById('sync_start').classList.remove('hidden');
            document.getElementById('sync_stop').classList.add('hidden');
            document.getElementById('sync_stop').disabled = false;
            document.getElementById('sync_reload').classList.add('hidden');
            document.getElementById('sync_close').disabled = false;

            const err = document.getElementById('sync_error');
            err.classList.add('hidden');
            err.textContent = '';

            document.getElementById('sync_accurate_modal').showModal();
        }

        function closeCustomerSync() {
            if (customerSyncRunning) return;
            document.getElementById('sync_accurate_modal').close();
        }

        function stopCustomerSync() {
            customerSyncStop = true;
            document.getElementById('sync_status').textContent = 'Menghentikan setelah permintaan berjalan selesai…';
            document.getElementById('sync_stop').disabled = true;
        }

        async function postCustomerSync(payload) {
            const response = await fetch(CUSTOMER_SYNC_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(payload)
            });
            const data = await response.json().catch(function () { return {}; });

            if (!response.ok || data.ok === false) {
                throw new Error(data.message || ('HTTP ' + response.status));
            }

            return data;
        }

        function syncEmptyStats() {
            return { processed: 0, created: 0, updated: 0, unchanged: 0, skipped: 0, warnings: [] };
        }

        function syncAddStats(target, stats) {
            if (!stats) return;

            ['processed', 'created', 'updated', 'unchanged', 'skipped'].forEach(function (key) {
                target[key] += Number(stats[key] || 0);
            });
            (stats.warnings || []).forEach(function (warning) {
                if (target.warnings.length < 20) target.warnings.push(warning);
            });
        }

        function syncSetProgress(done, total, status) {
            const percent = total > 0 ? Math.round((done / total) * 100) : 0;
            document.getElementById('sync_bar').style.width = percent + '%';
            document.getElementById('sync_percent').textContent = percent + '%';
            document.getElementById('sync_status').textContent = status || (done + ' / ' + total);
        }

        function syncFinish(stats, total) {
            document.getElementById('sync_summary').textContent =
                'Selesai. ' + total + ' customer diproses: ' + stats.created + ' dibuat, '
                + stats.updated + ' diupdate, ' + stats.unchanged + ' tidak berubah, '
                + stats.skipped + ' dilewati.';

            const log = document.getElementById('sync_log');
            log.innerHTML = '';
            (stats.warnings || []).forEach(function (warning) {
                const div = document.createElement('div');
                div.textContent = '• ' + warning;
                log.appendChild(div);
            });

            document.getElementById('sync_start').classList.add('hidden');
            document.getElementById('sync_stop').classList.add('hidden');
            document.getElementById('sync_reload').classList.remove('hidden');
        }

        async function startCustomerSync() {
            if (customerSyncRunning) return;

            const modeEl = document.querySelector('input[name="sync_mode"]:checked');
            const mode = modeEl ? modeEl.value : 'fast';
            const label = mode === 'full' ? 'Lengkap' : 'Cepat';

            if (!confirm('Update customer dari Accurate Online (mode ' + label + ')? '
                + 'Data customer yang sudah ada akan diperbarui dan customer baru ditambahkan. '
                + 'Data yang tidak ada di Accurate tidak dihapus.')) {
                return;
            }

            customerSyncRunning = true;
            customerSyncStop = false;

            document.getElementById('sync_progress_wrap').classList.remove('hidden');
            document.getElementById('sync_start').classList.add('hidden');
            document.getElementById('sync_stop').classList.remove('hidden');
            document.getElementById('sync_stop').disabled = false;
            document.getElementById('sync_close').disabled = true;
            document.getElementById('sync_summary').textContent = '';
            document.getElementById('sync_log').innerHTML = '';

            const err = document.getElementById('sync_error');
            err.classList.add('hidden');
            err.textContent = '';

            const totals = syncEmptyStats();
            let token = null;

            try {
                if (mode === 'fast') {
                    syncSetProgress(0, 1, 'Menarik data dari Accurate Online…');
                    const res = await postCustomerSync({ mode: 'fast' });
                    syncAddStats(totals, res.stats);
                    syncSetProgress(1, 1, 'Selesai');
                    syncFinish(totals, Number(res.total || 0));
                } else {
                    syncSetProgress(0, 1, 'Menarik daftar customer…');
                    const init = await postCustomerSync({ mode: 'init' });
                    token = init.token;

                    const total = Number(init.total || 0);
                    let offset = 0;

                    while (offset < total && !customerSyncStop) {
                        const res = await postCustomerSync({ mode: 'chunk', token: token, offset: offset });
                        syncAddStats(totals, res.stats);
                        offset = Number(res.offset || 0) + Number(res.processed || 0);
                        syncSetProgress(offset, total, offset + ' / ' + total + ' customer');
                        if (res.done) break;
                    }

                    syncSetProgress(offset, total, 'Menyimpan hasil…');
                    syncFinish(totals, offset);
                }
            } catch (error) {
                err.textContent = error.message || 'Sync gagal.';
                err.classList.remove('hidden');
                document.getElementById('sync_status').textContent = 'Gagal';
                document.getElementById('sync_stop').classList.add('hidden');
            } finally {
                if (token) {
                    try {
                        await postCustomerSync({ mode: 'finish', token: token });
                    } catch (e) {
                        /* abaikan */
                    }
                }

                customerSyncRunning = false;
                document.getElementById('sync_stop').classList.add('hidden');
                document.getElementById('sync_close').disabled = false;
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            $('#customers-table').DataTable({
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

        // ---- Import Customer dari XML ----
        var XML_IMPORT = {
            initUrl: @json(route('customers.import-xml.init')),
            chunkUrl: @json(route('customers.import-xml.chunk')),
            finishUrl: @json(route('customers.import-xml.finish')),
            sourceType: @json($tab),
            token: null,
            busy: false
        };

        function xmlModal() {
            return document.getElementById('import_xml_modal');
        }

        function xmlCsrf() {
            var meta = document.querySelector('meta[name="csrf-token"]');

            return meta ? meta.getAttribute('content') : '';
        }

        function xmlShowStep(step) {
            ['form', 'progress', 'result', 'error'].forEach(function (name) {
                var el = document.getElementById('xml_step_' + name);
                if (el) {
                    el.classList.toggle('hidden', name !== step);
                }
            });
        }

        function xmlSetBusy(busy) {
            XML_IMPORT.busy = busy;

            var backdrop = document.querySelector('#import_xml_modal > form.modal-backdrop');
            if (backdrop) {
                backdrop.style.display = busy ? 'none' : '';
            }
        }

        function xmlProgress(percent, phase) {
            percent = Math.max(0, Math.min(100, Math.round(percent)));

            var bar = document.getElementById('xml_bar');
            var label = document.getElementById('xml_percent');
            var phaseEl = document.getElementById('xml_phase');

            if (bar) { bar.style.width = percent + '%'; }
            if (label) { label.textContent = percent + '%'; }
            if (phaseEl && phase) { phaseEl.textContent = phase; }
        }

        function xmlCounts(counts) {
            counts = counts || {};

            var map = {
                created: 'xml_count_created',
                updated: 'xml_count_updated',
                unchanged: 'xml_count_unchanged',
                skipped: 'xml_count_skipped'
            };

            Object.keys(map).forEach(function (key) {
                var el = document.getElementById(map[key]);
                if (el) { el.textContent = counts[key] || 0; }
            });
        }

        function xmlFail(message) {
            var el = document.getElementById('xml_error_text');
            if (el) {
                el.textContent = message + ' Data yang sudah diproses tetap tersimpan; aman mengulang file yang sama.';
            }
            xmlShowStep('error');
        }

        function resetXmlImport() {
            XML_IMPORT.token = null;

            var file = document.getElementById('xml_file');
            if (file) { file.value = ''; }

            xmlCounts({});
            xmlProgress(0, 'Mengunggah file...');
            xmlShowStep('form');
        }

        function openXmlImport() {
            resetXmlImport();
            xmlModal().showModal();
        }

        function closeXmlImport() {
            if (XML_IMPORT.busy) {
                return;
            }

            xmlModal().close();
            resetXmlImport();
        }

        function xmlUploadInit(formData, onProgress) {
            return new Promise(function (resolve, reject) {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', XML_IMPORT.initUrl);
                xhr.setRequestHeader('X-CSRF-TOKEN', xmlCsrf());
                xhr.setRequestHeader('Accept', 'application/json');

                xhr.upload.onprogress = function (event) {
                    if (event.lengthComputable && onProgress) {
                        onProgress(event.loaded / event.total);
                    }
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

        async function xmlPost(url, payload) {
            var response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': xmlCsrf()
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

        function xmlShowResult(summary) {
            var counts = summary.counts || {};
            var created = counts.created || 0;
            var updated = counts.updated || 0;
            var unchanged = counts.unchanged || 0;
            var skipped = counts.skipped || 0;
            var changed = created + updated;

            var resultIds = {
                created: 'xml_result_created',
                updated: 'xml_result_updated',
                unchanged: 'xml_result_unchanged',
                skipped: 'xml_result_skipped'
            };

            Object.keys(resultIds).forEach(function (key) {
                var el = document.getElementById(resultIds[key]);
                if (el) { el.textContent = counts[key] || 0; }
            });

            var alert = document.getElementById('xml_result_alert');
            if (alert) {
                if (changed === 0) {
                    alert.className = 'mt-2 rounded-lg border p-3 text-sm bg-info/10 text-info border-info/30';
                    alert.textContent = 'Tidak ada perubahan data. Semua customer di XML sudah sama dengan database.';
                } else {
                    alert.className = 'mt-2 rounded-lg border p-3 text-sm bg-success/10 text-success border-success/30';
                    alert.textContent = 'Import selesai: ' + created + ' data dibuat, ' + updated
                        + ' diperbarui, ' + unchanged + ' tidak berubah'
                        + (skipped > 0 ? ', ' + skipped + ' dilewati' : '') + '.';
                }
            }

            var fileEl = document.getElementById('xml_result_file');
            if (fileEl) {
                fileEl.textContent = 'File: ' + (summary.file_name || '-') + ' • '
                    + (summary.total || 0) + ' customer dibaca • tab '
                    + String(summary.source_type || '').toUpperCase();
            }

            var warnings = (summary.warnings || []).slice();
            (summary.duplicate_codes || []).forEach(function (code) {
                warnings.push('Kode ganda di file XML: ' + code);
            });

            var wrap = document.getElementById('xml_result_warnings_wrap');
            var list = document.getElementById('xml_result_warnings');

            if (list) { list.innerHTML = ''; }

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

            xmlShowStep('result');
        }

        async function startXmlImport() {
            var input = document.getElementById('xml_file');
            if (!input || !input.files || !input.files[0]) {
                xmlFail('Pilih file XML terlebih dahulu.');
                return;
            }

            XML_IMPORT.token = null;
            xmlCounts({});
            xmlProgress(2, 'Mengunggah file...');
            xmlShowStep('progress');
            xmlSetBusy(true);

            try {
                var formData = new FormData();
                formData.append('file', input.files[0]);
                formData.append('source_type', XML_IMPORT.sourceType);

                var init = await xmlUploadInit(formData, function (ratio) {
                    xmlProgress(ratio * 8, 'Mengunggah file...');
                });

                XML_IMPORT.token = init.token;

                if (init.branch_warning) {
                    var lanjut = window.confirm(init.branch_warning + '\n\nLanjutkan import?');
                    if (!lanjut) {
                        if (XML_IMPORT.token) {
                            await xmlPost(XML_IMPORT.finishUrl, { token: XML_IMPORT.token }).catch(function () {});
                            XML_IMPORT.token = null;
                        }
                        xmlShowStep('form');
                        xmlProgress(0, 'Mengunggah file...');
                        return;
                    }
                }

                xmlProgress(10, 'Membaca ' + init.total + ' customer...');

                var done = false;
                while (!done) {
                    var chunk = await xmlPost(XML_IMPORT.chunkUrl, { token: XML_IMPORT.token });
                    xmlCounts(chunk.counts);

                    var percent = chunk.total > 0
                        ? 10 + (chunk.offset / chunk.total) * 88
                        : 98;
                    xmlProgress(percent, 'Memproses ' + chunk.offset + ' / ' + chunk.total + ' customer...');
                    done = !!chunk.done;
                }

                var summary = await xmlPost(XML_IMPORT.finishUrl, { token: XML_IMPORT.token });
                XML_IMPORT.token = null;

                xmlProgress(100, 'Selesai');
                xmlShowResult(summary);
            } catch (error) {
                if (XML_IMPORT.token) {
                    await xmlPost(XML_IMPORT.finishUrl, { token: XML_IMPORT.token }).catch(function () {});
                    XML_IMPORT.token = null;
                }

                xmlFail(error && error.message ? error.message : 'Import gagal.');
            } finally {
                xmlSetBusy(false);
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            var modal = document.getElementById('import_xml_modal');
            if (modal) {
                modal.addEventListener('cancel', function (event) {
                    if (XML_IMPORT.busy) {
                        event.preventDefault();
                    }
                });
            }

            var startBtn = document.getElementById('xml_start_btn');
            if (startBtn) {
                startBtn.addEventListener('click', startXmlImport);
            }
        });
    </script>
    @endpush
</x-layouts.app>
