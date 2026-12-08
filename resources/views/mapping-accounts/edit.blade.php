<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Edit Mapping Akun" description="Ubah pemetaan akun Accurate Desktop ke Accurate Online" />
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
        <form method="POST" action="{{ route('mapping-accounts.update', $account) }}" class="space-y-4 p-1">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label for="branch" class="mb-1 block text-xs font-medium text-muted-foreground">Cabang</label>
                    <select name="branch" id="branch" required
                            class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground">
                        @foreach(['JKT', 'SBY', 'ALL'] as $b)
                            <option value="{{ $b }}" @selected(old('branch', $account->branch) === $b)>{{ $b === 'ALL' ? 'Semua' : $b }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="jenis" class="mb-1 block text-xs font-medium text-muted-foreground">Jenis</label>
                    <select name="jenis" id="jenis" required
                            class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground">
                        @foreach(\App\Models\MappingAccount::JENIS_LABELS as $value => $label)
                            <option value="{{ $value }}" @selected(old('jenis', $account->jenis) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="kode_internal" class="mb-1 block text-xs font-medium text-muted-foreground">Kode Internal (Desktop)</label>
                    <input type="text" name="kode_internal" id="kode_internal" maxlength="50" required
                           value="{{ old('kode_internal', $account->kode_internal) }}"
                           class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground" />
                </div>

                <div>
                    <label for="kode_external" class="mb-1 block text-xs font-medium text-muted-foreground">Kode External (Online)</label>
                    <input type="text" name="kode_external" id="kode_external" maxlength="50" required
                           value="{{ old('kode_external', $account->kode_external) }}"
                           class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground" />
                </div>

                <div class="md:col-span-2">
                    <label for="nama" class="mb-1 block text-xs font-medium text-muted-foreground">Nama Akun (opsional)</label>
                    <input type="text" name="nama" id="nama" maxlength="255"
                           value="{{ old('nama', $account->nama) }}"
                           class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-foreground" />
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <x-button type="button" variant="outline" onclick="window.location='{{ route('mapping-accounts.index') }}'">Batal</x-button>
                <x-button type="submit">Simpan Perubahan</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.app>
