<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Detail Supplier" back-url="{{ route('suppliers.index', ['tab' => $tab ?? $supplier->source_type]) }}">
            <x-button href="{{ route('suppliers.edit', ['supplier' => $supplier, 'tab' => $tab ?? $supplier->source_type]) }}" variant="outline">
                <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                </svg>
                Edit
            </x-button>
        </x-page-header>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card title="Informasi Supplier" class="lg:col-span-2">
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <p class="text-sm text-muted-foreground">Kode Supplier</p>
                    <p class="font-medium">{{ $supplier->supplier_code }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Nama Supplier</p>
                    <p class="font-medium">{{ $supplier->supplier_name }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Kategori</p>
                    <p class="font-medium">{{ $supplier->category ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Kategori Accurate</p>
                    <p class="font-medium">{{ $supplier->accurate_category ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Tipe Pemasok</p>
                    <p class="font-medium">{{ $supplier->supplier_type ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Dipakai di Cabang</p>
                    <p class="font-medium">{{ $supplier->branch_name ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Source</p>
                    <x-badge :type="$supplier->source_type === 'external' ? 'info' : 'warning'">
                        {{ strtoupper($supplier->source_type) }}
                    </x-badge>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">NPWP</p>
                    <p class="font-medium">{{ $supplier->tax_number ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">NIK</p>
                    <p class="font-medium">{{ $supplier->id_card ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Nama Wajib Pajak</p>
                    <p class="font-medium">{{ $supplier->tax_name ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">NPPKP</p>
                    <p class="font-medium">{{ $supplier->nppkp ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Payment Term</p>
                    <p class="font-medium">{{ $supplier->paymentTerm->term_name ?? '-' }} ({{ $supplier->paymentTerm->days ?? 0 }} days)</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Mata Uang</p>
                    <p class="font-medium">{{ $supplier->currency }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Harga Termasuk Pajak</p>
                    <p class="font-medium">{{ $supplier->default_inclusive_tax ? 'Ya' : 'Tidak' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Status</p>
                    <x-badge :type="$supplier->status === 'ACTIVE' ? 'success' : 'secondary'">
                        {{ $supplier->status }}
                    </x-badge>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Saldo</p>
                    <p class="font-medium">{{ $supplier->currency === 'IDR' ? 'Rp ' : '' }}{{ number_format((float) $supplier->balance, 2, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Saldo Awal per Tanggal</p>
                    <p class="font-medium">{{ optional($supplier->balance_date)->format('d/m/Y') ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Akun Utang</p>
                    <p class="font-medium">{{ $supplier->payable_account ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Default Deskripsi</p>
                    <p class="font-medium">{{ $supplier->default_description ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Pakai No. Tagihan</p>
                    <p class="font-medium">{{ $supplier->use_bill_number ? 'Ya' : 'Tidak' }}</p>
                </div>
                <div class="md:col-span-2">
                    <p class="text-sm text-muted-foreground">Alamat</p>
                    <p class="font-medium">
                        {{ $supplier->address_line1 ?? '-' }}
                        @if($supplier->address_line2)
                            <br>{{ $supplier->address_line2 }}
                        @endif
                    </p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Kota</p>
                    <p class="font-medium">{{ $supplier->city ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Provinsi</p>
                    <p class="font-medium">{{ $supplier->state ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Kode Pos</p>
                    <p class="font-medium">{{ $supplier->zip_code ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Negara</p>
                    <p class="font-medium">{{ $supplier->country ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Telepon</p>
                    <p class="font-medium">{{ $supplier->phone ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Kontak</p>
                    <p class="font-medium">{{ $supplier->contact ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Fax</p>
                    <p class="font-medium">{{ $supplier->fax ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Email</p>
                    <p class="font-medium">{{ $supplier->email ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Website</p>
                    <p class="font-medium">{{ $supplier->website ?? '-' }}</p>
                </div>
                <div class="md:col-span-2">
                    <p class="text-sm text-muted-foreground">Alamat Pajak</p>
                    <p class="font-medium">{{ $supplier->tax_address ?? '-' }}</p>
                </div>
                <div class="md:col-span-2">
                    <p class="text-sm text-muted-foreground">Catatan</p>
                    <p class="font-medium">{{ $supplier->notes ?? '-' }}</p>
                </div>
            </div>
        </x-card>

        <x-card title="Ringkasan">
            <div class="text-center py-4">
                <p class="text-sm text-muted-foreground">Saldo Vendor</p>
                <p class="text-3xl font-bold">
                    {{ $supplier->currency === 'IDR' ? 'Rp ' : '' }}{{ number_format((float) $supplier->balance, 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">{{ $supplier->currency }}</p>
            </div>
        </x-card>
    </div>
</x-layouts.app>
