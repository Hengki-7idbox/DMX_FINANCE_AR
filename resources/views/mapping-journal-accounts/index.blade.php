<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Mapping Jurnal Voucher" description="Pemetaan akun Accurate Desktop (internal) ke Accurate Online (external) untuk pembuatan Jurnal Voucher Payment">
            <x-button onclick="document.getElementById('auto_modal').showModal()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                Isi Otomatis
            </x-button>
            <x-button onclick="openAdd()">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Tambah Manual
            </x-button>
        </x-page-header>
    </x-slot>

    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    @if($externalError)
        <x-alert type="warning" class="mb-4" title="Daftar akun Accurate Online belum bisa ditarik">
            {{ $externalError }} — mapping yang sudah ada tetap bisa diedit manual.
        </x-alert>
    @endif

    <x-alert type="info" class="mb-4">
        <strong>Isi Otomatis</strong> mencocokkan <strong>nama akun</strong> terlebih dahulu, lalu <strong>kode akun</strong>.
        Kalau beberapa akun external punya nama yang sama, mapping ditandai <strong>Nama ganda</strong> dan harus dipilih manual.
        Mapping ini hanya dipakai untuk Jurnal Voucher Payment, tidak mengubah Mapping Akun Pelunasan.
    </x-alert>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs text-muted-foreground">Total Akun Internal</p>
            <p class="text-2xl font-semibold text-foreground">{{ number_format($summary['total']) }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs text-muted-foreground">Sudah Terpetakan</p>
            <p class="text-2xl font-semibold text-success">{{ number_format($summary['mapped']) }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs text-muted-foreground">Belum Terpetakan</p>
            <p class="text-2xl font-semibold text-warning">{{ number_format($summary['unmapped']) }}</p>
        </div>
        <div class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs text-muted-foreground">Nama Ganda</p>
            <p class="text-2xl font-semibold text-destructive">{{ number_format($summary['ambiguous']) }}</p>
        </div>
    </div>

    <x-card class="mb-4">
        <form method="GET" action="{{ route('mapping-journal-accounts.index') }}" class="flex flex-wrap items-end gap-3">
            <div class="min-w-[16rem] flex-1">
                <label for="q" class="mb-1 block text-xs font-medium text-muted-foreground">Cari</label>
                <input type="text" id="q" name="q" value="{{ $search }}" placeholder="Kode / nama akun internal atau external"
                       class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground focus:outline-none focus:ring-1 focus:ring-ring" />
            </div>
            <div class="w-44">
                <label for="status" class="mb-1 block text-xs font-medium text-muted-foreground">Status</label>
                <select id="status" name="status" class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground">
                    <option value="">Semua</option>
                    <option value="mapped" @selected($status === 'mapped')>Sudah terpetakan</option>
                    <option value="unmapped" @selected($status === 'unmapped')>Belum terpetakan</option>
                    <option value="ambiguous" @selected($status === 'ambiguous')>Nama ganda</option>
                </select>
            </div>
            <x-button type="submit" variant="outline" size="sm">Terapkan</x-button>
            <a href="{{ route('mapping-journal-accounts.index') }}" class="text-sm text-info underline">Reset</a>
        </form>
    </x-card>

    <x-card>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1150px] text-sm">
                <thead class="border-b border-border text-left text-muted-foreground">
                    <tr>
                        <th class="px-2 py-2 font-medium">Kode Internal</th>
                        <th class="px-2 py-2 font-medium">Nama Internal</th>
                        <th class="px-2 py-2 text-right font-medium">Pemakaian</th>
                        <th class="px-2 py-2 text-right font-medium">Total</th>
                        <th class="px-2 py-2 font-medium">Kode External</th>
                        <th class="px-2 py-2 font-medium">Nama External</th>
                        <th class="px-2 py-2 font-medium">Metode</th>
                        <th class="px-2 py-2 font-medium">Status</th>
                        <th class="px-2 py-2 font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr class="border-b border-border/60 align-top">
                            <td class="px-2 py-1.5 font-medium text-foreground">{{ $row->kode_internal }}</td>
                            <td class="px-2 py-1.5 text-muted-foreground">{{ $row->nama_internal ?: '-' }}</td>
                            <td class="px-2 py-1.5 text-right text-muted-foreground">{{ number_format((int) $row->line_count) }}</td>
                            <td class="px-2 py-1.5 text-right text-muted-foreground">{{ number_format((float) $row->total_amount, 2, ',', '.') }}</td>
                            <td class="px-2 py-1.5 text-foreground">{{ $row->kode_external ?: '-' }}</td>
                            <td class="px-2 py-1.5 text-muted-foreground max-w-[260px] truncate" title="{{ $row->nama_external }}">
                                {{ $row->nama_external ?: '-' }}
                            </td>
                            <td class="px-2 py-1.5 text-muted-foreground">
                                {{ \App\Models\MappingJournalAccount::MATCH_LABELS[$row->match_type] ?? $row->match_type }}
                            </td>
                            <td class="px-2 py-1.5">
                                @if($row->is_mapped)
                                    <x-badge type="success">Terpetakan</x-badge>
                                @elseif($row->is_ambiguous)
                                    <x-badge type="warning">Nama ganda</x-badge>
                                @else
                                    <x-badge type="secondary">Belum</x-badge>
                                @endif
                            </td>
                            <td class="px-2 py-1.5">
                                <div class="flex items-center gap-3">
                                    <button type="button"
                                            class="text-info text-xs underline"
                                            data-mapping-id="{{ $row->mapping_id }}"
                                            data-kode-internal="{{ $row->kode_internal }}"
                                            data-nama-internal="{{ $row->nama_internal }}"
                                            data-kode-external="{{ $row->kode_external }}"
                                            data-nama-external="{{ $row->nama_external }}"
                                            onclick="openEdit(this)">Edit</button>
                                    @if($row->mapping_id)
                                        <form method="POST" action="{{ route('mapping-journal-accounts.destroy', $row->mapping_id) }}"
                                              onsubmit="return confirm('Hapus mapping akun {{ $row->kode_internal }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-destructive text-xs underline">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-2 py-6 text-center text-muted-foreground">
                                Belum ada akun internal. Import Payment XML terlebih dahulu, lalu klik Isi Otomatis.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    {{-- Modal tambah/edit --}}
    <dialog id="mapping_modal" class="modal">
        <div class="modal-box max-w-2xl">
            <h3 id="mapping_modal_title" class="font-bold text-lg text-foreground">Tambah Mapping</h3>
            <p class="mt-1 text-sm text-muted-foreground">
                Kode internal dari Accurate Desktop, kode external dari Accurate Online.
            </p>

            <form id="mapping_form" method="POST" action="{{ route('mapping-journal-accounts.store') }}" class="mt-3">
                @csrf
                <input type="hidden" name="_method" id="mapping_method" value="POST" />

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="mapping_kode_internal" class="mb-1 block text-xs font-medium text-muted-foreground">Kode Internal</label>
                        <input type="text" id="mapping_kode_internal" name="kode_internal" required maxlength="50"
                               class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground" />
                    </div>
                    <div>
                        <label for="mapping_nama_internal" class="mb-1 block text-xs font-medium text-muted-foreground">Nama Internal</label>
                        <input type="text" id="mapping_nama_internal" name="nama_internal" maxlength="255"
                               class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground" />
                    </div>
                    <div>
                        <label for="mapping_kode_external" class="mb-1 block text-xs font-medium text-muted-foreground">Akun External</label>
                        <select id="mapping_kode_external" name="kode_external"
                                class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground">
                            <option value="">-- pilih akun external --</option>
                        </select>
                    </div>
                    <div>
                        <label for="mapping_nama_external" class="mb-1 block text-xs font-medium text-muted-foreground">Nama External</label>
                        <input type="text" id="mapping_nama_external" name="nama_external" maxlength="255"
                               class="w-full min-h-9 rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground" />
                    </div>
                </div>

                <div class="modal-action">
                    <button type="submit" class="btn btn-primary">Simpan</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('mapping_modal').close()">Batal</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    {{-- Modal isi otomatis --}}
    <dialog id="auto_modal" class="modal">
        <div class="modal-box">
            <h3 class="font-bold text-lg text-foreground">Isi Otomatis Mapping</h3>
            <p class="py-2 text-sm text-muted-foreground">
                Sistem akan mencocokkan nama akun lebih dulu, lalu kode akun.
                Mapping yang sudah ada tidak ditimpa kecuali Anda centang di bawah.
                Nama akun yang ganda tidak dipilih otomatis.
            </p>
            <form action="{{ route('mapping-journal-accounts.auto-fill') }}" method="POST">
                @csrf
                <label class="mb-4 flex items-start gap-2 text-sm text-foreground">
                    <input type="checkbox" name="overwrite" value="1" class="mt-1" />
                    <span>Timpa mapping manual yang sudah ada</span>
                </label>
                <div class="modal-action">
                    <button type="submit" class="btn btn-primary">Jalankan</button>
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('auto_modal').close()">Batal</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    @push('scripts')
    <script>
        const externalAccounts = @json(array_values($externalAccounts));
        const storeUrl = @json(route('mapping-journal-accounts.store'));
        const updateBase = @json(url('/mapping-journal-accounts'));

        function fillExternalSelect(selectedCode, selectedName) {
            const select = document.getElementById('mapping_kode_external');
            select.innerHTML = '';
            select.add(new Option('-- pilih akun external --', ''));

            let found = false;
            externalAccounts.forEach(function (account) {
                const option = new Option(account.no + ' — ' + account.name, account.no);
                option.dataset.name = account.name;
                if (String(account.no) === String(selectedCode || '')) {
                    option.selected = true;
                    found = true;
                }
                select.add(option);
            });

            if (selectedCode && !found) {
                const option = new Option(selectedCode + ' — ' + (selectedName || ''), selectedCode);
                option.dataset.name = selectedName || '';
                option.selected = true;
                select.add(option);
            }

            syncExternalName();
        }

        function syncExternalName() {
            const select = document.getElementById('mapping_kode_external');
            const option = select.selectedOptions[0];
            document.getElementById('mapping_nama_external').value = option && option.dataset.name ? option.dataset.name : '';
        }

        function openAdd() {
            const form = document.getElementById('mapping_form');
            form.action = storeUrl;
            document.getElementById('mapping_method').value = 'POST';
            document.getElementById('mapping_modal_title').textContent = 'Tambah Mapping';
            form.reset();
            document.getElementById('mapping_kode_internal').readOnly = false;
            fillExternalSelect('', '');
            document.getElementById('mapping_modal').showModal();
        }

        function openEdit(button) {
            const form = document.getElementById('mapping_form');
            const mappingId = button.dataset.mappingId;

            if (mappingId) {
                form.action = updateBase + '/' + mappingId;
                document.getElementById('mapping_method').value = 'PUT';
                document.getElementById('mapping_modal_title').textContent = 'Edit Mapping';
                document.getElementById('mapping_kode_internal').readOnly = false;
            } else {
                form.action = storeUrl;
                document.getElementById('mapping_method').value = 'POST';
                document.getElementById('mapping_modal_title').textContent = 'Tambah Mapping';
                document.getElementById('mapping_kode_internal').readOnly = false;
            }

            document.getElementById('mapping_kode_internal').value = button.dataset.kodeInternal || '';
            document.getElementById('mapping_nama_internal').value = button.dataset.namaInternal || '';
            fillExternalSelect(button.dataset.kodeExternal || '', button.dataset.namaExternal || '');
            document.getElementById('mapping_modal').showModal();
        }

        document.addEventListener('DOMContentLoaded', function () {
            const select = document.getElementById('mapping_kode_external');
            if (select) {
                select.addEventListener('change', syncExternalName);
            }
        });
    </script>
    @endpush
</x-layouts.app>
