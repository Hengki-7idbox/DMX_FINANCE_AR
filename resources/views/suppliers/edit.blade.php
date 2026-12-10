<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Edit Supplier" back-url="{{ route('suppliers.index', ['tab' => $tab ?? $supplier->source_type]) }}" />
    </x-slot>

    <x-card>
        <form action="{{ route('suppliers.update', ['supplier' => $supplier, 'tab' => $tab ?? $supplier->source_type]) }}" method="POST">
            @csrf
            @method('PUT')
            <div class="grid gap-6 md:grid-cols-2">
                <x-form-group label="Kode Supplier" for="supplier_code">
                    <x-input id="supplier_code" value="{{ $supplier->supplier_code }}" disabled />
                </x-form-group>

                <x-form-group label="Source" for="source_type">
                    <x-input id="source_type" value="{{ strtoupper($supplier->source_type) }}" disabled />
                </x-form-group>

                <x-form-group label="Nama Supplier" for="supplier_name" :error="$errors->first('supplier_name')" :required="true">
                    <x-input id="supplier_name" name="supplier_name" value="{{ old('supplier_name', $supplier->supplier_name) }}" />
                </x-form-group>

                <x-form-group label="Kategori" for="category" :error="$errors->first('category')">
                    <x-input id="category" name="category" value="{{ old('category', $supplier->category) }}" />
                </x-form-group>

                <x-form-group label="Kategori Accurate" for="accurate_category" :error="$errors->first('accurate_category')">
                    <x-input id="accurate_category" name="accurate_category" value="{{ old('accurate_category', $supplier->accurate_category) }}" />
                </x-form-group>

                <x-form-group label="NPWP" for="tax_number" :error="$errors->first('tax_number')">
                    <x-input id="tax_number" name="tax_number" value="{{ old('tax_number', $supplier->tax_number) }}" />
                </x-form-group>

                <x-form-group label="NIK" for="id_card" :error="$errors->first('id_card')">
                    <x-input id="id_card" name="id_card" value="{{ old('id_card', $supplier->id_card) }}" />
                </x-form-group>

                <x-form-group label="Nama Wajib Pajak" for="tax_name" :error="$errors->first('tax_name')">
                    <x-input id="tax_name" name="tax_name" value="{{ old('tax_name', $supplier->tax_name) }}" />
                </x-form-group>

                <x-form-group label="NPPKP" for="nppkp" :error="$errors->first('nppkp')">
                    <x-input id="nppkp" name="nppkp" value="{{ old('nppkp', $supplier->nppkp) }}" />
                </x-form-group>

                <x-form-group label="Mata Uang" for="currency" :error="$errors->first('currency')" :required="true">
                    <select id="currency" name="currency" class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-ring">
                        @foreach(['IDR', 'USD', 'AUD', 'SGD', 'EUR', 'CNY', 'THB', 'RMB', 'BAHT'] as $currency)
                            <option value="{{ $currency }}" {{ old('currency', $supplier->currency) === $currency ? 'selected' : '' }}>{{ $currency }}</option>
                        @endforeach
                    </select>
                </x-form-group>

                <x-form-group label="Payment Term" for="payment_term_id" :error="$errors->first('payment_term_id')" :required="true">
                    <select id="payment_term_id" name="payment_term_id" class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-ring">
                        <option value="">Pilih Payment Term</option>
                        @foreach($paymentTerms as $term)
                            <option value="{{ $term->id }}" {{ old('payment_term_id', $supplier->payment_term_id) == $term->id ? 'selected' : '' }}>
                                {{ $term->term_name }} ({{ $term->days }} days)
                            </option>
                        @endforeach
                    </select>
                </x-form-group>

                <x-form-group label="Saldo" for="balance" :error="$errors->first('balance')">
                    <x-input id="balance" name="balance" type="number" step="0.01" value="{{ old('balance', $supplier->balance) }}" />
                </x-form-group>

                <x-form-group label="Saldo Awal per Tanggal" for="balance_date" :error="$errors->first('balance_date')">
                    <x-input id="balance_date" name="balance_date" type="date" value="{{ old('balance_date', optional($supplier->balance_date)->format('Y-m-d')) }}" />
                </x-form-group>

                <x-form-group label="Akun Utang" for="payable_account" :error="$errors->first('payable_account')">
                    <x-input id="payable_account" name="payable_account" value="{{ old('payable_account', $supplier->payable_account) }}" />
                </x-form-group>

                <x-form-group label="Default Deskripsi" for="default_description" :error="$errors->first('default_description')">
                    <x-input id="default_description" name="default_description" value="{{ old('default_description', $supplier->default_description) }}" />
                </x-form-group>

                <x-form-group label="Tipe Pemasok" for="supplier_type" :error="$errors->first('supplier_type')">
                    <x-input id="supplier_type" name="supplier_type" value="{{ old('supplier_type', $supplier->supplier_type) }}" />
                </x-form-group>

                <x-form-group label="Dipakai di Cabang" for="branch_name" :error="$errors->first('branch_name')">
                    <x-input id="branch_name" name="branch_name" value="{{ old('branch_name', $supplier->branch_name) }}" />
                </x-form-group>

                <x-form-group label="Pakai No. Tagihan" for="use_bill_number" :error="$errors->first('use_bill_number')">
                    <select id="use_bill_number" name="use_bill_number" class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-ring">
                        <option value="1" {{ old('use_bill_number', $supplier->use_bill_number ? '1' : '0') == '1' ? 'selected' : '' }}>Ya</option>
                        <option value="0" {{ old('use_bill_number', $supplier->use_bill_number ? '1' : '0') == '0' ? 'selected' : '' }}>Tidak</option>
                    </select>
                </x-form-group>

                <x-form-group label="Harga Termasuk Pajak" for="default_inclusive_tax" :error="$errors->first('default_inclusive_tax')">
                    <select id="default_inclusive_tax" name="default_inclusive_tax" class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-ring">
                        <option value="0" {{ old('default_inclusive_tax', $supplier->default_inclusive_tax ? '1' : '0') == '0' ? 'selected' : '' }}>Tidak</option>
                        <option value="1" {{ old('default_inclusive_tax', $supplier->default_inclusive_tax ? '1' : '0') == '1' ? 'selected' : '' }}>Ya</option>
                    </select>
                </x-form-group>

                <x-form-group label="Status" for="status" :error="$errors->first('status')" :required="true">
                    <select id="status" name="status" class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-ring">
                        <option value="ACTIVE" {{ old('status', $supplier->status) === 'ACTIVE' ? 'selected' : '' }}>Active</option>
                        <option value="INACTIVE" {{ old('status', $supplier->status) === 'INACTIVE' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </x-form-group>

                <x-form-group label="Email" for="email" :error="$errors->first('email')">
                    <x-input id="email" name="email" type="email" value="{{ old('email', $supplier->email) }}" />
                </x-form-group>

                <x-form-group label="Telepon" for="phone" :error="$errors->first('phone')">
                    <x-input id="phone" name="phone" value="{{ old('phone', $supplier->phone) }}" />
                </x-form-group>

                <x-form-group label="Kontak" for="contact" :error="$errors->first('contact')">
                    <x-input id="contact" name="contact" value="{{ old('contact', $supplier->contact) }}" />
                </x-form-group>

                <x-form-group label="Fax" for="fax" :error="$errors->first('fax')">
                    <x-input id="fax" name="fax" value="{{ old('fax', $supplier->fax) }}" />
                </x-form-group>

                <x-form-group label="Website" for="website" :error="$errors->first('website')">
                    <x-input id="website" name="website" value="{{ old('website', $supplier->website) }}" />
                </x-form-group>

                <div class="md:col-span-2">
                    <x-form-group label="Alamat 1" for="address_line1" :error="$errors->first('address_line1')">
                        <x-textarea id="address_line1" name="address_line1">{{ old('address_line1', $supplier->address_line1) }}</x-textarea>
                    </x-form-group>
                </div>

                <x-form-group label="Alamat 2" for="address_line2" :error="$errors->first('address_line2')">
                    <x-input id="address_line2" name="address_line2" value="{{ old('address_line2', $supplier->address_line2) }}" />
                </x-form-group>

                <x-form-group label="Kota" for="city" :error="$errors->first('city')">
                    <x-input id="city" name="city" value="{{ old('city', $supplier->city) }}" />
                </x-form-group>

                <x-form-group label="Provinsi" for="state" :error="$errors->first('state')">
                    <x-input id="state" name="state" value="{{ old('state', $supplier->state) }}" />
                </x-form-group>

                <x-form-group label="Kode Pos" for="zip_code" :error="$errors->first('zip_code')">
                    <x-input id="zip_code" name="zip_code" value="{{ old('zip_code', $supplier->zip_code) }}" />
                </x-form-group>

                <x-form-group label="Negara" for="country" :error="$errors->first('country')">
                    <x-input id="country" name="country" value="{{ old('country', $supplier->country) }}" />
                </x-form-group>

                <div class="md:col-span-2">
                    <x-form-group label="Alamat Pajak" for="tax_address" :error="$errors->first('tax_address')">
                        <x-textarea id="tax_address" name="tax_address">{{ old('tax_address', $supplier->tax_address) }}</x-textarea>
                    </x-form-group>
                </div>

                <div class="md:col-span-2">
                    <x-form-group label="Catatan" for="notes" :error="$errors->first('notes')">
                        <x-textarea id="notes" name="notes">{{ old('notes', $supplier->notes) }}</x-textarea>
                    </x-form-group>
                </div>
            </div>

            <div class="mt-6 flex justify-end gap-2">
                <x-button href="{{ route('suppliers.index', ['tab' => $tab ?? $supplier->source_type]) }}" variant="outline">
                    Batal
                </x-button>
                <x-button type="submit">
                    Update
                </x-button>
            </div>
        </form>
    </x-card>
</x-layouts.app>
