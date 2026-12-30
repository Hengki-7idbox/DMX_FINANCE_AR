<x-layouts.app>
    <x-slot name="header">
        <x-page-header title="Special Morowali" description="Mockup faktur pajak manual, PDF/Excel invoice, dan XML Coretax setelah Approved">
            <x-button href="{{ route('tax.special-morowali.create') }}">Tambah Invoice</x-button>
        </x-page-header>
    </x-slot>

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif

    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif

    @if($errors->any())
        <x-alert type="error" class="mb-4">
            <ul class="list-disc pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    <form method="GET" action="{{ route('tax.special-morowali.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <div class="w-64">
            <label for="search" class="mb-1 block text-xs font-medium text-muted-foreground">Cari Invoice / Pembeli / PO</label>
            <input type="text" id="search" name="search" value="{{ request('search') }}" placeholder="Cari..." class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm" />
        </div>
        <div class="w-44">
            <label for="status" class="mb-1 block text-xs font-medium text-muted-foreground">Status</label>
            <select id="status" name="status" class="flex h-9 w-full rounded-lg border border-border bg-background px-3 py-1 text-sm">
                <option value="">Semua</option>
                <option value="draft" @selected(request('status') === 'draft')>Draft</option>
                <option value="approved" @selected(request('status') === 'approved')>Approved</option>
            </select>
        </div>
        <button type="submit" class="inline-flex h-9 items-center rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground hover:opacity-90">Filter</button>
        <a href="{{ route('tax.special-morowali.index') }}" class="inline-flex h-9 items-center rounded-lg border border-border px-4 text-sm text-muted-foreground hover:bg-accent">Reset</a>
    </form>

    <form id="bulk_xml_form" method="POST" action="{{ route('tax.special-morowali.bulk-xml') }}">
        @csrf
        <x-card>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-sm text-muted-foreground">
                    <input type="checkbox" id="check_all" class="h-4 w-4 accent-primary">
                    <label for="check_all">Pilih semua invoice Approved</label>
                </div>
                <button type="submit" class="inline-flex h-9 items-center rounded-lg border border-border px-4 text-sm font-medium hover:bg-accent">
                    Download XML Bulk
                </button>
            </div>

            <div class="w-full overflow-x-auto">
                <table class="w-full min-w-[1100px] text-sm">
                    <thead class="border-b border-border">
                        <tr>
                            <th class="h-10 w-10 px-2 text-left font-medium text-muted-foreground">Pilih</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Invoice No</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Tanggal</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Pembeli</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">No PO</th>
                            <th class="h-10 px-2 text-right font-medium text-muted-foreground">DPP</th>
                            <th class="h-10 px-2 text-right font-medium text-muted-foreground">PPN</th>
                            <th class="h-10 px-2 text-left font-medium text-muted-foreground">Status</th>
                            <th class="h-10 px-2 text-right font-medium text-muted-foreground">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invoices as $invoice)
                            <tr class="border-b border-border hover:bg-accent/40">
                                <td class="px-2 py-2">
                                    <input type="checkbox" name="ids[]" value="{{ $invoice->id }}"
                                           class="bulk-check h-4 w-4 accent-primary"
                                           @disabled(!$invoice->isApproved())>
                                </td>
                                <td class="px-2 py-2 font-medium">{{ $invoice->invoice_no }}</td>
                                <td class="px-2 py-2">{{ $invoice->invoice_date?->format('d/m/Y') }}</td>
                                <td class="max-w-[260px] truncate px-2 py-2" title="{{ $invoice->buyer_name }}">{{ $invoice->buyer_name ?: '-' }}</td>
                                <td class="px-2 py-2">{{ $invoice->po_number ?: '-' }}</td>
                                <td class="px-2 py-2 text-right">{{ number_format((float) $invoice->dpp, 2, ',', '.') }}</td>
                                <td class="px-2 py-2 text-right">{{ number_format((float) $invoice->vat, 2, ',', '.') }}</td>
                                <td class="px-2 py-2">
                                    @if($invoice->isApproved())
                                        <x-badge type="success">Approved</x-badge>
                                    @else
                                        <x-badge type="warning">Draft</x-badge>
                                    @endif
                                </td>
                                <td class="px-2 py-2">
                                    <div class="flex flex-wrap justify-end gap-1.5">
                                        <a href="{{ route('tax.special-morowali.edit', $invoice) }}" class="rounded-md border border-border px-2 py-1 text-xs hover:bg-accent">Detail</a>
                                        <a href="{{ route('tax.special-morowali.mockup', $invoice) }}" target="_blank" rel="noopener" class="rounded-md border border-border px-2 py-1 text-xs hover:bg-accent">View Mockup</a>
                                        <a href="{{ route('tax.special-morowali.pdf', $invoice) }}" class="rounded-md border border-border px-2 py-1 text-xs hover:bg-accent">PDF</a>
                                        <a href="{{ route('tax.special-morowali.excel', $invoice) }}" class="rounded-md border border-border px-2 py-1 text-xs hover:bg-accent">Excel</a>
                                        @if($invoice->isApproved())
                                            <a href="{{ route('tax.special-morowali.xml', $invoice) }}" class="rounded-md border border-primary px-2 py-1 text-xs text-primary hover:bg-primary/10">XML</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-2 py-8 text-center text-muted-foreground">Belum ada invoice Special Morowali.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    </form>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const all = document.getElementById('check_all');
            const checks = Array.from(document.querySelectorAll('.bulk-check:not(:disabled)'));
            if (!all) return;
            all.addEventListener('change', function () {
                checks.forEach(function (cb) { cb.checked = all.checked; });
            });
        });
    </script>
</x-layouts.app>
