<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Tambah Mapping Akun" description="Pemetaan akun Accurate Desktop ke Accurate Online" />
    </x-slot>

    @if($errors->any())
        <x-alert type="error" class="mb-4">
            <ul class="list-disc pl-4 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    <x-card>
        <form method="POST" action="{{ route('mapping-accounts.store') }}" class="space-y-4 p-1">
            @csrf

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label for="branch" class="mb-1 block text-xs font-medium text-muted-foreground">Cabang</label>
                    <select name="branch" id="branch" required
                            class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground">
                        <option value="JKT" @selected(old('branch') === 'JKT')>Jakarta</option>
                        <option value="SBY" @selected(old('branch') === 'SBY')>Surabaya</option>
                        <option value="ALL" @selected(old('branch') === 'ALL')>Semua</option>
                    </select>
                </div>

                <div>
                    <label for="jenis" class="mb-1 block text-xs font-medium text-muted-foreground">Jenis</label>
                    <select name="jenis" id="jenis" required
                            class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground">
                        <option value="BANK" @selected(old('jenis') === 'BANK')>Rekening Bank</option>
                        <option value="DISCOUNT" @selected(old('jenis') === 'DISCOUNT')>Diskon XML</option>
                        <option value="PPN" @selected(old('jenis') === 'PPN')>Diskon PPN</option>
                        <option value="OTHER" @selected(old('jenis') === 'OTHER')>Lain-lain</option>
                    </select>
                </div>

                <div>
                    <label for="kode_internal" class="mb-1 block text-xs font-medium text-muted-foreground">Kode Internal (Desktop)</label>
                    <input type="text" name="kode_internal" id="kode_internal" maxlength="50" required
                           value="{{ old('kode_internal') }}"
                           class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground" />
                </div>

                <div>
                    <label for="kode_external" class="mb-1 block text-xs font-medium text-muted-foreground">Kode External (Online)</label>
                    <input type="text" name="kode_external" id="kode_external" maxlength="50" required
                           value="{{ old('kode_external') }}"
                           class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground" />
                </div>

                <div class="md:col-span-2">
                    <label for="nama" class="mb-1 block text-xs font-medium text-muted-foreground">Nama Akun (opsional)</label>
                    <input type="text" name="nama" id="nama" maxlength="255"
                           value="{{ old('nama') }}"
                           class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground" />
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <x-button type="button" variant="outline" onclick="window.location='{{ route('mapping-accounts.index') }}'">Batal</x-button>
                <x-button type="submit">Simpan</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.app>
