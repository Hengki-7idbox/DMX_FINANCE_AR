<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Purchase - Invoice" description="Upload XML Purchase Invoice, filter bulan/tahun/supplier, lalu kirim satuan atau bulk ke Accurate Online">
            <x-button onclick="document.getElementById('upload_modal').showModal()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Upload XML
            </x-button>
        </x-page-header>
    </x-slot>

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    @if(session('warning'))
        <x-alert type="warning" class="mb-4">{{ session('warning') }}</x-alert>
    @endif

    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif

    <div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-9">
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Total</p>
            <p class="mt-1 text-2xl font-bold text-foreground">{{ number_format($stats['total'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Baru</p>
            <p class="mt-1 text-2xl font-bold text-info">{{ number_format($stats['new'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Sudah Ada (Sama)</p>
            <p class="mt-1 text-2xl font-bold text-muted-foreground">{{ number_format($stats['exists'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Item Berbeda</p>
            <p class="mt-1 text-2xl font-bold text-warning">{{ number_format($stats['exists_diff'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Terkirim</p>
            <p class="mt-1 text-2xl font-bold text-success">{{ number_format($stats['submitted'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Gagal</p>
            <p class="mt-1 text-2xl font-bold text-destructive">{{ number_format($stats['failed'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Perlu Perbaikan</p>
            <p class="mt-1 text-2xl font-bold text-warning">{{ number_format($stats['invalid'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Peringatan</p>
            <p class="mt-1 text-2xl font-bold text-warning">{{ number_format($stats['warning'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Pajak</p>
            <p class="mt-1 text-2xl font-bold text-warning">{{ number_format($stats['taxable'], 0, ',', '.') }}</p>
        </div>
    </div>

    <form method="GET" action="{{ route('external-purchase-invoices.index') }}" class="mb-4 rounded-lg border border-border bg-card p-4 shadow-sm">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-[140px]">
                <label for="month" class="mb-1 block text-xs font-medium text-muted-foreground">Bulan</label>
                <select id="month" name="month" class="block w-full rounded-lg border border-border bg-input px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring">
                    <option value="all" @selected($month === 'all')>Semua Bulan</option>
                    @foreach($months as $value => $label)
                        <option value="{{ $value }}" @selected($month === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-[120px]">
                <label for="year" class="mb-1 block text-xs font-medium text-muted-foreground">Tahun</label>
                <select id="year" name="year" class="block w-full rounded-lg border border-border bg-input px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring">
                    <option value="all" @selected($year === 'all')>Semua Tahun</option>
                    @foreach($years as $value)
                        <option value="{{ $value }}" @selected($year === (string) $value)>{{ $value }}</option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-[220px] flex-1">
                <label for="supplier" class="mb-1 block text-xs font-medium text-muted-foreground">Supplier</label>
                <select id="supplier" name="supplier" class="block w-full rounded-lg border border-border bg-input px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring">
                    <option value="" @selected($supplier === '')>Semua Supplier</option>
                    @foreach($suppliers as $row)
                        <option value="{{ $row['code'] }}" @selected($supplier === $row['code'])>
                            {{ $row['code'] }}{{ $row['name'] !== '' ? ' — ' . $row['name'] : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-[140px]">
                <label for="tax" class="mb-1 block text-xs font-medium text-muted-foreground">Pajak</label>
                <select id="tax" name="tax" class="block w-full rounded-lg border border-border bg-input px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring">
                    <option value="all" @selected($taxFilter === 'all')>Semua</option>
                    <option value="taxable" @selected($taxFilter === 'taxable')>Kena Pajak</option>
                    <option value="non_taxable" @selected($taxFilter === 'non_taxable')>Non Pajak</option>
                </select>
            </div>

            <div class="min-w-[150px]">
                <label for="status" class="mb-1 block text-xs font-medium text-muted-foreground">Status</label>
                <select id="status" name="status" class="block w-full rounded-lg border border-border bg-input px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring">
                    <option value="all" @selected($status === 'all')>Semua Status</option>
                    <option value="new" @selected($status === 'new')>Baru</option>
                    <option value="exists" @selected($status === 'exists')>Sudah Ada (Sama)</option>
                    <option value="exists_diff" @selected($status === 'exists_diff')>Item Berbeda</option>
                    <option value="submitted" @selected($status === 'submitted')>Terkirim</option>
                    <option value="failed" @selected($status === 'failed')>Gagal</option>
                    <option value="invalid" @selected($status === 'invalid')>Perlu Perbaikan</option>
                    <option value="warning" @selected($status === 'warning')>Ada Peringatan</option>
                </select>
            </div>

            <div class="min-w-[190px] flex-1">
                <label for="q" class="mb-1 block text-xs font-medium text-muted-foreground">Cari nomor / supplier</label>
                <input type="text" id="q" name="q" value="{{ $search }}"
                       class="block w-full rounded-lg border border-border bg-input px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring" />
            </div>

            <x-button type="submit">Terapkan</x-button>
            <x-button variant="outline" :href="route('external-purchase-invoices.index')">Reset</x-button>
        </div>
    </form>

    <x-card>
        <div class="flex flex-col gap-3 pt-6 md:flex-row md:items-center md:justify-between">
            <div class="flex flex-wrap items-center gap-3">
                <label class="inline-flex items-center gap-2 text-sm text-muted-foreground">
                    <input type="checkbox" id="check_all" class="h-4 w-4 rounded border-border" onchange="toggleAll(this)" />
                    Pilih semua baris
                </label>
                <span id="selection_info" class="text-xs text-muted-foreground"></span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-button id="btn_send_selected" onclick="sendSelected()">Kirim Terpilih</x-button>
                <x-button variant="outline" id="btn_send_filtered" onclick="sendFiltered()">
                    Kirim Semua Tersaring ({{ number_format(count($eligibleIds), 0, ',', '.') }})
                </x-button>
                <x-button variant="outline" id="btn_check_selected" onclick="checkSelected()">Cek Item Terpilih</x-button>
                <x-button variant="destructive" id="btn_delete_selected" onclick="deleteSelected()">Hapus Terpilih</x-button>
            </div>
        </div>

        <div id="progress_box" class="mt-3 hidden rounded-lg border border-border bg-accent/30 p-3">
            <div class="flex items-center justify-between gap-3 text-xs font-medium text-muted-foreground">
                <span id="progress_text"></span>
                <span id="progress_percent"></span>
            </div>
            <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-secondary">
                <div id="progress_bar" class="h-full w-0 bg-primary transition-all"></div>
            </div>
        </div>

        @if($items->count() > 0)
            <div class="mt-3 w-full overflow-x-auto">
                <table class="w-full min-w-[1300px] text-sm whitespace-nowrap">
                    <thead class="border-b border-border">
                        <tr>
                            <th class="h-10 w-10 px-2 text-left font-medium text-muted-foreground"></th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice No</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tanggal</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Supplier</th>
                            <th class="h-10 px-2 text-right font-medium text-muted-foreground">Total</th>
                            <th class="h-10 px-2 text-right font-medium text-muted-foreground">Baris / Biaya</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Pajak</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Status</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $item)
                            @php
                                $badge = match ($item->status) {
                                    'new' => 'info',
                                    'exists' => 'secondary',
                                    'exists_diff' => 'warning',
                                    'submitted' => 'success',
                                    'failed' => 'danger',
                                    'invalid' => 'warning',
                                    default => 'secondary',
                                };
                                $label = match ($item->status) {
                                    'new' => 'Baru',
                                    'exists' => 'Sudah Ada',
                                    'exists_diff' => 'Item Berbeda',
                                    'submitted' => 'Terkirim',
                                    'failed' => 'Gagal',
                                    'invalid' => 'Perlu Perbaikan',
                                    default => $item->status,
                                };
                                $taxParts = [];
                                if ($item->taxable) {
                                    if ($item->tax1_code) {
                                        $taxParts[] = strtoupper($item->tax1_code) . ((float) $item->tax1_rate > 0 ? ' ' . rtrim(rtrim(number_format((float) $item->tax1_rate, 2, ',', '.'), '0'), ',') . '%' : '');
                                    }
                                    if ($item->tax2_code) {
                                        $taxParts[] = strtoupper($item->tax2_code) . ((float) $item->tax2_rate > 0 ? ' ' . rtrim(rtrim(number_format((float) $item->tax2_rate, 2, ',', '.'), '0'), ',') . '%' : '');
                                    }
                                }
                                $taxLabel = $taxParts !== [] ? implode(' / ', $taxParts) : '-';
                            @endphp
                            <tr class="border-b border-border transition-colors hover:bg-accent/40" data-id="{{ $item->id }}">
                                <td class="px-2 py-1.5">
                                    <input type="checkbox"
                                           class="doc-check h-4 w-4 rounded border-border"
                                           value="{{ $item->id }}"
                                           data-can-submit="{{ $item->canSubmit() ? '1' : '0' }}"
                                           data-can-compare="{{ $item->canCompare() ? '1' : '0' }}"
                                           data-accurate-id="{{ $item->accurate_id ? '1' : '0' }}"
                                           data-taxable="{{ $item->taxable ? '1' : '0' }}"
                                           data-invoice="{{ $item->invoice_number }}" />
                                </td>
                                <td class="px-2 py-1.5">
                                    <button type="button" class="font-medium text-primary hover:underline" onclick="openDetail({{ $item->id }})">
                                        {{ $item->invoice_number }}
                                    </button>
                                    @if($item->transaction_id || $item->sequence_no)
                                        <div class="text-xs text-muted-foreground">XML: {{ $item->sequence_no ?: $item->transaction_id }}</div>
                                    @endif
                                    @if($item->accurate_number)
                                        <div class="text-xs text-muted-foreground">Accurate: {{ $item->accurate_number }}</div>
                                    @endif
                                </td>
                                <td class="px-2 py-1.5 text-muted-foreground">{{ $item->trans_date?->format('d/m/Y') ?? '-' }}</td>
                                <td class="px-2 py-1.5">
                                    <div class="font-medium text-foreground">{{ $item->vendor_no ?: '-' }}</div>
                                    @if($item->vendor_no_mapped && strtoupper((string) $item->vendor_no_mapped) !== strtoupper((string) $item->vendor_no))
                                        <div class="text-xs text-muted-foreground">→ {{ $item->vendor_no_mapped }}</div>
                                    @endif
                                    @if($item->vendor_name)
                                        <div class="max-w-[220px] truncate text-xs text-muted-foreground" title="{{ $item->vendor_name }}">{{ $item->vendor_name }}</div>
                                    @endif
                                </td>
                                <td class="px-2 py-1.5 text-right">
                                    <div class="font-medium text-foreground">{{ number_format((float) $item->total_amount, 2, ',', '.') }}</div>
                                    <div class="text-xs text-muted-foreground">{{ $item->currency_code }} &middot; {{ number_format((float) $item->rate, 2, ',', '.') }}</div>
                                </td>
                                <td class="px-2 py-1.5 text-right">
                                    {{ number_format($item->lines_count) }} item
                                    @if($item->expenses_count > 0)
                                        <div class="text-xs text-muted-foreground">{{ number_format($item->expenses_count) }} APINVDET</div>
                                    @endif
                                    @if($item->warning_count > 0)
                                        <div class="text-xs text-warning">{{ $item->warning_count }} peringatan</div>
                                    @endif
                                </td>
                                <td class="px-2 py-1.5">
                                    @if($item->taxable)
                                        <x-badge type="warning">{{ $taxLabel }}</x-badge>
                                    @else
                                        <span class="text-muted-foreground">-</span>
                                    @endif
                                </td>
                                <td class="px-2 py-1.5">
                                    <span class="status-badge"><x-badge :type="$badge">{{ $label }}</x-badge></span>
                                    @if($item->message)
                                        <div class="mt-1 max-w-[300px] truncate text-xs text-muted-foreground" title="{{ $item->message }}">{{ $item->message }}</div>
                                    @endif
                                </td>
                                <td class="px-2 py-1.5">
                                    <div class="flex items-center gap-1">
                                        <button type="button" class="rounded-md border border-border px-2 py-1 text-xs font-medium text-foreground hover:bg-accent" onclick="openDetail({{ $item->id }})">
                                            Detail
                                        </button>
                                        @if($item->canCompare())
                                            <button type="button" class="rounded-md border border-warning/40 px-2 py-1 text-xs font-medium text-warning hover:bg-warning/10" onclick="checkOne({{ $item->id }})">
                                                Cek Item
                                            </button>
                                        @endif
                                        @if($item->canSubmit())
                                            <button type="button" class="rounded-md bg-primary px-2 py-1 text-xs font-medium text-primary-foreground hover:opacity-90" onclick="submitIds([{{ $item->id }}])">
                                                Kirim
                                            </button>
                                        @endif
                                        <button type="button" class="rounded-md border border-destructive/40 px-2 py-1 text-xs font-medium text-destructive hover:bg-destructive/10" onclick="askDelete([{{ $item->id }}])">
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $items->links() }}
            </div>
        @else
            <div class="py-12 text-center text-sm text-muted-foreground">
                Belum ada data pada filter ini. Klik <strong>Upload XML</strong> untuk mengunggah file Purchase Invoice.
            </div>
        @endif
    </x-card>

    {{-- Upload Modal --}}
    <dialog id="upload_modal" class="modal">
        <div class="modal-box max-w-xl">
            <h3 class="text-lg font-bold text-foreground">Upload XML Purchase Invoice</h3>
            <div class="space-y-2 py-3 text-sm text-muted-foreground">
                <p>Unggah file XML <strong>Purchase Invoice</strong> (format NMEXML / Exim Accurate Desktop).</p>
                <p>Hanya node <strong>PURCHASEINVOICE operation="Add"</strong> yang diproses; node <strong>Del</strong> diabaikan.</p>
                <p>Dokumen yang nomornya sudah ada di Accurate Online akan ditandai <strong>Sudah Ada</strong> dan dilewati.</p>
                <p><strong>APINVDET</strong> dikirim sebagai <strong>detailExpense</strong>. PPN dari kode pajak baris (<strong>L</strong> 11%, <strong>O</strong> 1,1%) dicatat otomatis ke akun <strong>110610 PPN Masukan</strong>.</p>
                <p>Vendor, item, dan akun GL dipetakan memakai tabel mapping. Akun GL yang belum ada di Accurate Online dibuat otomatis saat pengiriman.</p>
                <p><strong>RIID</strong> wajib tertaut ke Receive Item di Accurate Online (nomor + vendor + item/qty cocok); jika belum, dokumen ditandai <strong>Perlu Perbaikan</strong> dan tidak dikirim.</p>
                <p>Nomor faktur pajak (INVTAXNO1/2) disimpan untuk informasi dan tidak dikirim sebagai taxNumber.</p>
                <p>Upload tidak langsung mengirim ke Accurate Online. Data dikirim lewat tombol kirim satuan/bulk setelah Anda cek.</p>
            </div>
            <form action="{{ route('external-purchase-invoices.upload') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="py-4">
                    <label for="file" class="mb-2 block text-sm font-medium text-muted-foreground">File XML</label>
                    <input type="file" id="file" name="file" accept=".xml,.txt" required
                           class="block w-full cursor-pointer text-sm text-muted-foreground file:mr-4 file:rounded-lg file:border-0 file:bg-primary file:px-4 file:py-2 file:text-sm file:font-medium file:text-primary-foreground hover:file:bg-primary/90" />
                    @error('file')
                        <p class="mt-2 text-sm text-destructive">{{ $message }}</p>
                    @enderror
                </div>
                <div class="modal-action">
                    <button type="submit" class="btn btn-primary">Upload & Proses</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('upload_modal').close()">Batal</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    {{-- Detail Modal --}}
    <dialog id="detail_modal" class="modal">
        <div class="modal-box max-w-6xl">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 id="detail_title" class="text-lg font-bold text-foreground">Detail Dokumen</h3>
                    <p id="detail_subtitle" class="mt-1 text-sm text-muted-foreground"></p>
                </div>
                <div id="detail_status"></div>
            </div>
            <div id="detail_body" class="mt-4 max-h-[65vh] overflow-y-auto pr-1"></div>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('detail_modal').close()">Tutup</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    {{-- Confirm Modal --}}
    <dialog id="confirm_modal" class="modal">
        <div class="modal-box max-w-lg">
            <h3 id="confirm_title" class="text-lg font-bold text-foreground"></h3>
            <div id="confirm_body" class="py-3 text-sm text-muted-foreground"></div>
            <div class="modal-action">
                <button type="button" id="confirm_action_btn" class="btn btn-primary" onclick="runPendingAction()">Ya</button>
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('confirm_modal').close()">Batal</button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    @push('scripts')
    <script>
        const CSRF = @json(csrf_token());
        const ELIGIBLE_IDS = @json(array_values($eligibleIds));
        const ELIGIBLE_TAXABLE_COUNT = @json((int) $eligibleTaxableCount);
        const ROUTES = {
            submit: @json(route('external-purchase-invoices.submit')),
            compareBulk: @json(route('external-purchase-invoices.compare-bulk')),
            compare: @json(route('external-purchase-invoices.compare', ['item' => '__ID__'])),
            deleteBulk: @json(route('external-purchase-invoices.destroy-bulk')),
            detail: @json(route('external-purchase-invoices.detail', ['item' => '__ID__'])),
            destroy: @json(route('external-purchase-invoices.destroy', ['item' => '__ID__'])),
        };

        let pendingAction = null;
        let pendingIds = [];

        function url(template, id) {
            return template.replace('__ID__', id);
        }

        function esc(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function num(value, digits) {
            return new Intl.NumberFormat('id-ID', {
                minimumFractionDigits: digits ?? 2,
                maximumFractionDigits: digits ?? 2,
            }).format(Number(value || 0));
        }

        async function requestJson(url, method, body) {
            const options = {
                method: method,
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': CSRF,
                },
            };

            if (body !== undefined) {
                options.headers['Content-Type'] = 'application/json';
                options.body = JSON.stringify(body);
            }

            const response = await fetch(url, options);
            let payload = {};

            try {
                payload = await response.json();
            } catch (e) {
                payload = {};
            }

            if (!response.ok) {
                let message = payload.message || ('Gagal memproses (HTTP ' + response.status + ')');
                if (payload.errors) {
                    const first = Object.keys(payload.errors)[0];
                    if (first) message = payload.errors[first][0];
                }
                throw new Error(message);
            }

            return payload;
        }

        function toast(type, message) {
            const box = document.createElement('div');
            const tone = type === 'success'
                ? 'border-success/40 bg-success/10 text-success'
                : (type === 'warning' ? 'border-warning/40 bg-warning/10 text-warning' : 'border-destructive/40 bg-destructive/10 text-destructive');
            box.className = 'fixed bottom-4 right-4 z-[120] max-w-lg rounded-lg border px-4 py-3 text-sm font-medium shadow-xl ' + tone;
            box.textContent = message;
            document.body.appendChild(box);
            setTimeout(() => box.remove(), type === 'success' ? 3500 : 7000);
        }

        function finishNotice(type, message) {
            sessionStorage.setItem('pis_notice', JSON.stringify({ type: type, message: message }));
            window.location.reload();
        }

        function statusBadge(status) {
            const map = {
                new: ['bg-info/10 text-info', 'Baru'],
                exists: ['bg-secondary text-secondary-foreground', 'Sudah Ada'],
                exists_diff: ['bg-warning/10 text-warning', 'Item Berbeda'],
                submitted: ['bg-success/10 text-success', 'Terkirim'],
                failed: ['bg-destructive/10 text-destructive', 'Gagal'],
                invalid: ['bg-warning/10 text-warning', 'Perlu Perbaikan'],
            };
            const item = map[status] || ['bg-secondary text-secondary-foreground', status || '-'];
            return '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ' + item[0] + '">' + esc(item[1]) + '</span>';
        }

        function selectedCheckboxes() {
            return Array.from(document.querySelectorAll('.doc-check:checked'));
        }

        function selectedIds() {
            return selectedCheckboxes().map(cb => Number(cb.value));
        }

        function selectedSubmitIds() {
            return selectedCheckboxes()
                .filter(cb => cb.dataset.canSubmit === '1')
                .map(cb => Number(cb.value));
        }

        function selectedCompareIds() {
            return selectedCheckboxes()
                .filter(cb => cb.dataset.canCompare === '1')
                .map(cb => Number(cb.value));
        }

        function selectedAccurateCount() {
            return selectedCheckboxes().filter(cb => cb.dataset.accurateId === '1').length;
        }

        function selectedTaxableCount() {
            return selectedCheckboxes().filter(cb => cb.dataset.canSubmit === '1' && cb.dataset.taxable === '1').length;
        }

        function toggleAll(master) {
            document.querySelectorAll('.doc-check').forEach(cb => {
                cb.checked = master.checked;
            });
            updateSelectionInfo();
        }

        function updateSelectionInfo() {
            const selected = selectedCheckboxes();
            const ready = selected.filter(cb => cb.dataset.canSubmit === '1').length;
            const comparable = selected.filter(cb => cb.dataset.canCompare === '1').length;
            const info = document.getElementById('selection_info');
            if (!info) return;
            info.textContent = selected.length > 0
                ? selected.length + ' dipilih, ' + ready + ' siap dikirim'
                    + (comparable > 0 ? ', ' + comparable + ' bisa dicek itemnya' : '')
                : '';
        }

        function setProgress(show, processed, total, text) {
            const box = document.getElementById('progress_box');
            const bar = document.getElementById('progress_bar');
            const textEl = document.getElementById('progress_text');
            const percentEl = document.getElementById('progress_percent');
            if (!box) return;

            if (!show) {
                box.classList.add('hidden');
                return;
            }

            const percent = total > 0 ? Math.round((processed / total) * 100) : 0;
            box.classList.remove('hidden');
            textEl.textContent = text || '';
            percentEl.textContent = percent + '%';
            bar.style.width = percent + '%';
        }

        function setBusy(busy) {
            ['btn_send_selected', 'btn_send_filtered', 'btn_check_selected', 'btn_delete_selected'].forEach(id => {
                const btn = document.getElementById(id);
                if (btn) btn.disabled = busy;
            });
        }

        function submitIds(ids) {
            doSubmit(ids);
        }

        function sendSelected() {
            const ids = selectedSubmitIds();
            if (ids.length === 0) {
                toast('error', 'Pilih minimal 1 dokumen yang siap dikirim (Baru/Gagal).');
                return;
            }
            openConfirm('send', ids, selectedTaxableCount());
        }

        function sendFiltered() {
            if (!ELIGIBLE_IDS || ELIGIBLE_IDS.length === 0) {
                toast('error', 'Tidak ada dokumen yang bisa dikirim pada filter ini.');
                return;
            }
            openConfirm('send', ELIGIBLE_IDS, ELIGIBLE_TAXABLE_COUNT);
        }

        function checkSelected() {
            const ids = selectedCompareIds();
            if (ids.length === 0) {
                toast('error', 'Pilih minimal 1 dokumen Sudah Ada yang punya ID Accurate untuk dicek itemnya.');
                return;
            }
            doCompare(ids);
        }

        function deleteSelected() {
            const ids = selectedIds();
            if (ids.length === 0) {
                toast('error', 'Pilih minimal 1 dokumen untuk dihapus.');
                return;
            }
            openConfirm('delete', ids, 0, selectedAccurateCount());
        }

        function askDelete(ids) {
            const accurateCount = ids.filter(id => {
                const cb = document.querySelector('.doc-check[value="' + id + '"]');
                return cb && cb.dataset.accurateId === '1';
            }).length;
            openConfirm('delete', ids, 0, accurateCount);
        }

        function openConfirm(action, ids, taxableCount, accurateCount) {
            pendingAction = action;
            pendingIds = ids;

            const title = document.getElementById('confirm_title');
            const body = document.getElementById('confirm_body');
            const btn = document.getElementById('confirm_action_btn');

            if (action === 'send') {
                title.textContent = 'Kirim ke Accurate Online?';
                let html = '<p>' + esc(ids.length) + ' dokumen akan dikirim ke Accurate Online per kelompok 4 dokumen. Dokumen yang sudah ada di Accurate Online otomatis dilewati.</p>';
                html += '<p class="mt-2">Dokumen dengan RIID akan dicek ketat: Receive Item harus ada di Accurate Online dengan vendor dan item/qty yang cocok. Akun GL yang belum ada dibuat otomatis.</p>';
                if (taxableCount > 0) {
                    html += '<p class="mt-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-warning">Termasuk ' + esc(taxableCount) + ' dokumen pajak (PPN/PPNBM). Pastikan daftar pajak sudah dicek.</p>';
                }
                body.innerHTML = html;
                btn.className = 'btn btn-primary';
                btn.textContent = 'Ya, Kirim';
            } else {
                title.textContent = 'Hapus Dokumen?';
                let html = '<p>' + esc(ids.length) + ' dokumen akan dihapus.</p>';
                if (accurateCount > 0) {
                    html += '<p class="mt-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-destructive"><strong>' + esc(accurateCount) + ' dokumen</strong> sudah ada/terkirim di Accurate Online dan akan <strong>dihapus permanen di Accurate Online</strong> melalui API, lalu data lokal ikut dihapus. Tindakan ini tidak bisa dibatalkan.</p>';
                } else {
                    html += '<p class="mt-2">Dokumen ini belum ada di Accurate Online; hanya data lokal yang dihapus.</p>';
                }
                body.innerHTML = html;
                btn.className = 'btn btn-error';
                btn.textContent = 'Ya, Hapus';
            }

            document.getElementById('confirm_modal').showModal();
        }

        function runPendingAction() {
            const action = pendingAction;
            const ids = pendingIds.slice();
            pendingAction = null;
            pendingIds = [];
            document.getElementById('confirm_modal').close();

            if (action === 'send') {
                doSubmit(ids);
            } else if (action === 'delete') {
                doDelete(ids);
            }
        }

        async function doSubmit(ids) {
            if (!ids || ids.length === 0) return;

            setBusy(true);
            const chunks = [];
            for (let i = 0; i < ids.length; i += 4) {
                chunks.push(ids.slice(i, i + 4));
            }

            let sent = 0;
            let failed = 0;
            let skipped = 0;
            let errors = [];
            let processed = 0;

            try {
                for (let i = 0; i < chunks.length; i++) {
                    const chunk = chunks[i];
                    setProgress(true, processed, ids.length, 'Mengirim dokumen ' + processed + ' / ' + ids.length + '...');

                    const res = await requestJson(ROUTES.submit, 'POST', { ids: chunk, refresh: i === 0 });
                    if (!res.ok) {
                        throw new Error(res.message || 'Gagal mengirim ke Accurate Online.');
                    }

                    (res.results || []).forEach(row => {
                        if (row.ok) {
                            sent++;
                        } else {
                            failed++;
                            errors.push((row.invoice_number || 'Dokumen') + ': ' + (row.message || 'Gagal'));
                        }
                    });
                    (res.skipped || []).forEach(row => {
                        skipped++;
                        if (row.message) {
                            errors.push((row.invoice_number || 'Dokumen') + ': ' + row.message);
                        }
                    });
                    processed += chunk.length;
                    setProgress(true, processed, ids.length, 'Mengirim dokumen ' + processed + ' / ' + ids.length + '...');

                    if (i < chunks.length - 1) {
                        await new Promise(resolve => setTimeout(resolve, 150));
                    }
                }

                let message = sent + ' dokumen terkirim, ' + skipped + ' dilewati, ' + failed + ' gagal.';
                if (errors.length > 0) {
                    message += ' ' + errors.slice(0, 3).join(' | ');
                }
                finishNotice(failed > 0 || skipped > 0 ? 'warning' : 'success', message);
            } catch (e) {
                setBusy(false);
                setProgress(false);
                const partial = processed > 0 ? ' (' + processed + ' sudah diproses)' : '';
                finishNotice('error', e.message + partial);
            }
        }

        async function doDelete(ids) {
            if (!ids || ids.length === 0) return;

            setBusy(true);
            const chunks = [];
            for (let i = 0; i < ids.length; i += 4) {
                chunks.push(ids.slice(i, i + 4));
            }

            let deleted = 0;
            let failed = 0;
            let errors = [];
            let processed = 0;

            try {
                for (let i = 0; i < chunks.length; i++) {
                    const chunk = chunks[i];
                    setProgress(true, processed, ids.length, 'Menghapus dokumen ' + processed + ' / ' + ids.length + '...');

                    const res = await requestJson(ROUTES.deleteBulk, 'POST', { ids: chunk });
                    if (!res.ok) {
                        throw new Error(res.message || 'Gagal menghapus dokumen.');
                    }

                    deleted += Number(res.deleted || 0);
                    failed += Number(res.failed || 0);
                    (res.results || []).forEach(row => {
                        if (!row.ok) {
                            errors.push((row.invoice_number || ('ID ' + row.id)) + ': ' + (row.message || 'Gagal'));
                        }
                    });
                    processed += chunk.length;
                    setProgress(true, processed, ids.length, 'Menghapus dokumen ' + processed + ' / ' + ids.length + '...');

                    if (i < chunks.length - 1) {
                        await new Promise(resolve => setTimeout(resolve, 150));
                    }
                }

                let message = deleted + ' dokumen dihapus.';
                if (failed > 0) {
                    message += ' ' + failed + ' gagal: ' + errors.slice(0, 3).join(' | ');
                }
                finishNotice(failed > 0 ? 'error' : 'success', message);
            } catch (e) {
                setBusy(false);
                setProgress(false);
                const partial = processed > 0 ? ' (' + processed + ' sudah diproses)' : '';
                finishNotice('error', e.message + partial);
            }
        }

        async function doCompare(ids) {
            if (!ids || ids.length === 0) return;

            setBusy(true);
            const chunks = [];
            for (let i = 0; i < ids.length; i += 4) {
                chunks.push(ids.slice(i, i + 4));
            }

            let compared = 0;
            let different = 0;
            let failed = 0;
            let errors = [];
            let processed = 0;

            try {
                for (let i = 0; i < chunks.length; i++) {
                    const chunk = chunks[i];
                    setProgress(true, processed, ids.length, 'Mengecek item ' + processed + ' / ' + ids.length + '...');

                    const res = await requestJson(ROUTES.compareBulk, 'POST', { ids: chunk });
                    if (!res.ok) {
                        throw new Error(res.message || 'Gagal mengecek item ke Accurate Online.');
                    }

                    compared += Number(res.compared || 0);
                    different += Number(res.different || 0);
                    failed += Number(res.failed || 0);
                    (res.results || []).forEach(row => {
                        if (!row.ok) {
                            errors.push((row.invoice_number || ('ID ' + row.id)) + ': ' + (row.message || 'Gagal'));
                        }
                    });
                    processed += chunk.length;
                    setProgress(true, processed, ids.length, 'Mengecek item ' + processed + ' / ' + ids.length + '...');

                    if (i < chunks.length - 1) {
                        await new Promise(resolve => setTimeout(resolve, 150));
                    }
                }

                const same = Math.max(0, compared - different);
                let message = compared + ' dokumen dicek: ' + same + ' item sama, ' + different + ' item berbeda, ' + failed + ' gagal.';
                if (errors.length > 0) {
                    message += ' ' + errors.slice(0, 3).join(' | ');
                }
                finishNotice(failed > 0 ? 'error' : (different > 0 ? 'warning' : 'success'), message);
            } catch (e) {
                setBusy(false);
                setProgress(false);
                const partial = processed > 0 ? ' (' + processed + ' sudah diproses)' : '';
                finishNotice('error', e.message + partial);
            }
        }

        async function checkOne(id) {
            try {
                const res = await requestJson(url(ROUTES.compare, id), 'POST', {});
                toast(res.diff_count > 0 ? 'warning' : 'success', res.message || 'Selesai dicek.');
                await openDetail(id);
            } catch (e) {
                toast('error', e.message);
            }
        }

        async function openDetail(id) {
            try {
                const data = await requestJson(url(ROUTES.detail, id), 'GET');
                const item = data.item || {};
                const row = document.querySelector('tr[data-id="' + id + '"]');
                if (row) {
                    const badge = row.querySelector('.status-badge');
                    if (badge) badge.innerHTML = statusBadge(item.status);
                }
                renderDetail(data);
                document.getElementById('detail_modal').showModal();
            } catch (e) {
                toast('error', e.message);
            }
        }

        function renderDetail(data) {
            const item = data.item || {};
            const lines = data.lines || [];
            const expenses = data.expenses || [];
            const summary = data.summary || {};
            const glAccounts = data.gl_accounts || {};
            const accountName = (code) => {
                const raw = String(code || '').trim();
                if (!raw) return '';
                return glAccounts[raw.toUpperCase()] || glAccounts[raw] || '';
            };

            document.getElementById('detail_title').textContent = item.invoice_number || 'Detail Dokumen';
            document.getElementById('detail_subtitle').textContent =
                (item.vendor_no || '-') + (item.vendor_no_mapped && item.vendor_no_mapped !== item.vendor_no ? ' → ' + item.vendor_no_mapped : '') +
                (item.vendor_name ? ' — ' + item.vendor_name : '') +
                ' · ' + (item.trans_date || '-');
            document.getElementById('detail_status').innerHTML = statusBadge(item.status);

            const taxText = item.taxable
                ? [item.tax1_code, item.tax2_code].filter(Boolean).join(' / ') || 'Kena Pajak'
                : '-';
            const taxNumberText = [item.inv_tax_no1, item.inv_tax_no2].filter(v => v && String(v).trim() !== '').join(' / ') || '-';

            const meta = [
                ['Transaction ID', item.transaction_id || '-'],
                ['Sequence No', item.sequence_no || '-'],
                ['Tanggal Transaksi', item.trans_date || '-'],
                ['Tanggal Kirim', item.ship_date || '-'],
                ['Tanggal Pajak', item.tax_date || '-'],
                ['Currency / Rate / Fiskal', (item.currency_code || '-') + ' / ' + num(item.rate, 4) + ' / ' + num(item.fiscal_rate, 4)],
                ['Total XML (INVOICEAMOUNT)', num(item.total_amount)],
                ['Termin', item.payment_term_name || '-'],
                ['Gudang', item.warehouse_name || '-'],
                ['Pajak (header XML)', taxText],
                ['Faktur Pajak (INVTAXNO1 / INVTAXNO2)', taxNumberText],
                ['AP Account', item.ap_account || '-'],
                ['FOB / PO', (item.fob || '-') + ' / ' + (item.po_number || '-')],
                ['Branch Code', item.branch_code || '-'],
                ['Accurate ID / No', (item.accurate_id || '-') + ' / ' + (item.accurate_number || '-')],
                ['Upload', (item.uploaded_at || '-') + ' · ' + (item.source_file || '-')],
                ['Dikirim', item.submitted_at || '-'],
            ];

            let html = '<div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">';
            meta.forEach(([label, value]) => {
                html += '<div class="rounded-lg border border-border bg-background p-2.5">' +
                    '<div class="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">' + esc(label) + '</div>' +
                    '<div class="mt-1 break-words text-sm text-foreground">' + esc(value) + '</div>' +
                    '</div>';
            });
            html += '</div>';

            html += '<div class="mt-3 grid grid-cols-2 gap-2 md:grid-cols-5">' +
                '<div class="rounded-lg border border-border bg-background p-2.5"><div class="text-[11px] uppercase text-muted-foreground">Subtotal Baris</div><div class="mt-1 text-sm font-semibold text-foreground">' + esc(num(summary.line_subtotal)) + '</div></div>' +
                '<div class="rounded-lg border border-border bg-background p-2.5"><div class="text-[11px] uppercase text-muted-foreground">PPN Terhitung</div><div class="mt-1 text-sm font-semibold text-foreground">' + esc(summary.has_explicit_ppn_expense ? 'Di APINVDET' : num(summary.computed_ppn)) + '</div></div>' +
                '<div class="rounded-lg border border-border bg-background p-2.5"><div class="text-[11px] uppercase text-muted-foreground">Netto APINVDET</div><div class="mt-1 text-sm font-semibold text-foreground">' + esc(num(summary.expense_net)) + '</div></div>' +
                '<div class="rounded-lg border border-border bg-background p-2.5"><div class="text-[11px] uppercase text-muted-foreground">Total Hitung</div><div class="mt-1 text-sm font-semibold text-foreground">' + esc(num(summary.calculated_total)) + '</div></div>' +
                '<div class="rounded-lg border ' + (Math.abs(Number(summary.total_diff || 0)) > 1 ? 'border-warning/60 bg-warning/10' : 'border-border bg-background') + ' p-2.5"><div class="text-[11px] uppercase text-muted-foreground">Selisih</div><div class="mt-1 text-sm font-semibold text-foreground">' + esc(num(summary.total_diff)) + '</div></div>' +
                '</div>';

            // Posisi jurnal: debit/credit dari detailItem, APINVDET, PPN, dan hutang usaha (AP).
            const journalRows = [];
            const itemSubtotal = Number(summary.line_subtotal || 0);
            if (Math.abs(itemSubtotal) > 0.000001) {
                journalRows.push({
                    account: 'Persediaan',
                    description: (Number(summary.line_count || 0) > 0
                        ? Number(summary.line_count) + ' baris item (detailItem)'
                        : 'Nilai item (detailItem)'),
                    debit: itemSubtotal > 0 ? itemSubtotal : 0,
                    credit: itemSubtotal < 0 ? Math.abs(itemSubtotal) : 0,
                });
            }
            (expenses || []).forEach(expense => {
                const amount = Number(expense.gl_amount || 0);
                if (Math.abs(amount) < 0.000001) return;
                const code = expense.mapped_account || expense.gl_account || '-';
                const glName = accountName(code);
                journalRows.push({
                    account: code,
                    description: glName || (expense.description ? expense.description : 'Akun ' + code),
                    debit: amount > 0 ? amount : 0,
                    credit: amount < 0 ? Math.abs(amount) : 0,
                });
            });
            if (!summary.has_explicit_ppn_expense && Number(summary.computed_ppn || 0) > 0) {
                journalRows.push({
                    account: '110610',
                    description: accountName('110610') || 'PPN Masukan',
                    debit: Number(summary.computed_ppn),
                    credit: 0,
                });
            }
            const apAmount = Number(summary.total_amount || 0);
            if (Math.abs(apAmount) > 0.000001) {
                const journalCompare = item.compare_data || {};
                const aoApCode = journalCompare.ap_account_no || '';
                const aoApName = journalCompare.ap_account_name || accountName(aoApCode);
                const xmlApCode = item.ap_account || '';
                const xmlApName = accountName(xmlApCode);
                // Utamakan akun AP aktual dari Accurate Online (hasil compare);
                // APACCOUNT XML hanya dipakai bila kodenya ada di master akun AO.
                const apCode = aoApCode || (xmlApName ? xmlApCode : '');
                const apName = aoApName || xmlApName || 'Hutang Usaha (AP)';
                journalRows.push({
                    account: apCode || 'AP',
                    description: apName + ' — ' + (item.vendor_no_mapped || item.vendor_no || '-'),
                    debit: apAmount < 0 ? Math.abs(apAmount) : 0,
                    credit: apAmount > 0 ? apAmount : 0,
                });
            }

            let journalDebit = 0;
            let journalCredit = 0;
            journalRows.forEach(row => {
                journalDebit += row.debit;
                journalCredit += row.credit;
            });
            const journalDiff = journalDebit - journalCredit;

            html += '<div class="mt-4 rounded-lg border border-border bg-background p-3">' +
                '<div class="flex flex-wrap items-center justify-between gap-2">' +
                '<div class="text-sm font-semibold text-foreground">Posisi Jurnal</div>' +
                '<div class="text-xs ' + (Math.abs(journalDiff) > 1 ? 'text-warning' : 'text-success') + '">' +
                (Math.abs(journalDiff) > 1 ? 'Tidak seimbang (selisih ' + esc(num(journalDiff)) + ')' : 'Seimbang') +
                '</div></div>' +
                '<div class="mt-2 overflow-x-auto rounded-lg border border-border">' +
                '<table class="w-full min-w-[680px] text-sm">' +
                '<thead class="border-b border-border bg-accent/30"><tr>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Akun</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Keterangan</th>' +
                '<th class="h-9 px-2 text-right font-medium text-muted-foreground">Debit</th>' +
                '<th class="h-9 px-2 text-right font-medium text-muted-foreground">Kredit</th>' +
                '</tr></thead><tbody>';

            journalRows.forEach(row => {
                html += '<tr class="border-b border-border align-top">' +
                    '<td class="px-2 py-1.5 font-medium text-foreground">' + esc(row.account) + '</td>' +
                    '<td class="px-2 py-1.5 whitespace-normal text-foreground">' + esc(row.description) + '</td>' +
                    '<td class="px-2 py-1.5 text-right text-foreground">' + (row.debit !== 0 ? esc(num(row.debit)) : '-') + '</td>' +
                    '<td class="px-2 py-1.5 text-right text-foreground">' + (row.credit !== 0 ? esc(num(row.credit)) : '-') + '</td>' +
                    '</tr>';
            });

            html += '</tbody><tfoot><tr class="border-t border-border bg-accent/20 font-semibold">' +
                '<td class="px-2 py-1.5 text-foreground" colspan="2">Total</td>' +
                '<td class="px-2 py-1.5 text-right text-foreground">' + esc(num(journalDebit)) + '</td>' +
                '<td class="px-2 py-1.5 text-right text-foreground">' + esc(num(journalCredit)) + '</td>' +
                '</tr></tfoot></table></div>' +
                '<div class="mt-1 text-xs text-muted-foreground">Estimasi dari XML/payload: baris item → debit Persediaan, baris biaya (detailExpense) → debit/kredit sesuai tanda, PPN → debit 110610, total invoice → kredit akun AP (aktual dari Accurate Online bila dokumen sudah ada, selain itu APACCOUNT XML). Nama akun diambil dari master Akun Perkiraan Accurate Online.' +
                '</div></div>';

            if (item.description) {
                html += '<div class="mt-3 rounded-lg border border-border bg-background p-3">' +
                    '<div class="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">Description</div>' +
                    '<div class="mt-1 whitespace-pre-wrap break-words text-sm text-foreground">' + esc(item.description) + '</div>' +
                    '</div>';
            }

            if (item.message) {
                html += '<div class="mt-3 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm text-warning">' + esc(item.message) + '</div>';
            }

            if (data.compare_error) {
                html += '<div class="mt-3 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive">Gagal cek item ke Accurate: ' + esc(data.compare_error) + '</div>';
            }

            const compare = item.compare_data || {};
            const compareDiffs = compare.diffs || [];
            if (item.compared_at || compare.compared_at) {
                html += '<div class="mt-4 rounded-lg border border-border bg-background p-3">' +
                    '<div class="flex flex-wrap items-center justify-between gap-2">' +
                    '<div class="text-sm font-semibold text-foreground">Perbandingan Item dengan Accurate Online</div>' +
                    '<div class="text-xs text-muted-foreground">Dicek: ' + esc(item.compared_at || compare.compared_at) + '</div>' +
                    '</div>';

                if (compareDiffs.length === 0) {
                    html += '<div class="mt-2 rounded-lg border border-success/40 bg-success/10 px-3 py-2 text-sm text-success">Item sama dengan dokumen di Accurate Online.</div>';
                } else {
                    html += '<div class="mt-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm text-warning">' +
                        esc(compareDiffs.length) + ' selisih ditemukan (XML: ' + esc(compare.xml_line_count) +
                        ' baris, Accurate: ' + esc(compare.accurate_line_count) + ' baris).</div>';
                    html += '<div class="mt-2 overflow-x-auto rounded-lg border border-border">' +
                        '<table class="w-full min-w-[820px] text-sm">' +
                        '<thead class="border-b border-border bg-accent/30"><tr>' +
                        '<th class="h-8 px-2 text-left font-medium text-muted-foreground">Tipe</th>' +
                        '<th class="h-8 px-2 text-left font-medium text-muted-foreground">Item</th>' +
                        '<th class="h-8 px-2 text-left font-medium text-muted-foreground">Nilai XML</th>' +
                        '<th class="h-8 px-2 text-left font-medium text-muted-foreground">Nilai Accurate</th>' +
                        '<th class="h-8 px-2 text-left font-medium text-muted-foreground">Selisih</th>' +
                        '</tr></thead><tbody>';

                    const typeLabels = {
                        changed: 'Berbeda',
                        missing_in_accurate: 'Hanya di XML',
                        extra_in_accurate: 'Hanya di Accurate',
                    };
                    const lineText = (line) => {
                        if (!line) return '-';
                        let out = 'Qty ' + esc(line.quantity) + ' ' + esc(line.item_unit || '-') +
                            ' @ ' + esc(num(line.unit_price));
                        if (Number(line.disc_percent || 0) !== 0) {
                            out += ' · disc ' + esc(line.disc_percent) + '%';
                        }
                        return out;
                    };

                    compareDiffs.forEach(diff => {
                        const changeText = Object.keys(diff.changes || {}).length > 0
                            ? Object.values(diff.changes).map(change =>
                                '<div>' + esc(change.label) + ': XML ' + esc(change.xml) +
                                ' → Accurate ' + esc(change.accurate) + '</div>'
                            ).join('')
                            : '-';
                        html += '<tr class="border-b border-border align-top">' +
                            '<td class="px-2 py-1.5 text-warning">' + esc(typeLabels[diff.type] || diff.type) + '</td>' +
                            '<td class="px-2 py-1.5 font-medium text-foreground">' + esc(diff.item_no || '-') + '</td>' +
                            '<td class="px-2 py-1.5 text-foreground">' + lineText(diff.xml) + '</td>' +
                            '<td class="px-2 py-1.5 text-foreground">' + lineText(diff.accurate) + '</td>' +
                            '<td class="px-2 py-1.5 text-foreground">' + changeText + '</td>' +
                            '</tr>';
                    });
                    html += '</tbody></table></div>';
                }

                html += '</div>';
            }

            html += '<div class="mt-4 text-sm font-semibold text-foreground">Baris Item (ITEMLINE)</div>';
            html += '<div class="mt-2 overflow-x-auto rounded-lg border border-border">' +
                '<table class="w-full min-w-[1180px] text-sm">' +
                '<thead class="border-b border-border bg-accent/30"><tr>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">#</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Item XML → Accurate</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Deskripsi</th>' +
                '<th class="h-9 px-2 text-right font-medium text-muted-foreground">Qty</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Satuan</th>' +
                '<th class="h-9 px-2 text-right font-medium text-muted-foreground">Ratio</th>' +
                '<th class="h-9 px-2 text-right font-medium text-muted-foreground">Harga</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Pajak</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Receive Item (RIID)</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Gudang</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Info Akurat / Peringatan</th>' +
                '</tr></thead><tbody>';

            if (lines.length === 0) {
                html += '<tr><td colspan="11" class="px-2 py-6 text-center text-sm text-muted-foreground">Tidak ada baris item (hanya APINVDET).</td></tr>';
            } else {
                lines.forEach(line => {
                    const note = line.validation_warning
                        ? '<div class="text-warning">' + esc(line.validation_warning) + '</div>'
                        : '';
                    const info = line.accurate_unit_info
                        ? '<div class="text-xs text-muted-foreground">' + esc(line.accurate_unit_info) + '</div>'
                        : '';
                    const mapped = line.mapped_item_no && line.mapped_item_no !== line.item_no
                        ? esc(line.item_no) + ' → ' + esc(line.mapped_item_no)
                        : esc(line.item_no);
                    const ri = line.receive_item_number
                        ? esc(line.receive_item_number) + (line.receive_seq ? ' #' + esc(line.receive_seq) : '')
                        : '-';
                    html += '<tr class="border-b border-border align-top">' +
                        '<td class="px-2 py-1.5 text-muted-foreground">' + esc(line.line_no) + '</td>' +
                        '<td class="px-2 py-1.5 font-medium whitespace-normal text-foreground">' + mapped + '</td>' +
                        '<td class="px-2 py-1.5 whitespace-normal text-foreground">' + esc(line.description || '-') + '</td>' +
                        '<td class="px-2 py-1.5 text-right text-foreground">' + esc(line.quantity) + '</td>' +
                        '<td class="px-2 py-1.5 text-foreground">' + esc(line.item_unit || '-') + '</td>' +
                        '<td class="px-2 py-1.5 text-right text-foreground">' + esc(line.unit_ratio) + '</td>' +
                        '<td class="px-2 py-1.5 text-right text-foreground">' + num(line.unit_price) + '</td>' +
                        '<td class="px-2 py-1.5 text-foreground">' + esc(line.tax_code || '-') + '</td>' +
                        '<td class="px-2 py-1.5 text-foreground">' + ri + '</td>' +
                        '<td class="px-2 py-1.5 text-foreground">' + esc(line.warehouse_id || '-') + '</td>' +
                        '<td class="px-2 py-1.5 whitespace-normal">' + info + note + '</td>' +
                        '</tr>';
                });
            }
            html += '</tbody></table></div>';

            html += '<div class="mt-4 text-sm font-semibold text-foreground">Biaya Lain / APINVDET (detailExpense)</div>';
            html += '<div class="mt-2 overflow-x-auto rounded-lg border border-border">' +
                '<table class="w-full min-w-[720px] text-sm">' +
                '<thead class="border-b border-border bg-accent/30"><tr>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">#</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Akun XML → Accurate</th>' +
                '<th class="h-9 px-2 text-right font-medium text-muted-foreground">Jumlah</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Deskripsi</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Alokasi Item</th>' +
                '<th class="h-9 px-2 text-left font-medium text-muted-foreground">Tagih Vendor</th>' +
                '</tr></thead><tbody>';

            if (expenses.length === 0) {
                html += '<tr><td colspan="6" class="px-2 py-6 text-center text-sm text-muted-foreground">Tidak ada APINVDET.</td></tr>';
            } else {
                expenses.forEach(expense => {
                    const expenseCode = expense.mapped_account || expense.gl_account;
                    const expenseGlName = accountName(expenseCode);
                    const mapped = expense.mapped_account && expense.mapped_account !== expense.gl_account
                        ? esc(expense.gl_account) + ' → ' + esc(expense.mapped_account)
                        : esc(expense.gl_account);
                    const mappedWithName = mapped +
                        (expenseGlName ? '<div class="mt-0.5 text-xs font-normal text-muted-foreground">' + esc(expenseGlName) + '</div>' : '');
                    html += '<tr class="border-b border-border align-top">' +
                        '<td class="px-2 py-1.5 text-muted-foreground">' + esc(expense.line_no) + '</td>' +
                        '<td class="px-2 py-1.5 font-medium text-foreground">' + mappedWithName + '</td>' +
                        '<td class="px-2 py-1.5 text-right text-foreground">' + num(expense.gl_amount) + '</td>' +
                        '<td class="px-2 py-1.5 whitespace-normal text-foreground">' + esc(expense.description || '-') + '</td>' +
                        '<td class="px-2 py-1.5 text-foreground">' + (expense.apply_to_item ? 'Ya' : 'Tidak') + '</td>' +
                        '<td class="px-2 py-1.5 text-foreground">' + (expense.charge_to_vendor ? 'Ya' : 'Tidak') + '</td>' +
                        '</tr>';
                });
            }
            html += '</tbody></table></div>';

            if (Number(summary.computed_ppn || 0) > 0) {
                html += '<div class="mt-2 rounded-lg border border-border bg-background px-3 py-2 text-xs text-muted-foreground">' +
                    'PPN otomatis dari kode pajak baris: <strong class="text-foreground">' + esc(num(summary.computed_ppn)) + '</strong> → detailExpense akun 110610 PPN Masukan.' +
                    '</div>';
            }

            if (item.payload && Object.keys(item.payload).length > 0) {
                html += '<details class="mt-3 rounded-lg border border-border bg-background p-3">' +
                    '<summary class="cursor-pointer text-sm font-medium text-foreground">Payload terakhir ke Accurate</summary>' +
                    '<pre class="mt-2 overflow-x-auto whitespace-pre-wrap break-all text-xs text-muted-foreground">' + esc(JSON.stringify(item.payload, null, 2)) + '</pre>' +
                    '</details>';
            }

            if (item.raw_data && Object.keys(item.raw_data).length > 0) {
                html += '<details class="mt-3 rounded-lg border border-border bg-background p-3">' +
                    '<summary class="cursor-pointer text-sm font-medium text-foreground">Raw XML dokumen</summary>' +
                    '<pre class="mt-2 overflow-x-auto whitespace-pre-wrap break-all text-xs text-muted-foreground">' + esc(JSON.stringify(item.raw_data, null, 2)) + '</pre>' +
                    '</details>';
            }

            document.getElementById('detail_body').innerHTML = html;
        }

        document.addEventListener('DOMContentLoaded', function () {
            const saved = sessionStorage.getItem('pis_notice');
            if (saved) {
                sessionStorage.removeItem('pis_notice');
                try {
                    const notice = JSON.parse(saved);
                    toast(notice.type || 'success', notice.message || '');
                } catch (e) {
                    toast('success', saved);
                }
            }

            document.querySelectorAll('.doc-check').forEach(cb => {
                cb.addEventListener('change', updateSelectionInfo);
            });
            updateSelectionInfo();
        });
    </script>
    @endpush
</x-layouts.app>
