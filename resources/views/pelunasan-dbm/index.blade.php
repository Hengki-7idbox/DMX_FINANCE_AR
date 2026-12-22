<x-layouts.app>
    <x-slot name="header">
        <x-page-header
            title="Pelunasan Finance AR (DBM)"
            description="Upload XML pelunasan dari Accurate Desktop, konversi otomatis ke format external, lalu kirim ke Accurate Online.">
        </x-page-header>
    </x-slot>

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif
    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif
    @if(session('warnings'))
        <x-alert type="warning" class="mb-4">
            <ul class="list-disc pl-4 space-y-1">
                @foreach(session('warnings') as $w)
                    <li>{{ $w }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    {{-- Tab --}}
    <div class="mb-4 inline-flex rounded-lg border border-border bg-card p-1">
        <a href="{{ route('pelunasan-dbm.index', ['tab' => 'upload']) }}"
           class="rounded-md px-4 py-2 text-sm font-medium {{ $tab === 'upload' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            Upload XML
        </a>
        <a href="{{ route('pelunasan-dbm.index', ['tab' => 'data']) }}"
           class="rounded-md px-4 py-2 text-sm font-medium {{ $tab === 'data' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            Pelunasan
        </a>
    </div>

    @if($tab === 'upload')
        <div class="grid gap-4 lg:grid-cols-3">
            <x-card title="Upload XML Accurate Desktop" class="lg:col-span-2">
                <form id="upload_form" method="POST" action="{{ route('pelunasan-dbm.upload') }}" enctype="multipart/form-data" class="mt-2 space-y-4">
                    @csrf
                    <label for="xml_file"
                           class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-border bg-background px-6 py-12 text-center hover:border-primary/60 hover:bg-accent/40">
                        <svg class="h-8 w-8 text-muted-foreground" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                        </svg>
                        <span class="text-sm font-medium text-foreground">Tarik file .xml ke sini atau klik untuk pilih</span>
                        <span class="text-xs text-muted-foreground">Format NMEXML / CUSTOMERRECEIPT (export Accurate 5 Deluxe)</span>
                        <span id="file_label" class="mt-1 text-xs font-semibold text-primary"></span>
                        <input id="xml_file" name="xml_file" type="file" accept=".xml,text/xml,application/xml" class="hidden" required>
                    </label>

                    <div class="flex items-center justify-between">
                        <p class="text-xs text-muted-foreground">
                            Hanya dokumen <strong>DBM</strong> (uang masuk) yang diproses. Baris DKM dilewati otomatis.
                        </p>
                        <x-button type="submit" id="btn_upload">Upload & Baca XML</x-button>
                    </div>
                </form>
            </x-card>

            <x-card title="Aturan Konversi">
                <dl class="mt-2 space-y-2 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Rekening bank</dt>
                        <dd class="font-medium text-foreground">{{ $bankNo }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Akun diskon PPN</dt>
                        <dd class="font-medium text-foreground">{{ $discAccount }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Metode pembayaran</dt>
                        <dd class="font-medium text-foreground">{{ $paymentMethod }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Nomor receipt</dt>
                        <dd class="font-medium text-foreground">DBM (dari internal)</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">API Accurate</dt>
                        <dd class="font-medium {{ $apiConfigured ? 'text-success' : 'text-destructive' }}">
                            {{ $apiConfigured ? 'Terhubung' : 'Belum dikonfigurasi' }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Cabang</dt>
                        <dd class="font-medium text-foreground">{{ $branch }}</dd>
                    </div>
                </dl>
                <p class="mt-3 text-xs text-muted-foreground">
                    Semua angka pembayaran/diskon diambil apa adanya dari XML. Tambahan hanya
                    <strong>diskon PPN</strong> (akun {{ $discAccount }}) karena invoice Accurate Online memakai PPN:
                    penuh bila pembayaran menutup DPP, proporsional bila sebagian.
                    Sisa ≤ 25.000 ditutup sebagai biaya: tepat 10.000 → <code>602200</code>
                    (Pos &amp; Meterai), lainnya → <code>602100</code> (Administrasi Bank).
                    Cabang terdeteksi otomatis dari nomor DBM (SBY-* = Surabaya).
                </p>
            </x-card>
        </div>

        <x-card title="Riwayat Upload" class="mt-4">
            <form id="upload_delete_form" method="POST" action="{{ route('pelunasan-dbm.delete-uploads') }}" class="mt-2">
                @csrf
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <span id="upload_sel_count" class="text-xs text-muted-foreground">0 dipilih</span>
                        <x-button type="submit" id="btn_delete_uploads" size="sm" variant="destructive" disabled>
                            Hapus terpilih
                        </x-button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Upload yang receipt-nya sudah terkirim tidak bisa dihapus. Revert dulu di tab Pelunasan.
                    </p>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-border text-left text-muted-foreground">
                            <tr>
                                <th class="w-8 px-2 py-2 font-medium">
                                    <input type="checkbox" id="check_all_uploads"
                                           class="h-4 w-4 rounded border-border" aria-label="Pilih semua upload">
                                </th>
                                <th class="px-2 py-2 font-medium">File</th>
                                <th class="px-2 py-2 font-medium">Cabang</th>
                                <th class="px-2 py-2 font-medium">Waktu</th>
                                <th class="px-2 py-2 font-medium text-right">Receipt</th>
                                <th class="px-2 py-2 font-medium text-right">Baris</th>
                                <th class="px-2 py-2 font-medium text-right">Total</th>
                                <th class="px-2 py-2 font-medium text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($uploads as $up)
                                @php $locked = (int) ($up->sent_count ?? 0) > 0; @endphp
                                <tr class="border-b border-border/60">
                                    <td class="px-2 py-2">
                                        <input type="checkbox" class="upload-check h-4 w-4 rounded border-border"
                                               name="ids[]" value="{{ $up->id }}"
                                               aria-label="Pilih {{ $up->file_name }}"
                                               {{ $locked ? 'disabled' : '' }}>
                                    </td>
                                    <td class="px-2 py-2 text-foreground">{{ $up->file_name }}</td>
                                    <td class="px-2 py-2">
                                        <span class="inline-flex items-center rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-foreground">{{ $up->branch ?: 'JKT' }}</span>
                                    </td>
                                    <td class="px-2 py-2 text-muted-foreground">{{ $up->created_at?->format('d/m/Y H:i') }}</td>
                                    <td class="px-2 py-2 text-right">{{ $up->receipt_count }}</td>
                                    <td class="px-2 py-2 text-right">{{ $up->line_count }}</td>
                                    <td class="px-2 py-2 text-right">{{ number_format((float) $up->total_amount, 0, ',', '.') }}</td>
                                    <td class="px-2 py-2 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            <a class="text-primary hover:underline"
                                               href="{{ route('pelunasan-dbm.index', ['tab' => 'data', 'upload' => $up->id]) }}">Lihat</a>
                                            @if($locked)
                                                <span class="text-xs text-muted-foreground"
                                                      title="Masih ada {{ $up->sent_count }} receipt terkirim">
                                                    {{ $up->sent_count }} terkirim
                                                </span>
                                            @else
                                                <button type="button"
                                                        class="text-xs text-destructive underline"
                                                        onclick="deleteUpload({{ $up->id }}, @js($up->file_name))">
                                                    Hapus
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-2 py-6 text-center text-muted-foreground">Belum ada file diupload.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </form>
            <div class="mt-3">{{ $uploads->links() }}</div>
        </x-card>

        <script>
            (function () {
                var form = document.getElementById('upload_delete_form');
                if (!form) return;

                var countEl = document.getElementById('upload_sel_count');
                var btn = document.getElementById('btn_delete_uploads');
                var all = document.getElementById('check_all_uploads');
                var boxes = function () {
                    return Array.prototype.slice.call(form.querySelectorAll('.upload-check:not(:disabled)'));
                };

                function sync() {
                    var checked = boxes().filter(function (cb) { return cb.checked; }).length;
                    var total = boxes().length;
                    countEl.textContent = checked + ' dipilih';
                    btn.disabled = checked === 0;

                    if (all) {
                        all.checked = total > 0 && checked === total;
                        all.indeterminate = checked > 0 && checked < total;
                    }
                }

                if (all) {
                    all.addEventListener('change', function () {
                        boxes().forEach(function (cb) { cb.checked = all.checked; });
                        sync();
                    });
                }

                boxes().forEach(function (cb) { cb.addEventListener('change', sync); });

                form.addEventListener('submit', function (e) {
                    var checked = boxes().filter(function (cb) { return cb.checked; }).length;
                    if (checked === 0) {
                        e.preventDefault();
                        return;
                    }
                    if (!confirm('Hapus ' + checked + ' upload terpilih? Semua receipt yang belum terkirim di dalamnya akan dihapus.')) {
                        e.preventDefault();
                    }
                });

                window.deleteUpload = function (id, name) {
                    if (!confirm('Hapus upload "' + name + '"? Semua receipt yang belum terkirim di dalamnya akan dihapus.')) {
                        return;
                    }
                    boxes().forEach(function (cb) { cb.checked = false; });
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'ids[]';
                    input.value = id;
                    form.appendChild(input);
                    form.submit();
                };

                sync();
            })();
        </script>
    @else
        @php
            $badges = [
                'ready' => ['Siap', 'bg-info/10 text-info ring-info/30'],
                'sent' => ['Terkirim', 'bg-success/10 text-success ring-success/30'],
                'failed' => ['Gagal', 'bg-destructive/10 text-destructive ring-destructive/30'],
                'skipped' => ['Dilewati', 'bg-muted text-muted-foreground ring-border'],
                'reverted' => ['Direvert', 'bg-warning/10 text-warning ring-warning/30'],
            ];
        @endphp

        @if(!empty($unmappedAccounts) || !empty($unmappedCustomers))
            <x-alert type="info" class="mb-4">
                <div class="font-medium">Perlu perhatian sebelum kirim:</div>
                <ul class="mt-1 list-disc space-y-1 pl-4">
                    @foreach($unmappedAccounts as $acc => $info)
                        <li>
                            Akun <strong>{{ $acc }}</strong> ({{ $info['jenis'] }}, {{ $info['branch'] }}) belum dipetakan.
                            <a class="text-primary underline" href="{{ route('mapping-accounts.index') }}">Petakan sekarang</a>
                        </li>
                    @endforeach
                    @foreach($unmappedCustomers as $code => $count)
                        <li>
                            Customer <strong>{{ $code }}</strong> belum punya mapping ({{ $count }} receipt).
                            <a class="text-primary underline" href="{{ route('mapping-customers.index') }}">Buat mapping</a>
                        </li>
                    @endforeach
                </ul>
            </x-alert>
        @endif

        <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            @foreach([
                'Total' => $summary['total'],
                'Siap' => $summary['ready'],
                'Terkirim' => $summary['sent'],
                'Gagal' => $summary['failed'],
                'Dilewati' => $summary['skipped'],
                'Direvert' => $summary['reverted'],
            ] as $label => $value)
                <div class="rounded-lg border border-border bg-card p-3">
                    <div class="text-xs text-muted-foreground">{{ $label }}</div>
                    <div class="text-xl font-semibold text-foreground">{{ $value }}</div>
                </div>
            @endforeach
        </div>

        <x-card>
            <form method="GET" action="{{ route('pelunasan-dbm.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="data">
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Upload</label>
                    <select name="upload" class="h-9 min-w-[16rem] rounded-md border border-border bg-background px-2 text-sm">
                        @foreach($uploadOptions as $up)
                            <option value="{{ $up->id }}" @selected($selectedUpload && $selectedUpload->id === $up->id)>
                                {{ $up->file_name }} — {{ $up->created_at?->format('d/m/Y H:i') }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Cabang</label>
                    <select name="branch" class="h-9 rounded-md border border-border bg-background px-2 text-sm">
                        <option value="">Semua</option>
                        <option value="JKT" @selected(request('branch') === 'JKT')>Jakarta</option>
                        <option value="SBY" @selected(request('branch') === 'SBY')>Surabaya</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Bulan</label>
                    <select name="bulan" class="h-9 rounded-md border border-border bg-background px-2 text-sm">
                        <option value="0">Semua</option>
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" @selected($bulan === $m)>{{ $m }}</option>
                        @endfor
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Tahun</label>
                    <select name="tahun" class="h-9 rounded-md border border-border bg-background px-2 text-sm">
                        <option value="0">Semua</option>
                        @foreach(collect($monthOptions)->pluck('y')->unique()->sortDesc() as $y)
                            <option value="{{ $y }}" @selected($tahun === $y)>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Status</label>
                    <select name="status" class="h-9 rounded-md border border-border bg-background px-2 text-sm">
                        <option value="">Semua</option>
                        @foreach($badges as $key => $b)
                            <option value="{{ $key }}" @selected($statusFilter === $key)>{{ $b[0] }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="flex items-center gap-2 text-xs text-muted-foreground">
                    <input type="checkbox" name="all" value="1" @checked($showAll) class="h-4 w-4 rounded border-border">
                    Semua upload
                </label>
                <x-button type="submit" variant="outline" size="sm">Terapkan</x-button>
            </form>
        </x-card>

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <span id="sel_count" class="text-xs text-muted-foreground">0 dipilih</span>
            <x-button id="btn_dry_run" size="sm" variant="outline" disabled>Simulasi (tidak kirim)</x-button>
            <x-button id="btn_push" size="sm" disabled>Kirim ke Accurate</x-button>
            <x-button id="btn_journal_bulk" size="sm" variant="outline" disabled>Buat Jurnal Terpilih</x-button>
            <x-button id="btn_revalidate" size="sm" variant="outline">Cek ulang mapping</x-button>
            <x-button id="btn_revert" size="sm" variant="destructive" disabled>Revert terpilih</x-button>
        </div>

        <div class="mt-2 flex flex-wrap items-end gap-2 rounded-lg border border-destructive/30 bg-destructive/5 p-2">
            <div>
                <label for="delete_from" class="mb-1 block text-[11px] font-medium text-muted-foreground">Hapus dari</label>
                <input type="date" id="delete_from" value="{{ $deleteFrom }}"
                       class="h-8 rounded-md border border-border bg-background px-2 text-xs">
            </div>
            <div>
                <label for="delete_to" class="mb-1 block text-[11px] font-medium text-muted-foreground">s/d</label>
                <input type="date" id="delete_to" value="{{ $deleteTo }}"
                       class="h-8 rounded-md border border-border bg-background px-2 text-xs">
            </div>
            <x-button id="btn_delete_range" size="sm" variant="destructive">Hapus Receipt</x-button>
            <span class="text-[11px] text-muted-foreground">
                {{ $deleteUploadName ?: 'Semua upload' }}
                @foreach(($deleteCounts ?? []) as $st => $n)
                    · {{ $st }} {{ $n }}
                @endforeach
            </span>
        </div>

        <x-card class="mt-3">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-border text-left text-muted-foreground">
                        <tr>
                            <th class="px-2 py-2">
                                <input type="checkbox" id="check_all" class="h-4 w-4 rounded border-border" aria-label="Pilih semua">
                            </th>
                            <th class="px-2 py-2 font-medium">No. DBM</th>
                            <th class="px-2 py-2 font-medium">Cabang</th>
                            <th class="px-2 py-2 font-medium">Tanggal</th>
                            <th class="px-2 py-2 font-medium">Customer</th>
                            <th class="px-2 py-2 font-medium">Invoice</th>
                            <th class="px-2 py-2 font-medium text-right">Jumlah</th>
                            <th class="px-2 py-2 font-medium">PPN</th>
                            <th class="px-2 py-2 font-medium">Status</th>
                            <th class="px-2 py-2 font-medium">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($receipts as $r)
                            @php $b = $badges[$r->status] ?? [$r->status, 'bg-muted text-muted-foreground ring-border']; @endphp
                            <tr class="border-b border-border/60 align-top">
                                <td class="px-2 py-2">
                                    <input type="checkbox" class="row-check h-4 w-4 rounded border-border"
                                           value="{{ $r->id }}" aria-label="Pilih {{ $r->sequence_no }}">
                                </td>
                                <td class="px-2 py-2 font-medium text-foreground">{{ $r->sequence_no }}</td>
                                <td class="px-2 py-2">
                                    <span class="inline-flex items-center rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-foreground">{{ $r->branch ?: 'JKT' }}</span>
                                </td>
                                <td class="px-2 py-2 text-muted-foreground">{{ $r->payment_date?->format('d/m/Y') }}</td>
                                <td class="px-2 py-2 text-foreground">
                                    {{ $r->bill_to_id }}
                                    <span class="text-muted-foreground">→</span>
                                    {{ $r->bill_to_id_ext ?: '—' }}
                                </td>
                                <td class="px-2 py-2 text-muted-foreground">
                                    @foreach($r->lines->take(3) as $line)
                                        <div>{{ $line->ar_invoice_id }} · {{ number_format((float) $line->payment_amount, 0, ',', '.') }}</div>
                                    @endforeach
                                    @if($r->lines->count() > 3)
                                        <div class="text-xs">+{{ $r->lines->count() - 3 }} invoice lain</div>
                                    @endif
                                </td>
                                <td class="px-2 py-2 text-right text-foreground">{{ number_format((float) $r->cheque_amount, 0, ',', '.') }}</td>
                                <td class="px-2 py-2 text-muted-foreground">
                                    @php
                                        $ppnTotal = (float) $r->lines->sum(fn ($l) => (float) $l->ppn_discount);
                                        $xmlTotal = (float) $r->lines->sum(fn ($l) => $l->xmlDiscountTotal());
                                        $feeTotal = (float) $r->lines->sum(fn ($l) => (float) $l->fee_amount);
                                    @endphp
                                    <div>{{ $r->is_ppn ? 'PPN' : 'Non PPN' }}</div>
                                    @if($ppnTotal > 0 || $xmlTotal > 0 || $feeTotal > 0)
                                        <div class="text-xs">
                                            diskon {{ number_format($ppnTotal + $xmlTotal, 0, ',', '.') }}
                                            @if($feeTotal > 0)
                                                · biaya {{ number_format($feeTotal, 0, ',', '.') }}
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="px-2 py-2">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $b[1] }}">{{ $b[0] }}</span>
                                    @if($r->accurate_number)
                                        <div class="mt-1 text-xs text-muted-foreground">{{ $r->accurate_number }}</div>
                                    @endif
                                </td>
                                <td class="px-2 py-2 max-w-[22rem] text-xs text-muted-foreground">
                                    <div>{{ $r->message }}</div>
                                    @if(in_array($r->status, ['ready', 'failed', 'reverted'], true))
                                        <button type="button"
                                                class="btn-push-row mt-1 inline-flex items-center rounded-md border border-border bg-background px-2 py-1 text-[11px] font-medium text-foreground hover:bg-accent"
                                                data-id="{{ $r->id }}"
                                                data-number="{{ $r->sequence_no }}">
                                            Kirim
                                        </button>
                                    @endif
                                    @if(in_array($r->status, ['failed', 'reverted'], true))
                                        <button type="button"
                                                class="btn-journal mt-1 inline-flex items-center rounded-md border border-border bg-background px-2 py-1 text-[11px] font-medium text-foreground hover:bg-accent"
                                                data-id="{{ $r->id }}"
                                                data-number="{{ $r->sequence_no }}">
                                            Buat Jurnal
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-2 py-8 text-center text-muted-foreground">Belum ada data pelunasan untuk filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $receipts->links() }}</div>
        </x-card>

        {{-- Modal hasil --}}
        <dialog id="result_modal" class="w-full max-w-3xl rounded-lg border border-border bg-card p-0 text-foreground backdrop:bg-black/50">
            <div class="flex items-center justify-between border-b border-border px-4 py-3">
                <h3 id="result_title" class="text-base font-semibold">Hasil</h3>
                <button type="button" id="result_close_x" class="text-muted-foreground hover:text-foreground" onclick="closeResultModal()">✕</button>
            </div>
            <div class="max-h-[70vh] overflow-y-auto p-4">
                <div id="result_progress" class="mb-3 hidden">
                    <div class="mb-1 flex items-center justify-between gap-3 text-xs text-muted-foreground">
                        <span id="result_progress_text">Menyiapkan…</span>
                        <span id="result_progress_pct">0%</span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-border">
                        <div id="result_progress_bar" class="h-full rounded-full bg-primary transition-all duration-300" style="width: 0%"></div>
                    </div>
                </div>
                <div id="result_summary" class="mb-3 text-sm text-muted-foreground"></div>
                <div id="result_body" class="space-y-2"></div>
            </div>
            <div class="flex justify-end gap-2 border-t border-border px-4 py-3">
                <x-button type="button" variant="outline" size="sm" id="result_close_btn" onclick="closeResultModal()">Tutup</x-button>
            </div>
        </dialog>

        <script>
            (function () {
                var CSRF = @json(csrf_token());
                var PUSH_URL = @json(route('pelunasan-dbm.push'));
                var REVERT_URL = @json(route('pelunasan-dbm.revert'));
                var SIMULATE_URL = @json(route('pelunasan-dbm.simulate'));
                var REVALIDATE_URL = @json(route('pelunasan-dbm.revalidate'));
                var JOURNAL_BULK_URL = @json(route('pelunasan-dbm.journal-bulk'));
                var DELETE_URL = @json(route('pelunasan-dbm.delete-range'));
                var DELETE_UPLOAD_ID = @json($deleteUploadId);
                var DELETE_BRANCH = @json($branchFilter !== '' ? $branchFilter : null);
                var UPLOAD_ID = @json($deleteUploadId);
                var DELETE_UPLOAD_NAME = @json($deleteUploadName);
                var DELETE_COUNTS = @json($deleteCounts ?? []);
                var selected = new Set();
                var shouldReload = false;
                var busy = false;
                var CHUNK_SIZE = 5;

                function rows() { return Array.prototype.slice.call(document.querySelectorAll('.row-check')); }
                function sync() {
                    var n = selected.size;
                    document.getElementById('sel_count').textContent = n + ' dipilih';
                    document.getElementById('btn_dry_run').disabled = busy || n === 0;
                    document.getElementById('btn_push').disabled = busy || n === 0;
                    document.getElementById('btn_journal_bulk').disabled = busy || n === 0;
                    document.getElementById('btn_revert').disabled = busy || n === 0;
                    document.getElementById('btn_revalidate').disabled = busy;
                    document.getElementById('btn_delete_range').disabled = busy;
                }

                document.getElementById('check_all').addEventListener('change', function () {
                    if (busy) { this.checked = !this.checked; return; }
                    var on = this.checked;
                    rows().forEach(function (cb) {
                        cb.checked = on;
                        var id = parseInt(cb.value, 10);
                        if (on) selected.add(id); else selected.delete(id);
                    });
                    sync();
                });

                rows().forEach(function (cb) {
                    cb.addEventListener('change', function () {
                        var id = parseInt(cb.value, 10);
                        if (cb.checked) selected.add(id); else selected.delete(id);
                        sync();
                    });
                });

                function post(url, payload) {
                    return fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': CSRF,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    }).then(function (res) {
                        return res.json().then(function (j) {
                            if (!res.ok) throw new Error(j.message || ('HTTP ' + res.status));
                            return j;
                        });
                    });
                }

                function esc(v) {
                    return String(v == null ? '' : v)
                        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                }

                function fmt(v) {
                    return Number(v || 0).toLocaleString('id-ID');
                }

                function linesTable(lines) {
                    if (!lines || !lines.length) return '';
                    var html = '<table class="mt-2 w-full text-[11px]">'
                        + '<thead class="text-muted-foreground"><tr>'
                        + '<th class="text-left font-medium">Invoice</th>'
                        + '<th class="text-right font-medium">Uang</th>'
                        + '<th class="text-right font-medium">Diskon XML</th>'
                        + '<th class="text-right font-medium">PPN</th>'
                        + '<th class="text-right font-medium">Biaya</th>'
                        + '<th class="text-right font-medium">paymentAmount</th>'
                        + '</tr></thead><tbody>';
                    lines.forEach(function (l) {
                        var fee = Number(l.fee || 0);
                        html += '<tr class="border-t border-border/40">'
                            + '<td class="py-0.5">' + esc(l.invoice) + '</td>'
                            + '<td class="py-0.5 text-right">' + fmt(l.cash) + '</td>'
                            + '<td class="py-0.5 text-right">' + fmt(l.xml_discount) + '</td>'
                            + '<td class="py-0.5 text-right">' + fmt(l.ppn_discount) + '</td>'
                            + '<td class="py-0.5 text-right">' + (fee > 0 ? fmt(fee) + ' <span class="text-muted-foreground">(' + esc(l.fee_account || '') + ')</span>' : '0') + '</td>'
                            + '<td class="py-0.5 text-right font-medium">' + fmt(l.payment_amount) + '</td>'
                            + '</tr>';
                    });
                    return html + '</tbody></table>';
                }

                function appendResult(r, dryRun) {
                    var color = (r.status === 'sent' || r.status === 'exists') ? 'text-success'
                        : (r.status === 'reverted' || r.status === 'skipped') ? 'text-warning'
                        : r.status === 'failed' ? 'text-destructive'
                        : r.status === 'ready' ? 'text-info' : 'text-muted-foreground';
                    var div = document.createElement('div');
                    div.className = 'rounded-md border border-border p-3 text-sm';
                    div.innerHTML = '<div class="flex items-center justify-between gap-2">'
                        + '<span class="font-medium text-foreground">' + esc(r.sequence_no) + '</span>'
                        + '<span class="font-semibold ' + color + '">' + esc(r.status) + '</span></div>'
                        + (r.accurate_number ? '<div class="mt-1 text-xs text-muted-foreground">No. Accurate: ' + esc(r.accurate_number) + ' (id ' + esc(r.accurate_id) + ')</div>' : '')
                        + (r.message ? '<div class="mt-1 text-xs text-muted-foreground">' + esc(r.message) + '</div>' : '')
                        + ((r.warnings && r.warnings.length) ? '<div class="mt-1 text-xs text-warning">' + esc(r.warnings.join(' ')) + '</div>' : '');
                    div.innerHTML += linesTable(r.lines);
                    if (r.new_discount != null) {
                        var overpayText = '0';
                        if (r.overpay) {
                            overpayText = fmt(r.overpay.amount) + ' → ' + esc(r.overpay.type)
                                + ' (' + esc(r.overpay.account) + ')';
                        }
                        div.innerHTML += '<div class="mt-1 text-xs text-muted-foreground">'
                            + '<div>Diskon&nbsp;&nbsp;: ' + fmt(r.new_discount) + '</div>'
                            + '<div>Overpay : ' + overpayText + '</div>'
                            + '</div>';
                    }
                    if (r.journal && r.journal.ok === false) {
                        div.innerHTML += '<div class="mt-1 text-xs text-destructive">Jurnal selisih gagal: '
                            + esc(r.journal.message || '') + '</div>';
                    }
                    if (dryRun && r.payload) {
                        var d = document.createElement('details');
                        d.className = 'mt-2';
                        d.innerHTML = '<summary class="cursor-pointer text-xs text-primary">Lihat JSON payload</summary>'
                            + '<pre class="mt-1 max-h-64 overflow-auto rounded bg-background p-2 text-[11px]">' + esc(JSON.stringify(r.payload, null, 2)) + '</pre>';
                        div.appendChild(d);
                    }
                    var body = document.getElementById('result_body');
                    body.appendChild(div);
                    if (div.scrollIntoView) div.scrollIntoView({ block: 'nearest' });
                }

                function summaryText(c) {
                    return (c.sent || 0) + ' terkirim · ' + (c.failed || 0) + ' gagal · '
                        + (c.skipped || 0) + ' dilewati · ' + (c.ready || 0) + ' siap';
                }

                function setCloseEnabled(on) {
                    ['result_close_x', 'result_close_btn'].forEach(function (id) {
                        var el = document.getElementById(id);
                        if (!el) return;
                        el.disabled = !on;
                        el.classList.toggle('opacity-40', !on);
                        el.classList.toggle('cursor-not-allowed', !on);
                    });
                }

                window.closeResultModal = function () {
                    if (busy) return;
                    document.getElementById('result_modal').close();
                };

                function openProgress(title) {
                    document.getElementById('result_title').textContent = title;
                    document.getElementById('result_summary').textContent = '';
                    document.getElementById('result_body').innerHTML = '';
                    document.getElementById('result_progress').classList.remove('hidden');
                    document.getElementById('result_progress_bar').style.width = '0%';
                    document.getElementById('result_progress_pct').textContent = '0%';
                    document.getElementById('result_progress_text').textContent = 'Menyiapkan…';
                    busy = true;
                    setCloseEnabled(false);
                    sync();
                    document.getElementById('result_modal').showModal();
                }

                function updateProgress(done, total, label) {
                    var pct = total > 0 ? Math.round((done / total) * 100) : 0;
                    document.getElementById('result_progress_bar').style.width = pct + '%';
                    document.getElementById('result_progress_pct').textContent = pct + '%';
                    document.getElementById('result_progress_text').textContent = label || (done + ' / ' + total + ' receipt');
                }

                function finishProgress(title, summary) {
                    document.getElementById('result_progress').classList.add('hidden');
                    document.getElementById('result_title').textContent = title;
                    document.getElementById('result_summary').textContent = summary;
                    busy = false;
                    setCloseEnabled(true);
                    sync();
                }

                function selectedIds() { return Array.from(selected); }

                /**
                 * Proses bertahap (chunk) supaya user melihat progress nyata:
                 * tiap selesai satu chunk, bar dan hitungan diperbarui.
                 */
                function runChunks(opts) {
                    var ids = opts.ids.slice();
                    var total = ids.length;
                    var done = 0;
                    var counts = {};
                    var dryRun = !!opts.dryRun;
                    var summary = opts.summaryText || summaryText;

                    openProgress(opts.title);
                    updateProgress(0, total, '0 / ' + total + ' receipt');

                    function next() {
                        if (done >= total) {
                            finishProgress(opts.doneTitle, summary(counts));
                            return;
                        }

                        var chunk = ids.slice(done, done + CHUNK_SIZE);
                        var payload = Object.assign({}, opts.payload || {}, { ids: chunk });
                        updateProgress(done, total, opts.runningText(done + 1, Math.min(done + chunk.length, total), total));

                        post(opts.url, payload)
                            .then(function (j) {
                                (j.results || []).forEach(function (r) {
                                    var s = r.status || 'failed';
                                    counts[s] = (counts[s] || 0) + 1;
                                    appendResult(r, dryRun);
                                });
                                done = Math.min(done + chunk.length, total);
                                updateProgress(done, total, done + ' / ' + total + ' receipt diproses');
                                next();
                            })
                            .catch(function (e) {
                                chunk.forEach(function (id) {
                                    counts.failed = (counts.failed || 0) + 1;
                                    appendResult({
                                        id: id,
                                        sequence_no: '#' + id,
                                        status: 'failed',
                                        message: e.message || 'Gagal terhubung ke server.'
                                    }, dryRun);
                                });
                                done = Math.min(done + chunk.length, total);
                                updateProgress(done, total, done + ' / ' + total + ' receipt diproses (ada error)');
                                next();
                            });
                    }

                    next();
                }

                document.getElementById('btn_dry_run').addEventListener('click', function () {
                    if (busy) return;
                    runChunks({
                        ids: selectedIds(),
                        url: SIMULATE_URL,
                        payload: {},
                        dryRun: true,
                        title: 'Simulasi algoritma baru…',
                        doneTitle: 'Hasil Simulasi — tidak ada data dikirim',
                        runningText: function (a, b, t) { return 'Mensimulasikan ' + a + '–' + b + ' dari ' + t + ' receipt…'; }
                    });
                });

                document.getElementById('btn_revalidate').addEventListener('click', function () {
                    if (busy) return;
                    var btn = this;
                    var ids = selectedIds();
                    btn.disabled = true;
                    post(REVALIDATE_URL, { upload_id: ids.length ? null : UPLOAD_ID, ids: ids })
                        .then(function (j) {
                            var updated = j.updated || 0;
                            var ready = j.ready || 0;
                            var unchanged = j.unchanged || 0;
                            var missing = j.missing || 0;

                            alert(updated + ' mapping diperbarui (' + ready + ' siap dikirim). '
                                + unchanged + ' tidak berubah, ' + missing + ' belum ada mapping.');
                            window.location.reload();
                        })
                        .catch(function (e) {
                            alert(e.message || 'Gagal cek ulang mapping.');
                            btn.disabled = false;
                        });
                });

                document.getElementById('btn_push').addEventListener('click', function () {
                    if (busy) return;
                    if (!confirm('Kirim ' + selected.size + ' receipt ke Accurate Online sekarang?')) return;
                    shouldReload = true;
                    runChunks({
                        ids: selectedIds(),
                        url: PUSH_URL,
                        payload: { dry_run: false },
                        dryRun: false,
                        title: 'Mengirim ke Accurate Online…',
                        doneTitle: 'Hasil Pengiriman',
                        runningText: function (a, b, t) { return 'Mengirim ' + a + '–' + b + ' dari ' + t + ' receipt…'; }
                    });
                });

                document.querySelectorAll('.btn-push-row').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (busy) return;
                        var id = parseInt(btn.dataset.id, 10);
                        var number = btn.dataset.number || ('#' + id);
                        if (!confirm('Kirim ' + number + ' ke Accurate Online sekarang?')) return;
                        shouldReload = true;
                        runChunks({
                            ids: [id],
                            url: PUSH_URL,
                            payload: { dry_run: false },
                            dryRun: false,
                            title: 'Mengirim ke Accurate Online…',
                            doneTitle: 'Hasil Pengiriman',
                            runningText: function () { return 'Mengirim ' + number + '…'; }
                        });
                    });
                });

                document.getElementById('btn_journal_bulk').addEventListener('click', function () {
                    if (busy) return;
                    if (!confirm('Buat jurnal umum untuk ' + selected.size + ' baris terpilih?\n\n'
                        + 'Baris yang tidak memenuhi syarat (bukan DBM, invoice masih ada di Accurate, '
                        + 'mapping customer kosong, atau sudah Terkirim) akan dilewati otomatis.')) return;
                    shouldReload = true;
                    runChunks({
                        ids: selectedIds(),
                        url: JOURNAL_BULK_URL,
                        payload: {},
                        dryRun: false,
                        title: 'Membuat jurnal umum…',
                        doneTitle: 'Hasil Buat Jurnal',
                        runningText: function (a, b, t) { return 'Memproses ' + a + '–' + b + ' dari ' + t + ' receipt…'; },
                        summaryText: function (c) {
                            return (c.sent || 0) + ' dibuat · ' + (c.exists || 0) + ' sudah ada · '
                                + (c.skipped || 0) + ' dilewati · ' + (c.failed || 0) + ' gagal';
                        }
                    });
                });

                document.getElementById('btn_revert').addEventListener('click', function () {
                    if (busy) return;
                    if (!confirm('Hapus ' + selected.size + ' receipt dari Accurate Online? Invoice terkait kembali Belum Lunas.')) return;
                    shouldReload = true;
                    runChunks({
                        ids: selectedIds(),
                        url: REVERT_URL,
                        payload: {},
                        dryRun: false,
                        title: 'Menghapus receipt di Accurate Online…',
                        doneTitle: 'Hasil Revert',
                        runningText: function (a, b, t) { return 'Memproses ' + a + '–' + b + ' dari ' + t + ' receipt…'; },
                        summaryText: function (c) {
                            return (c.reverted || 0) + ' direvert · '
                                + ((c.failed || 0) + (c.skipped || 0)) + ' tidak bisa direvert';
                        }
                    });
                });

                document.getElementById('btn_delete_range').addEventListener('click', function () {
                    if (busy) return;
                    var from = document.getElementById('delete_from').value;
                    var to = document.getElementById('delete_to').value;

                    if (!from || !to) {
                        alert('Isi tanggal "dari" dan "sampai".');
                        return;
                    }
                    if (from > to) {
                        alert('Tanggal "dari" harus lebih kecil atau sama dengan "sampai".');
                        return;
                    }

                    var counts = Object.keys(DELETE_COUNTS).map(function (k) {
                        return k + ' ' + DELETE_COUNTS[k];
                    }).join(', ');
                    var msg = 'HAPUS receipt ' + (DELETE_UPLOAD_NAME || 'semua upload')
                        + '\nTanggal ' + from + ' s/d ' + to;
                    if (counts) msg += '\nStatus: ' + counts;
                    msg += '\n\nReceipt dihapus dari Accurate Online DAN data lokal.';
                    if (!confirm(msg)) return;
                    if (prompt('Ketik HAPUS untuk melanjutkan:') !== 'HAPUS') return;

                    shouldReload = true;
                    openProgress('Menghapus receipt ' + from + ' s/d ' + to + '…');

                    var after = 0;
                    var deleted = 0;
                    var failed = 0;
                    var guard = 0;

                    function next() {
                        if (++guard > 500) {
                            finishProgress('Berhenti', deleted + ' dihapus · ' + failed + ' gagal (batas proses).');
                            return;
                        }

                        post(DELETE_URL, {
                            from: from,
                            to: to,
                            after_id: after,
                            upload_id: DELETE_UPLOAD_ID,
                            branch: DELETE_BRANCH
                        })
                            .then(function (j) {
                                (j.results || []).forEach(function (r) {
                                    if (r.status === 'deleted') deleted++;
                                    else if (r.status === 'failed') failed++;
                                    appendResult(r, false);
                                });
                                after = j.next_after || after;
                                updateProgress(deleted + failed, deleted + failed + 1, deleted + ' dihapus · ' + failed + ' gagal');
                                if (j.done) {
                                    finishProgress('Selesai menghapus',
                                        deleted + ' receipt dihapus, ' + failed + ' gagal. Silakan impor ulang XML.');
                                    return;
                                }
                                next();
                            })
                            .catch(function (e) {
                                finishProgress('Gagal menghapus', e.message || 'Gagal terhubung ke server.');
                            });
                    }

                    next();
                });

                // Jangan biarkan modal ditutup (ESC) saat proses masih berjalan.
                document.getElementById('result_modal').addEventListener('cancel', function (e) {
                    if (busy) e.preventDefault();
                });

                document.getElementById('result_modal').addEventListener('close', function () {
                    if (shouldReload) {
                        window.location.reload();
                    }
                });
            })();
        </script>

        {{-- Modal jurnal umum pelunasan --}}
        <dialog id="journal_modal" class="w-full max-w-3xl rounded-lg border border-border bg-card p-0 text-foreground backdrop:bg-black/50">
            <div class="flex items-center justify-between border-b border-border px-4 py-3">
                <h3 class="text-base font-semibold">Buat Jurnal Umum <span id="journal_title_number"></span></h3>
                <button type="button" id="journal_close_x" class="text-muted-foreground hover:text-foreground">✕</button>
            </div>
            <div class="max-h-[70vh] overflow-y-auto p-4">
                <div id="journal_meta" class="mb-3 text-sm text-muted-foreground"></div>
                <div id="journal_error" class="mb-3 hidden rounded-md border border-destructive/40 bg-destructive/10 p-2 text-xs text-destructive"></div>
                <div id="journal_warnings" class="mb-3 hidden rounded-md border border-warning/40 bg-warning/10 p-2 text-xs text-warning"></div>
                <div id="journal_lines"></div>
            </div>
            <div class="flex justify-end gap-2 border-t border-border px-4 py-3">
                <x-button type="button" variant="outline" size="sm" id="journal_close_btn">Tutup</x-button>
                <x-button type="button" size="sm" id="journal_confirm_btn" disabled>Buat Jurnal</x-button>
            </div>
        </dialog>

        <script>
            (function () {
                var CSRF = @json(csrf_token());
                var PREVIEW_URL = @json(route('pelunasan-dbm.journal-preview'));
                var STORE_URL = @json(route('pelunasan-dbm.journal'));
                var modal = document.getElementById('journal_modal');
                if (!modal) return;

                var titleNo = document.getElementById('journal_title_number');
                var meta = document.getElementById('journal_meta');
                var errorBox = document.getElementById('journal_error');
                var warnBox = document.getElementById('journal_warnings');
                var linesBox = document.getElementById('journal_lines');
                var confirmBtn = document.getElementById('journal_confirm_btn');
                var closeX = document.getElementById('journal_close_x');
                var closeBtn = document.getElementById('journal_close_btn');
                var currentId = null;
                var working = false;

                function esc(v) {
                    return String(v == null ? '' : v)
                        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                }

                function fmt(v) {
                    return Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
                }

                function post(url, payload) {
                    return fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': CSRF,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    }).then(function (res) {
                        return res.json().catch(function () { return {}; }).then(function (j) {
                            if (!res.ok) {
                                var msg = j.message
                                    || (j.plan && j.plan.issues && j.plan.issues.join(' '))
                                    || ('HTTP ' + res.status);
                                throw new Error(msg);
                            }
                            return j;
                        });
                    });
                }

                function showError(msg) {
                    errorBox.textContent = msg;
                    errorBox.classList.remove('hidden');
                }

                function clearError() {
                    errorBox.textContent = '';
                    errorBox.classList.add('hidden');
                }

                function renderPlan(plan) {
                    titleNo.textContent = plan.number || '';
                    meta.innerHTML = 'Tanggal <b>' + esc(plan.trans_date || '-') + '</b> · Customer <b>'
                        + esc(plan.customer_no || '-') + ' ' + esc(plan.customer_name || '') + '</b> · '
                        + esc(plan.invoices || 0) + ' invoice';

                    var html = '<table class="w-full text-xs"><thead class="text-muted-foreground"><tr>'
                        + '<th class="text-left font-medium">Akun</th>'
                        + '<th class="text-left font-medium">Deskripsi</th>'
                        + '<th class="text-right font-medium">Debit</th>'
                        + '<th class="text-right font-medium">Kredit</th>'
                        + '</tr></thead><tbody>';
                    (plan.lines || []).forEach(function (l) {
                        html += '<tr class="border-t border-border/40 align-top">'
                            + '<td class="py-1 whitespace-nowrap">' + esc(l.account_no) + '</td>'
                            + '<td class="py-1 pr-2">' + esc(l.memo) + '</td>'
                            + '<td class="py-1 text-right whitespace-nowrap">' + (l.amount_type === 'DEBIT' ? fmt(l.amount) : '') + '</td>'
                            + '<td class="py-1 text-right whitespace-nowrap">' + (l.amount_type === 'CREDIT' ? fmt(l.amount) : '') + '</td>'
                            + '</tr>';
                    });
                    var totals = plan.totals || {};
                    html += '<tr class="border-t border-border font-semibold"><td colspan="2" class="py-1 text-right">Total</td>'
                        + '<td class="py-1 text-right whitespace-nowrap">' + fmt(totals.debit) + '</td>'
                        + '<td class="py-1 text-right whitespace-nowrap">' + fmt(totals.credit) + '</td></tr>';
                    html += '</tbody></table>';
                    linesBox.innerHTML = html;

                    if (plan.warnings && plan.warnings.length) {
                        warnBox.innerHTML = plan.warnings.map(function (w) {
                            return '<div>• ' + esc(w) + '</div>';
                        }).join('');
                        warnBox.classList.remove('hidden');
                    } else {
                        warnBox.innerHTML = '';
                        warnBox.classList.add('hidden');
                    }

                    if (plan.issues && plan.issues.length) {
                        showError(plan.issues.join(' '));
                        confirmBtn.disabled = true;
                    } else {
                        clearError();
                        confirmBtn.disabled = false;
                    }
                }

                function closeModal() {
                    if (working) return;
                    modal.close();
                }

                function openModal(id, number) {
                    currentId = id;
                    titleNo.textContent = number || '';
                    meta.textContent = 'Memuat pratinjau…';
                    linesBox.innerHTML = '';
                    warnBox.classList.add('hidden');
                    warnBox.innerHTML = '';
                    clearError();
                    confirmBtn.disabled = true;
                    confirmBtn.textContent = 'Buat Jurnal';
                    closeBtn.textContent = 'Tutup';
                    closeBtn.dataset.reload = '';
                    modal.showModal();

                    post(PREVIEW_URL, { id: id }).then(function (j) {
                        if (j && j.plan) renderPlan(j.plan);
                    }).catch(function (e) {
                        meta.textContent = '';
                        showError(e.message || 'Gagal memuat pratinjau.');
                    });
                }

                document.querySelectorAll('.btn-journal').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        openModal(parseInt(btn.dataset.id, 10), btn.dataset.number || '');
                    });
                });

                closeX.addEventListener('click', closeModal);
                closeBtn.addEventListener('click', closeModal);

                confirmBtn.addEventListener('click', function () {
                    if (working || currentId === null) return;
                    working = true;
                    confirmBtn.disabled = true;
                    confirmBtn.textContent = 'Mengirim…';
                    clearError();

                    post(STORE_URL, { id: currentId }).then(function (j) {
                        working = false;
                        confirmBtn.textContent = 'Buat Jurnal';
                        if (j && j.ok) {
                            meta.innerHTML = '<span class="font-medium text-success">' + esc(j.message || 'Jurnal berhasil dibuat.') + '</span>'
                                + (j.accurate_number ? ' · No. ' + esc(j.accurate_number) : '');
                            closeBtn.textContent = 'Tutup & Muat Ulang';
                            closeBtn.dataset.reload = '1';
                        } else {
                            showError((j && j.message) || 'Gagal membuat jurnal.');
                            confirmBtn.disabled = false;
                        }
                    }).catch(function (e) {
                        working = false;
                        confirmBtn.textContent = 'Buat Jurnal';
                        confirmBtn.disabled = false;
                        showError(e.message || 'Gagal membuat jurnal.');
                    });
                });

                modal.addEventListener('cancel', function (e) {
                    if (working) e.preventDefault();
                });

                modal.addEventListener('close', function () {
                    if (closeBtn.dataset.reload === '1') {
                        window.location.reload();
                    }
                });
            })();
        </script>
    @endif

    <script>
        (function () {
            var input = document.getElementById('xml_file');
            if (!input) return;
            var label = document.getElementById('file_label');
            input.addEventListener('change', function () {
                label.textContent = input.files && input.files[0] ? input.files[0].name : '';
            });

            // Feedback saat file sedang dibaca/diproses (tidak ada progress bar
            // karena parsing XML di server berjalan singkat).
            var form = document.getElementById('upload_form');
            var submit = document.getElementById('btn_upload');
            if (form && submit) {
                form.addEventListener('submit', function () {
                    submit.disabled = true;
                    submit.textContent = 'Membaca file…';
                    if (label) {
                        label.textContent = 'Memproses ' + (input.files && input.files[0] ? input.files[0].name : 'file') + '…';
                    }
                });
            }
        })();
    </script>
</x-layouts.app>
