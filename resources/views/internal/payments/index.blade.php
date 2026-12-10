<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Payment Internal" description="Pengeluaran kas/bank internal dari XML Accurate (Other Payment)">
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

    <x-alert type="info" class="mb-4">
        Import file <strong>XML Accurate Desktop</strong> berisi elemen <code>OTHERPAYMENT</code>
        (contoh: <code>Payment 202601.xml</code>). Re-import file yang sama akan memperbarui data,
        bukan menggandakan. Cabang ditentukan dari akun kas/bank (JKT/SBY).
    </x-alert>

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

    {{-- Filter --}}
    <x-card class="mb-4">
        <form method="GET" action="{{ route('internal-payments.index') }}" class="flex flex-wrap items-end gap-3">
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
                <input type="text" id="f_q" name="q" value="{{ $search }}" placeholder="JV / payee / keterangan"
                       class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
            </div>
            <x-button type="submit" variant="outline" size="sm">Terapkan</x-button>
            <a href="{{ route('internal-payments.index') }}" class="text-sm text-info underline">Reset</a>
        </form>
    </x-card>

    {{-- Tabel --}}
    <x-card>
        <div class="table-container w-full overflow-x-auto overflow-y-hidden">
            <table id="internal-payments-table" class="w-full min-w-[1100px] caption-bottom text-sm whitespace-nowrap">
                <thead class="border-b border-border">
                    <tr>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Aksi</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">JV Number</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tanggal</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Cabang</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Kas / Bank</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Payee</th>
                        <th class="h-10 px-2 text-left font-medium text-muted-foreground">Keterangan</th>
                        <th class="h-10 px-2 text-right font-medium text-muted-foreground">Total</th>
                        <th class="h-10 px-2 text-center font-medium text-muted-foreground">Akun</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $payment)
                        <tr class="border-b border-border transition-colors hover:bg-accent/50">
                            <td class="px-2 py-1.5">
                                <x-button variant="ghost" size="icon" onclick="openDetail({{ $payment->id }})">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </x-button>
                            </td>
                            <td class="px-2 py-1.5 font-medium text-foreground">{{ $payment->jv_number }}</td>
                            <td class="px-2 py-1.5 text-muted-foreground">{{ $payment->trans_date?->format('d/m/Y') }}</td>
                            <td class="px-2 py-1.5">
                                <x-badge :type="$payment->branch === 'SBY' ? 'info' : 'warning'">{{ $payment->branch }}</x-badge>
                            </td>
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
                        </tr>
                    @empty
                        <tr class="border-b border-border">
                            @for($i = 0; $i < 9; $i++)
                                <td class="px-2 py-1.5 text-muted-foreground">-</td>
                            @endfor
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($payments->isEmpty())
            <div class="p-4 text-center text-sm text-muted-foreground border-t border-border">
                Belum ada data Payment Internal. Import file XML Accurate terlebih dahulu.
            </div>
        @endif
    </x-card>

    {{-- Detail Modal --}}
    <dialog id="detail_modal" class="modal">
        <div class="modal-box max-w-3xl">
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

    {{-- Clear Modal --}}
    <dialog id="clear_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Hapus Semua Payment Internal?</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Seluruh data Payment Internal ({{ number_format($summary['count']) }} transaksi pada filter saat ini,
                total keseluruhan bisa lebih) akan dihapus permanen.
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

    @push('scripts')
    <script>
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
                var response = await fetch(@json(url('/internal/payments')) + '/' + id, {
                    headers: { 'Accept': 'application/json' }
                });
                var data = await response.json();

                if (!response.ok || !data.ok) {
                    throw new Error(data.message || ('HTTP ' + response.status));
                }

                var p = data.payment;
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

                body.innerHTML =
                    '<div class="grid gap-3 sm:grid-cols-2">'
                    + '<div><p class="text-xs text-muted-foreground">JV Number</p><p class="font-medium text-foreground">' + escapeHtml(p.jv_number) + '</p></div>'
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

        document.addEventListener('DOMContentLoaded', function () {
            $('#internal-payments-table').DataTable({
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
    </script>
    @endpush
</x-layouts.app>
