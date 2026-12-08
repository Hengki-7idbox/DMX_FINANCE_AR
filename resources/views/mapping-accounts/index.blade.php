<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Mapping Akun" description="Pemetaan akun Accurate Desktop (internal) ke Accurate Online (external)">
            <x-button onclick="window.location='{{ route('mapping-accounts.create') }}'">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Tambah Mapping
            </x-button>
        </x-page-header>
    </x-slot>

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif
    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif

    <x-alert type="info" class="mb-4">
        Akun XML Desktop yang tidak ada padanannya di Accurate Online harus dipetakan di sini.
        Bila sebuah akun belum dipetakan, halaman Pelunasan DBM menampilkan peringatan sebelum kirim.
    </x-alert>

    <x-card class="mb-4">
        <form method="GET" action="{{ route('mapping-accounts.index') }}" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-muted-foreground">Cabang</label>
                <select name="branch" class="h-9 rounded-md border border-border bg-background px-2 text-sm">
                    <option value="ALL" @selected(($branch ?? 'ALL') === 'ALL')>Semua</option>
                    <option value="JKT" @selected(($branch ?? '') === 'JKT')>Jakarta</option>
                    <option value="SBY" @selected(($branch ?? '') === 'SBY')>Surabaya</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-muted-foreground">Jenis</label>
                <select name="jenis" class="h-9 rounded-md border border-border bg-background px-2 text-sm">
                    <option value="ALL" @selected(($jenis ?? 'ALL') === 'ALL')>Semua</option>
                    <option value="BANK" @selected(($jenis ?? '') === 'BANK')>Rekening Bank</option>
                    <option value="DISCOUNT" @selected(($jenis ?? '') === 'DISCOUNT')>Diskon XML</option>
                    <option value="PPN" @selected(($jenis ?? '') === 'PPN')>Diskon PPN</option>
                    <option value="OTHER" @selected(($jenis ?? '') === 'OTHER')>Lain-lain</option>
                </select>
            </div>
            <x-button type="submit" variant="outline" size="sm">Terapkan</x-button>
        </form>
    </x-card>

    <x-card>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-border text-left text-muted-foreground">
                    <tr>
                        <th class="px-2 py-2 font-medium">Cabang</th>
                        <th class="px-2 py-2 font-medium">Jenis</th>
                        <th class="px-2 py-2 font-medium">Kode Internal</th>
                        <th class="px-2 py-2 font-medium">Kode External</th>
                        <th class="px-2 py-2 font-medium">Nama</th>
                        <th class="px-2 py-2 font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($accounts as $row)
                        <tr class="border-b border-border/60">
                            <td class="px-2 py-1.5">
                                <span class="inline-flex items-center rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-foreground">{{ $row->branch }}</span>
                            </td>
                            <td class="px-2 py-1.5 text-muted-foreground">{{ \App\Models\MappingAccount::JENIS_LABELS[$row->jenis] ?? $row->jenis }}</td>
                            <td class="px-2 py-1.5 font-medium text-foreground">{{ $row->kode_internal }}</td>
                            <td class="px-2 py-1.5 text-foreground">{{ $row->kode_external }}</td>
                            <td class="px-2 py-1.5 text-muted-foreground">{{ $row->nama ?: '—' }}</td>
                            <td class="px-2 py-1.5">
                                <div class="flex items-center gap-3">
                                    <a class="text-info text-xs underline" href="{{ route('mapping-accounts.edit', $row) }}">Edit</a>
                                    <form method="POST" action="{{ route('mapping-accounts.destroy', $row) }}"
                                          onsubmit="return confirm('Hapus mapping akun {{ $row->kode_internal }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-destructive text-xs underline">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-2 py-6 text-center text-muted-foreground">Belum ada data mapping akun.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</x-layouts.app>
