@php
    $prefix = $prefix ?? 'xml';
    $showFailed = $failed ?? false;
@endphp

<div id="{{ $prefix }}_step_progress" class="hidden">
    <div class="flex items-center justify-between text-sm text-muted-foreground">
        <span id="{{ $prefix }}_phase">Mengunggah file...</span>
        <span id="{{ $prefix }}_percent" class="font-medium text-foreground">0%</span>
    </div>
    <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-accent">
        <div id="{{ $prefix }}_bar" class="h-full w-0 rounded-full bg-primary transition-all duration-150"></div>
    </div>
    <p class="mt-2 text-xs text-tertiary">
        Jangan tutup jendela ini sampai proses selesai. Import bersifat idempotent,
        jadi aman diulang bila terputus.
    </p>

    <div class="mt-4 grid grid-cols-2 gap-2 text-center {{ $showFailed ? 'sm:grid-cols-5' : 'sm:grid-cols-4' }}">
        <div class="rounded-lg border border-border p-2">
            <div class="text-xs text-muted-foreground">Dibuat</div>
            <div id="{{ $prefix }}_count_created" class="text-lg font-semibold text-foreground">0</div>
        </div>
        <div class="rounded-lg border border-border p-2">
            <div class="text-xs text-muted-foreground">Diperbarui</div>
            <div id="{{ $prefix }}_count_updated" class="text-lg font-semibold text-foreground">0</div>
        </div>
        <div class="rounded-lg border border-border p-2">
            <div class="text-xs text-muted-foreground">Tidak berubah</div>
            <div id="{{ $prefix }}_count_unchanged" class="text-lg font-semibold text-foreground">0</div>
        </div>
        <div class="rounded-lg border border-border p-2">
            <div class="text-xs text-muted-foreground">Dilewati</div>
            <div id="{{ $prefix }}_count_skipped" class="text-lg font-semibold text-foreground">0</div>
        </div>
        @if($showFailed)
            <div class="rounded-lg border border-border p-2">
                <div class="text-xs text-muted-foreground">Gagal</div>
                <div id="{{ $prefix }}_count_failed" class="text-lg font-semibold text-destructive">0</div>
            </div>
        @endif
    </div>
</div>

<div id="{{ $prefix }}_step_result" class="hidden">
    <div id="{{ $prefix }}_result_alert" class="mt-2 rounded-lg border p-3 text-sm"></div>

    <p id="{{ $prefix }}_result_file" class="mt-3 text-xs text-muted-foreground"></p>

    <div class="mt-3 grid grid-cols-2 gap-2 text-center {{ $showFailed ? 'sm:grid-cols-5' : 'sm:grid-cols-4' }}">
        <div class="rounded-lg border border-border p-2">
            <div class="text-xs text-muted-foreground">Dibuat</div>
            <div id="{{ $prefix }}_result_created" class="text-lg font-semibold text-foreground">0</div>
        </div>
        <div class="rounded-lg border border-border p-2">
            <div class="text-xs text-muted-foreground">Diperbarui</div>
            <div id="{{ $prefix }}_result_updated" class="text-lg font-semibold text-foreground">0</div>
        </div>
        <div class="rounded-lg border border-border p-2">
            <div class="text-xs text-muted-foreground">Tidak berubah</div>
            <div id="{{ $prefix }}_result_unchanged" class="text-lg font-semibold text-foreground">0</div>
        </div>
        <div class="rounded-lg border border-border p-2">
            <div class="text-xs text-muted-foreground">Dilewati</div>
            <div id="{{ $prefix }}_result_skipped" class="text-lg font-semibold text-foreground">0</div>
        </div>
        @if($showFailed)
            <div class="rounded-lg border border-border p-2">
                <div class="text-xs text-muted-foreground">Gagal</div>
                <div id="{{ $prefix }}_result_failed" class="text-lg font-semibold text-destructive">0</div>
            </div>
        @endif
    </div>

    <div id="{{ $prefix }}_result_warnings_wrap" class="mt-3 hidden rounded-lg border border-warning/30 bg-warning/10 p-3">
        <p class="text-sm font-medium text-foreground">Perlu perhatian</p>
        <ul id="{{ $prefix }}_result_warnings" class="mt-1 max-h-40 list-disc space-y-1 overflow-auto pl-4 text-xs text-muted-foreground"></ul>
    </div>

    <div class="modal-action">
        <button type="button" class="btn btn-primary" onclick="window.location.reload()">Muat ulang data</button>
        <button type="button" class="btn btn-ghost" onclick="closeSupplierModal('{{ $prefix }}')">Tutup</button>
    </div>
</div>

<div id="{{ $prefix }}_step_error" class="hidden">
    <div class="mt-2 rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive">
        <p id="{{ $prefix }}_error_text"></p>
    </div>
    <div class="modal-action">
        @if($prefix === 'sync')
            <button type="button" class="btn btn-primary" onclick="openSupplierSync()">Coba lagi</button>
        @else
            <button type="button" class="btn btn-primary" onclick="openSupplierModal('{{ $prefix }}')">Coba lagi</button>
        @endif
        <button type="button" class="btn btn-ghost" onclick="closeSupplierModal('{{ $prefix }}')">Tutup</button>
    </div>
</div>
