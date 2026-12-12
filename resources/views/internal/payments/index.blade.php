<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Payment" description="Pengeluaran kas/bank internal dan status Pembayaran di Accurate Online">
            @if($tab === 'internal')
                <x-button onclick="document.getElementById('import_modal').showModal()">
                    <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    Import XML
                </x-button>
                <x-button variant="destructive" onclick="document.getElementById('clear_modal').showModal()">
                    <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                    Clear Data
                </x-button>
            @else
                <x-button onclick="refreshFiltered()">
                    <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    Refresh
                </x-button>
                <x-button variant="destructive" onclick="document.getElementById('clear_external_modal').showModal()">
                    Reset Status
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
        <a href="{{ route('internal-payments.index', array_filter(['tab' => 'internal', 'dari' => $dari, 'sampai' => $sampai, 'branch' => $branch, 'account' => $account, 'q' => $search])) }}"
           class="border-b-2 px-4 py-2 text-sm font-semibold {{ $tab === 'internal' ? 'border-primary text-primary' : 'border-transparent text-muted-foreground hover:text-foreground' }}">
            Internal
            <span class="ml-1 rounded-full bg-secondary px-2 py-0.5 text-xs text-secondary-foreground">{{ number_format($summary['count']) }}</span>
        </a>
        <a href="{{ route('internal-payments.index', array_filter(['tab' => 'external', 'dari' => $dari, 'sampai' => $sampai, 'branch' => $branch, 'account' => $account, 'q' => $search])) }}"
           class="border-b-2 px-4 py-2 text-sm font-semibold {{ $tab === 'external' ? 'border-primary text-primary' : 'border-transparent text-muted-foreground hover:text-foreground' }}">
            External
            <span class="ml-1 rounded-full bg-secondary px-2 py-0.5 text-xs text-secondary-foreground">{{ number_format($externalSummary['exists'] + $externalSummary['created'] + $externalSummary['mismatch']) }}</span>
        </a>
    </div>

    @if($tab === 'internal')
        <x-alert type="info" class="mb-4">
            Data Payment dari <strong>XML Accurate Desktop</strong> (<code>OTHERPAYMENT</code>).
            Klik <strong>Create Payment</strong> untuk membuat Pembayaran di Accurate Online
            (<strong>Kas &amp; Bank -&gt; Pembayaran</strong>).
            Nomor yang sudah ada akan dilewati; nomor yang masih ada sebagai Jurnal Voucher tidak
            dibuatkan Pembayaran agar tidak dobel.
        </x-alert>
    @else
        <x-alert type="info" class="mb-4">
            Status Pembayaran di <strong>Accurate Online</strong>. <strong>Refresh</strong> mengecek nomor Pembayaran
            lalu membandingkan tanggal, bank, akun, dan nilai.
            <strong>Revert</strong> hanya tersedia untuk Pembayaran yang dibuat aplikasi ini.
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
                &bull; {{ number_format($lastUpload->payment_count) }} transaksi
                &bull; {{ number_format($lastUpload->line_count) }} baris akun
                &bull; Rp {{ number_format((float) $lastUpload->total_amount, 2, ',', '.') }}
                &bull; {{ $lastUpload->created_at->format('d/m/Y H:i') }}
            </div>
        @else
            <div class="mt-1 text-xs text-muted-foreground">Belum ada file XML Payment yang diimport.</div>
        @endif
    </div>

    {{-- Ringkasan --}}
    @if($tab === 'internal')
        <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Transaksi (filter)</p>
                <p class="text-2xl font-semibold text-foreground">{{ number_format($summary['count']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Total Nilai (filter)</p>
                <p class="text-2xl font-semibold text-foreground">Rp {{ number_format($summary['total'], 2, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Jakarta (JKT)</p>
                <p class="text-2xl font-semibold text-foreground">{{ number_format($summary['jkt']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Surabaya (SBY)</p>
                <p class="text-2xl font-semibold text-foreground">{{ number_format($summary['sby']) }}</p>
            </div>
        </div>
    @else
        <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Transaksi</p>
                <p class="text-2xl font-semibold text-foreground">{{ number_format($summary['count']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Belum dibuat</p>
                <p class="text-2xl font-semibold text-muted-foreground">{{ number_format($externalSummary['not_created']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Sudah ada</p>
                <p class="text-2xl font-semibold text-info">{{ number_format($externalSummary['exists']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Dibuat aplikasi</p>
                <p class="text-2xl font-semibold text-success">{{ number_format($externalSummary['created']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Beda</p>
                <p class="text-2xl font-semibold text-warning">{{ number_format($externalSummary['mismatch']) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-3">
                <p class="text-xs text-muted-foreground">Gagal</p>
                <p class="text-2xl font-semibold text-destructive">{{ number_format($externalSummary['failed']) }}</p>
            </div>
        </div>
    @endif

    {{-- Filter --}}
    <x-card class="mb-4">
        <form method="GET" action="{{ route('internal-payments.index') }}" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="tab" value="{{ $tab }}" />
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
            <div class="w-32">
                <label for="f_branch" class="mb-1 block text-xs font-medium text-muted-foreground">Cabang</label>
                <select id="f_branch" name="branch"
                        class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground">
                    <option value="">Semua</option>
                    <option value="JKT" @selected($branch === 'JKT')>JKT</option>
                    <option value="SBY" @selected($branch === 'SBY')>SBY</option>
                </select>
            </div>
            <div class="w-44">
                <label for="f_account" class="mb-1 block text-xs font-medium text-muted-foreground">Kas / Bank</label>
                <select id="f_account" name="account"
                        class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground">
                    <option value="">Semua</option>
                    @foreach($accounts as $acc)
                        <option value="{{ $acc }}" @selected($account === $acc)>
                            {{ $acc }}@if(isset($accountNames[$acc])) — {{ $accountNames[$acc] }}@endif
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-[14rem] flex-1">
                <label for="f_q" class="mb-1 block text-xs font-medium text-muted-foreground">Cari</label>
                <input type="text" id="f_q" name="q" value="{{ $search }}" placeholder="No. dokumen / payee / keterangan"
                       class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
            </div>
            <x-button type="submit" variant="outline" size="sm">Terapkan</x-button>
            <a href="{{ route('internal-payments.index', ['tab' => $tab]) }}" class="text-sm text-info underline">Reset</a>
        </form>
    </x-card>

    {{-- Toolbar --}}
    <div class="mb-2 flex flex-wrap items-center gap-2">
        @if($tab === 'internal')
            <x-button size="sm" onclick="bulkCreate()">Create Payment Terpilih</x-button>
            <x-button variant="outline" size="sm" onclick="bulkCreatePeriod()">Create Payment Per Periode</x-button>
            <span class="text-xs text-muted-foreground">Centang transaksi, atau buat semua transaksi pada periode/filter ini. Dokumen yang sudah ada akan dilewati dan statusnya diperbarui.</span>
        @else
            <x-button size="sm" onclick="refreshFiltered()">Refresh Semua Filter</x-button>
            <x-button variant="destructive" size="sm" onclick="bulkRevert()">Revert Terpilih</x-button>
            <span class="text-xs text-muted-foreground">Refresh mengecek {{ number_format($summary['count']) }} transaksi pada filter ini.</span>
        @endif
    </div>

    {{-- Tabel --}}
    <x-card>
        <div class="table-container w-full overflow-x-auto overflow-y-hidden">
            <table id="payments-table" class="w-full min-w-[1250px] caption-bottom text-sm whitespace-nowrap">
                <thead class="border-b border-border">
                    <tr>
                        <th class="h-10 w-8 px-2 text-left">
                            <input type="checkbox" id="check_all" class="h-4 w-4 rounded border-border" title="Pilih semua di halaman ini" />
                        </th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Aksi</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">No. Dokumen</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tanggal</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Cabang</th>
                        @if($tab === 'internal')
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Kas / Bank</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Payee</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Keterangan</th>
                            <th class="h-10 px-2 text-right font-medium text-muted-foreground">Total</th>
                            <th class="h-10 px-2 text-center font-medium text-muted-foreground">Akun</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Status External</th>
                        @else
                            <th class="h-10 px-2 text-right font-medium text-muted-foreground">Total</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Status</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Sumber</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Perbandingan</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Accurate ID</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Sinkron</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $payment)
                        @php
                            $ext = $payment->external;
                            $status = $ext?->status ?? \App\Models\InternalPaymentExternal::STATUS_NOT_CREATED;
                            $statusLabel = \App\Models\InternalPaymentExternal::STATUS_LABELS[$status] ?? $status;
                            $statusBadge = \App\Models\InternalPaymentExternal::STATUS_BADGES[$status] ?? 'secondary';
                            $canCreate = in_array($status, [
                                \App\Models\InternalPaymentExternal::STATUS_NOT_CREATED,
                                \App\Models\InternalPaymentExternal::STATUS_FAILED,
                                \App\Models\InternalPaymentExternal::STATUS_REVERTED,
                            ], true);
                            $canRevert = $ext?->canRevert() ?? false;
                        @endphp
                        <tr class="border-b border-border transition-colors hover:bg-accent/50">
                            <td class="px-2 py-1.5">
                                <input type="checkbox" class="row-check h-4 w-4 rounded border-border" value="{{ $payment->id }}" data-eligible="{{ $canCreate ? '1' : '0' }}" />
                            </td>
                            <td class="px-2 py-1.5">
                                <div class="flex items-center gap-1">
                                    <x-button variant="ghost" size="icon" onclick="openDetail({{ $payment->id }})" title="Detail">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </x-button>

                                    @if($tab === 'internal' && $canCreate)
                                        <form method="POST" action="{{ route('internal-payments.create-external', $payment) }}"
                                              onsubmit="return confirm('Buat Pembayaran {{ $payment->jv_number }} di Accurate Online?')">
                                            @csrf
                                            <button type="submit" class="rounded-md bg-primary px-2 py-1 text-xs font-medium text-primary-foreground hover:opacity-90">
                                                Create Payment
                                            </button>
                                        </form>
                                    @endif

                                    @if($canRevert)
                                        <form method="POST" action="{{ route('internal-payments.revert-external', $payment) }}"
                                              onsubmit="return confirm('Hapus Pembayaran {{ $payment->jv_number }} dari Accurate Online? Tindakan ini tidak bisa dibatalkan.')">
                                            @csrf
                                            <button type="submit" class="rounded-md bg-destructive px-2 py-1 text-xs font-medium text-destructive-foreground hover:opacity-90">
                                                Revert
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                            <td class="px-2 py-1.5 font-medium text-foreground">{{ $payment->jv_number }}</td>
                            <td class="px-2 py-1.5 text-muted-foreground">{{ $payment->trans_date?->format('d/m/Y') }}</td>
                            <td class="px-2 py-1.5">
                                <x-badge :type="$payment->branch === 'SBY' ? 'info' : 'warning'">{{ $payment->branch }}</x-badge>
                            </td>

                            @if($tab === 'internal')
                                <td class="px-2 py-1.5 text-muted-foreground">
                                    {{ $payment->cash_bank_account ?? '-' }}
                                    @if($payment->cash_bank_account && isset($accountNames[$payment->cash_bank_account]))
                                        <span class="text-xs text-tertiary">{{ $accountNames[$payment->cash_bank_account] }}</span>
                                    @endif
                                </td>
                                <td class="px-2 py-1.5 text-foreground max-w-[220px] truncate" title="{{ $payment->payee }}">{{ $payment->payee ?? '-' }}</td>
                                <td class="px-2 py-1.5 text-muted-foreground max-w-[360px] truncate" title="{{ $payment->description }}">{{ $payment->description ?? '-' }}</td>
                                <td class="px-2 py-1.5 text-right font-medium {{ (float) $payment->amount < 0 ? 'text-destructive' : 'text-foreground' }}">
                                    {{ number_format((float) $payment->amount, 2, ',', '.') }}
                                </td>
                                <td class="px-2 py-1.5 text-center text-muted-foreground">{{ $payment->lines_count }}</td>
                                <td class="px-2 py-1.5">
                                    <x-badge :type="$statusBadge">{{ $statusLabel }}</x-badge>
                                    @if($ext && $ext->match_status === \App\Models\InternalPaymentExternal::MATCH_DIFFERENT)
                                        <div class="mt-1 max-w-[240px] truncate text-xs text-warning" title="{{ $ext->compare_note }}">{{ $ext->compare_note }}</div>
                                    @endif
                                </td>
                            @else
                                <td class="px-2 py-1.5 text-right font-medium {{ (float) $payment->amount < 0 ? 'text-destructive' : 'text-foreground' }}">
                                    {{ number_format((float) $payment->amount, 2, ',', '.') }}
                                </td>
                                <td class="px-2 py-1.5"><x-badge :type="$statusBadge">{{ $statusLabel }}</x-badge></td>
                                <td class="px-2 py-1.5 text-muted-foreground">
                                    {{ $ext?->source === 'app' ? 'Aplikasi' : ($ext?->source === 'existing' ? 'Sudah ada' : '-') }}
                                </td>
                                <td class="px-2 py-1.5">
                                    @if($ext?->match_status === \App\Models\InternalPaymentExternal::MATCH_SAME)
                                        <x-badge type="success">Sama</x-badge>
                                    @elseif($ext?->match_status === \App\Models\InternalPaymentExternal::MATCH_DIFFERENT)
                                        <x-badge type="warning">Beda</x-badge>
                                        <div class="mt-1 max-w-[280px] truncate text-xs text-warning" title="{{ $ext->compare_note }}">{{ $ext->compare_note }}</div>
                                    @else
                                        <span class="text-muted-foreground">-</span>
                                    @endif
                                </td>
                                <td class="px-2 py-1.5 text-muted-foreground">{{ $ext?->accurate_id ?? '-' }}</td>
                                <td class="px-2 py-1.5 text-muted-foreground">{{ $ext?->synced_at?->format('d/m/Y H:i') ?? '-' }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr class="border-b border-border">
                            <td colspan="{{ $tab === 'internal' ? 12 : 10 }}" class="px-2 py-6 text-center text-muted-foreground">
                                {{ $tab === 'internal'
                                    ? 'Belum ada data Payment Internal. Import file XML Accurate terlebih dahulu.'
                                    : 'Belum ada data status external. Klik Refresh pada filter ini.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    {{-- Detail Modal --}}
    <dialog id="detail_modal" class="modal">
        <div class="modal-box max-w-4xl">
            <h3 class="font-bold text-lg text-foreground">Detail Payment</h3>
            <div id="detail_body" class="mt-2 text-sm text-muted-foreground">Memuat...</div>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('detail_modal').close()">Tutup</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    {{-- Import Modal --}}
    <dialog id="import_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Import XML Payment Internal</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Upload file XML Accurate Desktop berisi <code>OTHERPAYMENT</code>
                (contoh: <code>Payment 202601.xml</code>). Data ditambahkan dan di-update
                berdasarkan nomor transaksi; file yang sama aman diulang.
            </p>

            <form action="{{ route('internal-payments.import') }}" method="POST" enctype="multipart/form-data">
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

    {{-- Clear Internal Modal --}}
    <dialog id="clear_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Hapus Semua Payment Internal?</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Seluruh data Payment Internal ({{ number_format($summary['count']) }} transaksi pada filter saat ini,
                total keseluruhan bisa lebih) akan dihapus permanen, termasuk status external-nya.
                Dokumen di Accurate Online (Pembayaran/JV) tidak ikut terhapus.
            </p>
            <div class="modal-action">
                <form action="{{ route('internal-payments.clear') }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-error">Ya, Hapus</button>
                </form>
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('clear_modal').close()">Batal</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    {{-- Reset External Modal --}}
    <dialog id="clear_external_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Reset Status External?</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Semua status external akan dikosongkan. Data Pembayaran di Accurate Online
                <strong>tidak dihapus</strong>. Setelah reset, klik Refresh untuk memeriksa ulang.
            </p>
            <div class="modal-action">
                <form action="{{ route('internal-payments.clear-external') }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-error">Ya, Reset</button>
                </form>
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('clear_external_modal').close()">Batal</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    {{-- Progress Modal --}}
    <dialog id="progress_modal" class="modal" oncancel="return false;">
        <div class="modal-box">
            <h3 id="progress_title" class="font-bold text-lg text-foreground">Memproses...</h3>
            <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-secondary">
                <div id="progress_bar" class="h-full bg-primary transition-all" style="width: 0%"></div>
            </div>
            <p id="progress_text" class="mt-2 text-sm text-muted-foreground">0 / 0</p>
            <div id="progress_log" class="mt-2 max-h-40 overflow-auto rounded border border-border bg-background p-2 text-xs text-muted-foreground"></div>
            <div class="modal-action">
                <button id="progress_close" type="button" class="btn btn-primary" disabled onclick="window.location.reload()">Muat Ulang</button>
            </div>
        </div>
    </dialog>

    @push('scripts')
    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        const filteredPaymentIds = @json($payments->pluck('id')->values()->all());
        // ID seluruh transaksi siap dibuat pada filter ini (dihitung server,
        // karena DataTables hanya menaruh baris halaman aktif di DOM).
        const periodEligibleIds = @json($eligibleIds);
        const periodFrom = @json($dari);
        const periodTo = @json($sampai);
        const detailBase = @json(url('/internal/payments'));
        const bulkCreateUrl = @json(route('internal-payments.bulk-create-external'));
        const bulkRevertUrl = @json(route('internal-payments.bulk-revert-external'));
        const refreshUrl = @json(route('internal-payments.refresh-external'));

        function formatRp(value) {
            var n = Number(value || 0);
            return 'Rp ' + n.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function escapeHtml(value) {
            return String(value === null || value === undefined ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        async function openDetail(id) {
            var modal = document.getElementById('detail_modal');
            var body = document.getElementById('detail_body');
            body.innerHTML = 'Memuat...';
            modal.showModal();

            try {
                var response = await fetch(detailBase + '/' + id, {
                    headers: { 'Accept': 'application/json' }
                });
                var data = await response.json();

                if (!response.ok || !data.ok) {
                    throw new Error(data.message || ('HTTP ' + response.status));
                }

                var p = data.payment;
                var ext = data.external;
                var rows = (data.lines || []).map(function (line) {
                    return '<tr class="border-b border-border">'
                        + '<td class="px-2 py-1.5">' + escapeHtml(line.gl_account)
                        + (line.gl_account_name ? '<div class="text-xs text-tertiary">' + escapeHtml(line.gl_account_name) + '</div>' : '')
                        + '</td>'
                        + '<td class="px-2 py-1.5 text-right">' + formatRp(line.amount) + '</td>'
                        + '<td class="px-2 py-1.5">' + escapeHtml(line.description || '-') + '</td>'
                        + '<td class="px-2 py-1.5">' + escapeHtml(line.currency || '-') + '</td>'
                        + '</tr>';
                }).join('');

                var externalHtml = '';
                if (ext) {
                    externalHtml = '<div class="mt-4 rounded-lg border border-border bg-card p-3">'
                        + '<div class="grid gap-3 sm:grid-cols-2">'
                        + '<div><p class="text-xs text-muted-foreground">Status External</p><p class="font-medium text-foreground">' + escapeHtml(ext.status_label) + '</p></div>'
                        + '<div><p class="text-xs text-muted-foreground">Sumber</p><p class="font-medium text-foreground">' + escapeHtml(ext.source === 'app' ? 'Dibuat aplikasi' : (ext.source === 'existing' ? 'Sudah ada' : '-')) + '</p></div>'
                        + '<div><p class="text-xs text-muted-foreground">Accurate ID</p><p class="font-medium text-foreground">' + escapeHtml(ext.accurate_id || '-') + '</p></div>'
                        + '<div><p class="text-xs text-muted-foreground">Sinkron Terakhir</p><p class="font-medium text-foreground">' + escapeHtml(ext.synced_at || '-') + '</p></div>'
                        + '<div><p class="text-xs text-muted-foreground">Baris di Accurate</p><p class="font-medium text-foreground">' + escapeHtml(ext.accurate_line_count || '-') + '</p></div>'
                        + '<div><p class="text-xs text-muted-foreground">Total Pembayaran</p><p class="font-medium text-foreground">' + (ext.accurate_total !== null ? formatRp(ext.accurate_total) : '-') + '</p></div>'
                        + '</div>'
                        + (ext.compare_note ? '<div class="mt-3 rounded border border-warning/30 bg-warning/10 p-2 text-xs text-warning">' + escapeHtml(ext.compare_note) + '</div>' : '')
                        + (ext.last_error ? '<div class="mt-3 rounded border border-destructive/30 bg-destructive/10 p-2 text-xs text-destructive">' + escapeHtml(ext.last_error) + '</div>' : '')
                        + '</div>';
                }

                body.innerHTML =
                    '<div class="grid gap-3 sm:grid-cols-2">'
                    + '<div><p class="text-xs text-muted-foreground">No. Dokumen</p><p class="font-medium text-foreground">' + escapeHtml(p.jv_number) + '</p></div>'
                    + '<div><p class="text-xs text-muted-foreground">Tanggal</p><p class="font-medium text-foreground">' + escapeHtml(p.trans_date || '-') + '</p></div>'
                    + '<div><p class="text-xs text-muted-foreground">Cabang</p><p class="font-medium text-foreground">' + escapeHtml(p.branch) + '</p></div>'
                    + '<div><p class="text-xs text-muted-foreground">Kas / Bank</p><p class="font-medium text-foreground">' + escapeHtml(p.cash_bank_account || '-')
                    + (p.cash_bank_name ? ' — ' + escapeHtml(p.cash_bank_name) : '') + '</p></div>'
                    + '<div><p class="text-xs text-muted-foreground">Payee</p><p class="font-medium text-foreground">' + escapeHtml(p.payee || '-') + '</p></div>'
                    + '<div><p class="text-xs text-muted-foreground">No. Cek</p><p class="font-medium text-foreground">' + escapeHtml(p.cheque_no || '-') + '</p></div>'
                    + '<div><p class="text-xs text-muted-foreground">Total</p><p class="font-medium text-foreground">' + formatRp(p.amount) + '</p></div>'
                    + '<div><p class="text-xs text-muted-foreground">Transaction ID</p><p class="font-medium text-foreground">' + escapeHtml(p.transaction_id) + '</p></div>'
                    + '<div class="sm:col-span-2"><p class="text-xs text-muted-foreground">Keterangan</p><p class="font-medium text-foreground">' + escapeHtml(p.description || '-') + '</p></div>'
                    + '</div>'
                    + externalHtml
                    + '<div class="mt-4 overflow-x-auto">'
                    + '<table class="w-full text-sm"><thead><tr class="border-b border-border">'
                    + '<th class="px-2 py-1.5 text-left font-medium text-muted-foreground">Akun</th>'
                    + '<th class="px-2 py-1.5 text-right font-medium text-muted-foreground">Nilai</th>'
                    + '<th class="px-2 py-1.5 text-left font-medium text-muted-foreground">Keterangan</th>'
                    + '<th class="px-2 py-1.5 text-left font-medium text-muted-foreground">Mata Uang</th>'
                    + '</tr></thead><tbody>' + rows + '</tbody></table></div>';
            } catch (error) {
                body.innerHTML = '<p class="text-destructive">' + escapeHtml(error.message || 'Gagal memuat detail.') + '</p>';
            }
        }

        function selectedIds() {
            return Array.from(document.querySelectorAll('.row-check:checked')).map(function (cb) {
                return Number(cb.value);
            });
        }

        function setProgress(title, processed, total, text, logLine) {
            document.getElementById('progress_title').textContent = title;
            document.getElementById('progress_text').textContent = text;
            document.getElementById('progress_bar').style.width = total > 0 ? ((processed / total) * 100) + '%' : '0%';
            if (logLine) {
                var log = document.getElementById('progress_log');
                log.innerHTML += '<div>' + escapeHtml(logLine) + '</div>';
                log.scrollTop = log.scrollHeight;
            }
        }

        async function postChunk(url, ids) {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ ids: ids })
            });
            const data = await response.json().catch(function () { return {}; });
            if (!response.ok) {
                throw new Error(data.message || ('HTTP ' + response.status));
            }
            return data;
        }

        async function runBulk(url, ids, chunkSize, title, mode) {
            if (!ids.length) {
                alert('Tidak ada transaksi yang dipilih.');
                return;
            }

            const total = ids.length;
            let processed = 0;
            let totals = mode === 'refresh'
                ? { checked: 0, found: 0, not_found: 0, same: 0, different: 0, errors: 0 }
                : { ok: 0, failed: 0, skipped: 0 };

            document.getElementById('progress_log').innerHTML = '';
            document.getElementById('progress_close').disabled = true;
            document.getElementById('progress_modal').showModal();
            setProgress(title, 0, total, '0 / ' + total);

            try {
                for (let i = 0; i < ids.length; i += chunkSize) {
                    const chunk = ids.slice(i, i + chunkSize);
                    const data = await postChunk(url, chunk);
                    processed += chunk.length;

                    if (mode === 'refresh') {
                        const r = data.result || {};
                        totals.checked += Number(r.checked || 0);
                        totals.found += Number(r.found || 0);
                        totals.not_found += Number(r.not_found || 0);
                        totals.same += Number(r.same || 0);
                        totals.different += Number(r.different || 0);
                        totals.errors += Number(r.errors || 0);
                        setProgress(title, processed, total,
                            processed + ' / ' + total + ' — sama ' + totals.same + ', beda ' + totals.different + ', belum ada ' + totals.not_found,
                            (r.message ? 'Error: ' + r.message : null));
                    } else {
                        (data.results || []).forEach(function (row) {
                            if (row.ok) {
                                totals.ok++;
                                if (row.skipped) totals.skipped++;
                            } else {
                                totals.failed++;
                            }
                        });
                        const last = (data.results || []).slice(-1)[0];
                        setProgress(title, processed, total,
                            processed + ' / ' + total + ' — sukses ' + totals.ok + ', gagal ' + totals.failed,
                            last && !last.ok ? (last.jv_number + ': ' + last.message) : null);
                    }
                }

                const summary = mode === 'refresh'
                    ? ('Selesai. Dicek ' + totals.checked + ', ditemukan ' + totals.found + ', belum ada ' + totals.not_found
                        + ', sama ' + totals.same + ', beda ' + totals.different + ', error ' + totals.errors + '.')
                    : ('Selesai. Sukses ' + totals.ok + ', dilewati ' + totals.skipped + ', gagal ' + totals.failed + '.');

                setProgress('Selesai', total, total, summary, summary);

                const log = document.getElementById('progress_log');
                log.innerHTML += '<div class="mt-1"><a href="#" class="text-info underline" onclick="location.reload();return false;">Muat ulang halaman</a> untuk melihat status terbaru.</div>';
                log.scrollTop = log.scrollHeight;
            } catch (error) {
                setProgress('Gagal', processed, total, error.message || 'Terjadi kesalahan.', 'Error: ' + (error.message || ''));
            } finally {
                document.getElementById('progress_close').disabled = false;
            }
        }

        function bulkCreate() {
            const ids = selectedIds();
            if (!ids.length) {
                alert('Pilih minimal satu transaksi.');
                return;
            }
            if (!confirm('Buat Pembayaran untuk ' + ids.length + ' transaksi terpilih? Dokumen yang sudah ada akan dilewati.')) {
                return;
            }
            runBulk(bulkCreateUrl, ids, 10, 'Membuat Pembayaran...', 'create');
        }

        function periodLabel(value) {
            const part = String(value || '').split('-');
            return part.length === 3 ? (part[2] + '/' + part[1] + '/' + part[0]) : (value || '-');
        }

        function bulkCreatePeriod() {
            // Pakai daftar dari server, bukan DOM: DataTables hanya merender halaman aktif.
            const ids = (periodEligibleIds || []).map(function (id) { return Number(id); });
            const total = filteredPaymentIds.length;
            const skipped = Math.max(0, total - ids.length);
            const label = periodLabel(periodFrom) + ' \u2013 ' + periodLabel(periodTo);

            if (!total) {
                alert('Tidak ada transaksi pada filter ini.');
                return;
            }

            if (!ids.length) {
                alert('Semua ' + total + ' transaksi pada filter ini sudah dibuat atau sudah ada di Accurate Online.');
                return;
            }

            if (!confirm('Buat Pembayaran untuk ' + ids.length + ' transaksi periode ' + label + '?'
                + (skipped > 0 ? '\n' + skipped + ' transaksi dilewati karena sudah dibuat/sudah ada/beda.' : '')
                + '\nDokumen yang sudah ada di Accurate akan dilewati dan statusnya diperbarui.')) {
                return;
            }

            runBulk(bulkCreateUrl, ids, 10, 'Membuat Pembayaran periode ' + label + '...', 'create');
        }

        function bulkRevert() {
            const ids = selectedIds();
            if (!ids.length) {
                alert('Pilih minimal satu transaksi.');
                return;
            }
            if (!confirm('Hapus ' + ids.length + ' Pembayaran dari Accurate Online? Tindakan ini tidak bisa dibatalkan.')) {
                return;
            }
            runBulk(bulkRevertUrl, ids, 10, 'Menghapus Pembayaran...', 'revert');
        }

        function refreshFiltered() {
            const ids = filteredPaymentIds || [];
            if (!ids.length) {
                alert('Tidak ada transaksi pada filter ini.');
                return;
            }
            if (!confirm('Cek ' + ids.length + ' transaksi ke Accurate Online? Proses ini bisa memakan waktu.')) {
                return;
            }
            runBulk(refreshUrl, ids, 25, 'Memeriksa Pembayaran...', 'refresh');
        }

        document.addEventListener('DOMContentLoaded', function () {
            const checkAll = document.getElementById('check_all');
            if (checkAll) {
                checkAll.addEventListener('change', function () {
                    document.querySelectorAll('.row-check').forEach(function (cb) {
                        cb.checked = checkAll.checked;
                    });
                });
            }

            if (document.getElementById('payments-table')) {
                $('#payments-table').DataTable({
                    pageLength: 25,
                    order: [],
                    columnDefs: [
                        { orderable: false, targets: [0, 1] }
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
            }
        });
    </script>
    @endpush
</x-layouts.app>
