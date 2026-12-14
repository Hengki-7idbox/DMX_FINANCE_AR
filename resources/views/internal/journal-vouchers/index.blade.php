<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Journal Voucher" description="Jurnal Voucher internal, external, dan External Lama (XML Accurate Desktop)">
            @if($tab === 'external-lama')
                <x-button onclick="document.getElementById('import_modal').showModal()">
                    <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    Import XML
                </x-button>
            @endif
        </x-page-header>
    </x-slot>

    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    @if(count(session('import_warnings', [])) > 0)
        <x-alert type="warning" class="mb-4" title="Perlu perhatian">
            <ul class="max-h-40 list-disc space-y-1 overflow-auto pl-4 text-xs">
                @foreach(session('import_warnings', []) as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    {{-- Tab --}}
    <div class="mb-4 flex items-center gap-2 border-b border-border">
        <a href="{{ route('internal-journal-vouchers.index', ['tab' => 'internal']) }}"
           class="border-b-2 px-4 py-2 text-sm font-semibold {{ $tab === 'internal' ? 'border-primary text-primary' : 'border-transparent text-muted-foreground hover:text-foreground' }}">
            Internal
        </a>
        <a href="{{ route('internal-journal-vouchers.index', ['tab' => 'external']) }}"
           class="border-b-2 px-4 py-2 text-sm font-semibold {{ $tab === 'external' ? 'border-primary text-primary' : 'border-transparent text-muted-foreground hover:text-foreground' }}">
            External
        </a>
        <a href="{{ route('internal-journal-vouchers.index', ['tab' => 'external-lama']) }}"
           class="border-b-2 px-4 py-2 text-sm font-semibold {{ $tab === 'external-lama' ? 'border-primary text-primary' : 'border-transparent text-muted-foreground hover:text-foreground' }}">
            External Lama
            @if($tab === 'external-lama')
                <span class="ml-1 rounded-full bg-secondary px-2 py-0.5 text-xs text-secondary-foreground">{{ number_format($summary['count']) }}</span>
            @endif
        </a>
    </div>

    @if($tab !== 'external-lama')
        <x-card>
            <div class="py-16 text-center">
                <p class="text-lg font-semibold text-foreground">Tab {{ $tab === 'internal' ? 'Internal' : 'External' }} belum aktif</p>
                <p class="mt-1 text-sm text-muted-foreground">
                    Tab ini disiapkan untuk tahap berikutnya. Untuk sekarang gunakan tab <strong>External Lama</strong>.
                </p>
            </div>
        </x-card>
    @else
        <x-alert type="info" class="mb-4">
            Import XML <code>Journal Voucher</code> Accurate Desktop, lalu kirim ke Accurate Online
            (<strong>Buku Besar -&gt; Jurnal Umum</strong>). Akun dipetakan lewat menu
            <strong>Mapping Jurnal Voucher</strong>. Nomor yang sudah ada di Accurate Online
            <strong>dilewati</strong> (tidak dibuat ulang).
        </x-alert>

        @if($unmappedAccounts > 0)
            <x-alert type="warning" class="mb-4">
                Ada <strong>{{ number_format($unmappedAccounts) }}</strong> JV tertahan karena akun belum dimapping.
                Lengkapi di <a href="{{ route('mapping-journal-accounts.index') }}" class="underline font-semibold">Mapping Jurnal Voucher</a>,
                lalu import ulang XML-nya.
            </x-alert>
        @endif

        {{-- Import terakhir --}}
        <div class="mb-4 rounded-lg border border-border bg-card p-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-sm font-semibold text-foreground">Import Terakhir</span>
                @if($lastUpload)
                    <span class="inline-flex items-center rounded-full bg-success/10 px-2.5 py-0.5 text-xs font-semibold text-success">Aktif</span>
                @else
                    <span class="inline-flex items-center rounded-full border border-border px-2.5 py-0.5 text-xs font-semibold text-muted-foreground">Belum ada</span>
                @endif
            </div>
            @if($lastUpload)
                <div class="mt-1 text-xs text-muted-foreground">
                    {{ $lastUpload->file_name }}
                    &bull; {{ number_format($lastUpload->voucher_count) }} JV
                    &bull; {{ number_format($lastUpload->line_count) }} baris akun
                    &bull; Rp {{ number_format((float) $lastUpload->total_amount, 2, ',', '.') }}
                    &bull; {{ $lastUpload->created_at->format('d/m/Y H:i') }}
                </div>
            @else
                <div class="mt-1 text-xs text-muted-foreground">Belum ada file XML Jurnal Voucher yang diimport.</div>
            @endif
        </div>

        {{-- Ringkasan --}}
        <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">JV (filter)</p>
                <p class="text-2xl font-semibold text-foreground">{{ number_format($summary['count']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Total Debit</p>
                <p class="text-lg font-semibold text-foreground">Rp {{ number_format($summary['total'], 2, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Siap</p>
                <p class="text-2xl font-semibold text-info">{{ number_format($summary['ready']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Dibuat / Sudah ada</p>
                <p class="text-2xl font-semibold text-success">{{ number_format($summary['sent'] + $summary['exists']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Gagal</p>
                <p class="text-2xl font-semibold text-destructive">{{ number_format($summary['failed']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Dilewati</p>
                <p class="text-2xl font-semibold text-warning">{{ number_format($summary['skipped']) }}</p>
            </div>
        </div>

        {{-- Filter --}}
        <x-card class="mb-4">
            <form method="GET" action="{{ route('internal-journal-vouchers.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="external-lama" />
                <div class="w-40">
                    <label for="f_dari" class="mb-1 block text-xs font-medium text-muted-foreground">Tanggal Dari</label>
                    <input type="date" id="f_dari" name="dari" value="{{ $dari }}"
                           class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
                </div>
                <div class="w-40">
                    <label for="f_sampai" class="mb-1 block text-xs font-medium text-muted-foreground">Tanggal Sampai</label>
                    <input type="date" id="f_sampai" name="sampai" value="{{ $sampai }}"
                           class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
                </div>
                <div class="w-44">
                    <label for="f_status" class="mb-1 block text-xs font-medium text-muted-foreground">Status</label>
                    <select id="f_status" name="status"
                            class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground">
                        <option value="">Semua</option>
                        @foreach(\App\Models\JournalVoucher::STATUS_LABELS as $key => $label)
                            <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-[14rem] flex-1">
                    <label for="f_q" class="mb-1 block text-xs font-medium text-muted-foreground">Cari</label>
                    <input type="text" id="f_q" name="q" value="{{ $search }}" placeholder="Nomor JV / keterangan"
                           class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
                </div>
                <x-button type="submit" variant="outline" size="sm">Terapkan</x-button>
                <a href="{{ route('internal-journal-vouchers.index', ['tab' => 'external-lama']) }}" class="text-sm text-info underline">Reset</a>
            </form>
        </x-card>

        {{-- Toolbar --}}
        <div class="mb-2 flex flex-wrap items-center gap-2">
            <x-button size="sm" data-progress-action onclick="pushSelected(false)">Push Terpilih</x-button>
            <x-button variant="outline" size="sm" data-progress-action onclick="pushSelected(true)">Simulasi Terpilih</x-button>
            <x-button variant="outline" size="sm" data-progress-action onclick="pushAll()">Push Semua Siap ({{ number_format($eligibleIds->count()) }})</x-button>
            <x-button variant="outline" size="sm" data-progress-action onclick="refreshSelected()">Refresh Terpilih</x-button>
            <x-button variant="destructive" size="sm" data-progress-action onclick="revertSelected()">Revert Terpilih</x-button>
            <span class="text-xs text-muted-foreground">Nomor yang sudah ada di Accurate akan dilewati.</span>
        </div>

        {{-- Tabel --}}
        <x-card>
            <div class="table-container w-full overflow-x-auto overflow-y-hidden">
                <table class="w-full min-w-[1100px] caption-bottom text-sm whitespace-nowrap">
                    <thead>
                        <tr class="border-b border-border">
                            <th class="h-10 w-8 px-2 text-left">
                                <input type="checkbox" id="check_all" class="h-4 w-4 rounded border-border" title="Pilih semua di halaman ini" />
                            </th>
                            <th class="h-10 px-2 text-left font-semibold text-muted-foreground">Nomor JV</th>
                            <th class="h-10 px-2 text-left font-semibold text-muted-foreground">Tanggal</th>
                            <th class="h-10 px-2 text-left font-semibold text-muted-foreground">Keterangan</th>
                            <th class="h-10 px-2 text-right font-semibold text-muted-foreground">Baris</th>
                            <th class="h-10 px-2 text-right font-semibold text-muted-foreground">Debit</th>
                            <th class="h-10 px-2 text-left font-semibold text-muted-foreground">Status</th>
                            <th class="h-10 px-2 text-left font-semibold text-muted-foreground">Pesan</th>
                            <th class="h-10 px-2 text-right font-semibold text-muted-foreground">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($vouchers as $voucher)
                            @php
                                $badge = \App\Models\JournalVoucher::STATUS_BADGES[$voucher->status] ?? 'secondary';
                                $label = \App\Models\JournalVoucher::STATUS_LABELS[$voucher->status] ?? $voucher->status;
                            @endphp
                            <tr class="border-b border-border hover:bg-accent/40">
                                <td class="px-2 py-1.5">
                                    <input type="checkbox" class="row-check h-4 w-4 rounded border-border" value="{{ $voucher->id }}" />
                                </td>
                                <td class="px-2 py-1.5 font-mono text-xs text-foreground">{{ $voucher->number }}</td>
                                <td class="px-2 py-1.5 text-muted-foreground">{{ $voucher->trans_date?->format('d/m/Y') ?? '-' }}</td>
                                <td class="max-w-[360px] truncate px-2 py-1.5 text-muted-foreground" title="{{ $voucher->description }}">
                                    {{ \Illuminate\Support\Str::limit((string) $voucher->description, 80) }}
                                </td>
                                <td class="px-2 py-1.5 text-right text-muted-foreground">{{ number_format($voucher->lines_count) }}</td>
                                <td class="px-2 py-1.5 text-right font-medium text-foreground">Rp {{ number_format((float) $voucher->amount, 2, ',', '.') }}</td>
                                <td class="px-2 py-1.5"><x-badge :type="$badge">{{ $label }}</x-badge></td>
                                <td class="max-w-[320px] truncate px-2 py-1.5 text-xs text-muted-foreground" title="{{ $voucher->message }}">
                                    {{ \Illuminate\Support\Str::limit((string) $voucher->message, 70) }}
                                </td>
                                <td class="px-2 py-1.5 text-right">
                                    <button type="button" class="detail-btn text-xs font-semibold text-info underline disabled:opacity-50" onclick="showDetail({{ $voucher->id }})">Detail</button>
                                </td>
                            </tr>
                        @empty
                            <tr class="border-b border-border">
                                <td colspan="9" class="px-2 py-6 text-center text-muted-foreground">
                                    Belum ada data Jurnal Voucher. Import file XML pada tab External Lama.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>

        {{-- Progress Modal --}}
        <dialog id="process_modal" class="modal" oncancel="event.preventDefault()">
            <div class="modal-box max-w-lg">
                <h3 class="font-bold text-lg text-foreground" id="process_title">Memproses…</h3>
                <p class="mt-1 text-sm text-muted-foreground" id="process_subtitle"></p>

                <div class="mt-4">
                    <div class="h-3 w-full overflow-hidden rounded-full bg-secondary">
                        <div id="process_bar" class="h-full bg-primary transition-all" style="width:0%"></div>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-xs text-muted-foreground">
                        <span id="process_count">0 / 0</span>
                        <span id="process_percent">0%</span>
                    </div>
                </div>

                <div id="process_summary" class="mt-3 text-sm text-foreground"></div>
                <div id="process_error" class="mt-3 hidden rounded border border-destructive/40 bg-destructive/10 p-2 text-xs text-destructive"></div>

                <div class="modal-action">
                    <button id="process_close" type="button" class="btn btn-ghost" disabled onclick="closeProcess()">Tutup</button>
                    <button id="process_reload" type="button" class="btn btn-primary hidden" onclick="location.reload()">Muat Ulang</button>
                </div>
            </div>
        </dialog>

        {{-- Detail Modal --}}
        <dialog id="detail_modal" class="modal">
            <div class="modal-box max-w-5xl">
                <h3 class="font-bold text-lg text-foreground" id="detail_title">Detail Jurnal Voucher</h3>
                <div id="detail_body" class="py-3 text-sm"></div>
                <div class="modal-action">
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('detail_modal').close()">Tutup</button>
                </div>
            </div>
            <form method="dialog" class="modal-backdrop"><button>close</button></form>
        </dialog>

        {{-- Import Modal --}}
        <dialog id="import_modal" class="modal">
            <div class="modal-box">
                <h3 class="font-bold text-lg text-foreground">Import XML Jurnal Voucher</h3>
                <p class="py-2 text-sm text-muted-foreground">
                    Upload file XML Accurate Desktop berisi <code>TRANSACTIONS/JV</code>
                    (contoh: <code>Journal Voucher - 202601.xml</code>). Data ditambahkan/diperbarui
                    berdasarkan nomor JV; file yang sama aman diulang.
                </p>

                <form action="{{ route('internal-journal-vouchers.import') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="py-4">
                        <label for="file" class="block text-sm font-medium text-muted-foreground mb-2">File XML</label>
                        <input type="file" id="file" name="file" accept=".xml,application/xml,text/xml" required
                               class="block w-full text-sm text-muted-foreground file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary file:text-primary-foreground hover:file:bg-primary/90 cursor-pointer" />
                        @error('file')
                            <p class="mt-2 text-sm text-destructive">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="modal-action">
                        <button type="submit" class="btn btn-primary">Upload &amp; Import</button>
                        <button type="button" class="btn btn-ghost" onclick="document.getElementById('import_modal').close()">Batal</button>
                    </div>
                </form>
            </div>
            <form method="dialog" class="modal-backdrop"><button>close</button></form>
        </dialog>

        <script>
            (function () {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const urls = {
                    push: @json(route('internal-journal-vouchers.push')),
                    revert: @json(route('internal-journal-vouchers.revert')),
                    refresh: @json(route('internal-journal-vouchers.refresh')),
                    detail: @json(url('/internal/journal-vouchers')),
                };
                const allEligible = @json($eligibleIds->all());

                const checkAll = document.getElementById('check_all');
                checkAll?.addEventListener('change', function () {
                    document.querySelectorAll('.row-check').forEach(cb => { cb.checked = checkAll.checked; });
                });

                function selectedIds() {
                    return Array.from(document.querySelectorAll('.row-check:checked')).map(cb => Number(cb.value));
                }

                async function postJson(url, body) {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify(body),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok || data.ok === false) {
                        throw new Error(data.message || 'Permintaan gagal (HTTP ' + response.status + ').');
                    }
                    return data;
                }

                let busy = false;
                let processDone = 0;
                let processTotal = 0;
                const processModal = document.getElementById('process_modal');
                const processBar = document.getElementById('process_bar');
                const processCount = document.getElementById('process_count');
                const processPercent = document.getElementById('process_percent');
                const processTitle = document.getElementById('process_title');
                const processSubtitle = document.getElementById('process_subtitle');
                const processSummary = document.getElementById('process_summary');
                const processError = document.getElementById('process_error');
                const processClose = document.getElementById('process_close');
                const processReload = document.getElementById('process_reload');

                function setBusy(state) {
                    busy = state;
                    document.querySelectorAll('[data-progress-action], .detail-btn').forEach(function (el) {
                        el.disabled = state;
                    });
                }

                function statusLabel(status) {
                    return ({
                        exists: 'Sudah ada',
                        sent: 'Dibuat',
                        failed: 'Gagal',
                        skipped: 'Dilewati',
                        ready: 'Siap',
                        missing: 'Tidak ditemukan',
                        reverted: 'Dihapus',
                    })[status] || status;
                }

                function summarize(results) {
                    const counts = {};
                    results.forEach(row => { counts[row.status] = (counts[row.status] || 0) + 1; });
                    return Object.entries(counts)
                        .map(([status, count]) => count + ' ' + statusLabel(status))
                        .join(', ');
                }

                function summaryHtml(results) {
                    const counts = {};
                    results.forEach(row => { counts[row.status] = (counts[row.status] || 0) + 1; });
                    const rows = Object.entries(counts)
                        .map(([status, count]) => '<div class="flex justify-between gap-4"><span>' + statusLabel(status) + '</span><span class="font-semibold">' + count + '</span></div>')
                        .join('');
                    return rows || '<span class="text-muted-foreground">Tidak ada hasil.</span>';
                }

                function updateProcess(done, total) {
                    processDone = done;
                    processTotal = total;
                    const percent = total > 0 ? Math.round((done / total) * 100) : 0;
                    processBar.style.width = percent + '%';
                    processCount.textContent = done + ' / ' + total;
                    processPercent.textContent = percent + '%';
                }

                function openProcess(title, subtitle, total, options) {
                    options = options || {};
                    processTitle.textContent = title;
                    processSubtitle.textContent = subtitle || '';
                    processSummary.innerHTML = '';
                    processError.classList.add('hidden');
                    processError.textContent = '';
                    processClose.disabled = true;
                    processReload.classList.add('hidden');
                    processReload.dataset.enabled = options.reload ? '1' : '0';
                    updateProcess(0, total);
                    setBusy(true);
                    if (!processModal.open) processModal.showModal();
                }

                function finishProcess(results, total) {
                    updateProcess(total, total);
                    processSummary.innerHTML = '<p class="mb-1 text-xs font-semibold text-muted-foreground">Ringkasan</p>' + summaryHtml(results);
                    processError.classList.add('hidden');
                    processClose.disabled = false;
                    if (processReload.dataset.enabled === '1') processReload.classList.remove('hidden');
                    setBusy(false);
                }

                function failProcess(message) {
                    updateProcess(processDone, processTotal);
                    processError.textContent = message;
                    processError.classList.remove('hidden');
                    processClose.disabled = false;
                    if (processReload.dataset.enabled === '1') processReload.classList.remove('hidden');
                    setBusy(false);
                }

                window.closeProcess = function () {
                    if (busy) return;
                    processModal.close();
                };

                async function postJson(url, body) {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify(body),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok || data.ok === false) {
                        throw new Error(data.message || 'Permintaan gagal (HTTP ' + response.status + ').');
                    }
                    return data;
                }

                async function postInChunks(url, ids, extra) {
                    const size = 5;
                    let results = [];
                    for (let i = 0; i < ids.length; i += size) {
                        const data = await postJson(url, Object.assign({ ids: ids.slice(i, i + size) }, extra || {}));
                        results = results.concat(data.results || []);
                        updateProcess(results.length, ids.length);
                    }
                    return results;
                }

                window.pushSelected = async function (dryRun) {
                    const ids = selectedIds();
                    if (!ids.length) { alert('Centang minimal satu JV.'); return; }
                    if (!dryRun && !confirm('Kirim ' + ids.length + ' JV ke Accurate Online?')) return;

                    openProcess(
                        dryRun ? 'Simulasi Push' : 'Push JV ke Accurate',
                        dryRun ? 'Tidak ada data yang dikirim ke Accurate.' : 'Nomor yang sudah ada akan dilewati.',
                        ids.length,
                        { reload: !dryRun }
                    );

                    try {
                        const results = await postInChunks(urls.push, ids, { dry_run: dryRun ? 1 : 0 });
                        finishProcess(results, ids.length);
                    } catch (e) {
                        failProcess(e.message);
                    }
                };

                window.pushAll = async function () {
                    if (!allEligible.length) { alert('Tidak ada JV yang siap dikirim pada filter ini.'); return; }
                    if (!confirm('Kirim semua ' + allEligible.length + ' JV siap pada filter ini ke Accurate Online?')) return;

                    openProcess('Push Semua JV', 'Nomor yang sudah ada akan dilewati.', allEligible.length, { reload: true });

                    try {
                        const results = await postInChunks(urls.push, allEligible, { dry_run: 0 });
                        finishProcess(results, allEligible.length);
                    } catch (e) {
                        failProcess(e.message);
                    }
                };

                window.refreshSelected = async function () {
                    const ids = selectedIds();
                    if (!ids.length) { alert('Centang minimal satu JV.'); return; }

                    openProcess('Refresh Status', 'Mengecek nomor JV ke Accurate Online.', ids.length, { reload: true });

                    try {
                        const results = await postInChunks(urls.refresh, ids);
                        finishProcess(results, ids.length);
                    } catch (e) {
                        failProcess(e.message);
                    }
                };

                window.revertSelected = async function () {
                    const ids = selectedIds();
                    if (!ids.length) { alert('Centang minimal satu JV.'); return; }
                    if (!confirm('Hapus ' + ids.length + ' JV yang dibuat aplikasi ini dari Accurate Online?')) return;

                    openProcess('Revert JV', 'Menghapus JV yang dibuat aplikasi ini dari Accurate Online.', ids.length, { reload: true });

                    try {
                        const results = await postInChunks(urls.revert, ids);
                        finishProcess(results, ids.length);
                    } catch (e) {
                        failProcess(e.message);
                    }
                };

                async function fetchJson(url, timeoutMs) {
                    const controller = new AbortController();
                    const timer = setTimeout(() => controller.abort(), timeoutMs || 15000);

                    try {
                        const response = await fetch(url, {
                            headers: { 'Accept': 'application/json' },
                            signal: controller.signal,
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok || data.ok === false) {
                            throw new Error(data.message || 'Gagal memuat detail (HTTP ' + response.status + ').');
                        }
                        return data;
                    } catch (e) {
                        if (e.name === 'AbortError') {
                            throw new Error('Server belum merespons dalam 15 detik. Coba lagi.');
                        }
                        throw e;
                    } finally {
                        clearTimeout(timer);
                    }
                }

                window.showDetail = async function (id) {
                    if (busy) {
                        alert('Sedang ada proses push/refresh. Tunggu sampai selesai, lalu buka Detail.');
                        return;
                    }

                    const modal = document.getElementById('detail_modal');
                    const body = document.getElementById('detail_body');
                    const title = document.getElementById('detail_title');
                    body.innerHTML = '<p class="text-muted-foreground">Memuat…</p>';
                    if (!modal.open) modal.showModal();

                    try {
                        const data = await fetchJson(urls.detail + '/' + id, 15000);
                        const v = data.voucher;
                        title.textContent = v.number + ' — ' + v.status_label;
                        const rows = (v.lines || []).map(line => {
                            const partner = line.customer_no ? ('Customer: ' + line.customer_no)
                                : (line.vendor_no ? ('Vendor: ' + line.vendor_no) : '');
                            return '<tr class="border-b border-border">' +
                                '<td class="py-1 pr-2 font-mono text-xs">' + (line.account_internal || '') + '</td>' +
                                '<td class="py-1 pr-2 font-mono text-xs">' + (line.account_external || '<span class="text-destructive">belum mapping</span>') + '</td>' +
                                '<td class="py-1 pr-2 text-xs">' + (line.account_name || '') + '</td>' +
                                '<td class="py-1 pr-2 text-right text-xs">' + (line.debit ? line.debit.toLocaleString('id-ID') : '') + '</td>' +
                                '<td class="py-1 pr-2 text-right text-xs">' + (line.credit ? line.credit.toLocaleString('id-ID') : '') + '</td>' +
                                '<td class="py-1 pr-2 text-xs">' + (line.description || '') + (partner ? '<br><span class="text-muted-foreground">' + partner + '</span>' : '') + '</td>' +
                                '</tr>';
                        }).join('');

                        body.innerHTML =
                            '<div class="mb-2 text-xs text-muted-foreground">Tanggal ' + (v.trans_date || '-') +
                            ' • Total debit Rp ' + Number(v.amount || 0).toLocaleString('id-ID') +
                            (v.accurate_id ? ' • Accurate ID ' + v.accurate_id : '') + '</div>' +
                            '<p class="mb-2 text-xs text-muted-foreground">' + (v.description || '') + '</p>' +
                            (v.message ? '<p class="mb-2 text-xs text-warning">' + v.message + '</p>' : '') +
                            '<div class="overflow-x-auto"><table class="w-full text-sm">' +
                            '<thead><tr class="border-b border-border text-left text-xs text-muted-foreground">' +
                            '<th class="py-1 pr-2">Akun XML</th><th class="py-1 pr-2">Akun Online</th><th class="py-1 pr-2">Nama</th>' +
                            '<th class="py-1 pr-2 text-right">Debit</th><th class="py-1 pr-2 text-right">Kredit</th><th class="py-1 pr-2">Keterangan</th>' +
                            '</tr></thead><tbody>' + rows + '</tbody></table></div>';
                    } catch (e) {
                        body.innerHTML = '<p class="text-destructive">' + e.message + '</p>' +
                            '<button type="button" class="mt-2 rounded-md border border-border px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-accent" onclick="showDetail(' + id + ')">Coba Lagi</button>';
                    }
                };
            })();
        </script>
    @endif
</x-layouts.app>
