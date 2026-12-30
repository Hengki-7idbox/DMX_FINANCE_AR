@php
    $approved = $invoice->isApproved();
    $watermark = $approved ? 'APPROVED' : 'MOCKUP';
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $date = $invoice->invoice_date;
    $day = $date?->day;
    $monthName = $date ? ($months[(int) $date->month] ?? $date->format('F')) : '';
    $year = $date?->year;
    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
    $fmtQty = fn ($v) => number_format((float) $v, 2, ',', '.');

    $allItems = $invoice->items->values()->all();
    $totalItems = count($allItems);
    $firstCapacity = 6;
    $middleCapacity = 11;
    $finalCapacity = 8;
    $firstChunk = array_slice($allItems, 0, min($firstCapacity, $totalItems));
    $rest = array_slice($allItems, min($firstCapacity, $totalItems));
    $pages = [];
    while (count($rest) > $finalCapacity) {
        $take = min($middleCapacity, count($rest) - $finalCapacity);
        if ($take <= 0) {
            break;
        }
        $pages[] = ['items' => array_slice($rest, 0, $take), 'final' => false];
        $rest = array_slice($rest, $take);
    }
    $pages[] = ['items' => $rest, 'final' => true];
    $totalPages = 1 + count($pages);
    $pageOffsets = [];
    $runningOffset = min($firstCapacity, $totalItems);
    foreach ($pages as $offsetKey => $offsetPage) {
        $pageOffsets[$offsetKey] = $runningOffset;
        $runningOffset += count($offsetPage['items']);
    }

    $sellerTin = preg_replace('/\D+/', '', (string) $invoice->seller_tin);
    $buyerNitku = trim((string) $invoice->buyer_nitku);
    $sellerNitku = trim((string) $invoice->seller_nitku) ?: ($sellerTin !== '' ? $sellerTin . '000000' : '');
    $isKtp = $invoice->buyer_id_type === 'National ID';
    $maskedNsfp = $invoice->maskedTaxInvoiceNumber();
    $footerNote = $approved
        ? 'APPROVED internal. Belum diupload ke Coretax dan bukan Faktur Pajak yang sah.'
        : 'MOCKUP untuk persetujuan pembeli. Belum diupload ke Coretax dan bukan Faktur Pajak yang sah.';
    $itemRow = function ($item, int $no) use ($fmt, $fmtQty) {
        $unit = trim((string) ($item->unit_label ?: $item->unit_core_tax));
        return '<tr class="item-row">'
            . '<td class="c">' . $no . '</td>'
            . '<td class="c">' . e($item->item_code ?: '000000') . '</td>'
            . '<td><div class="item-name">' . e($item->item_name) . '</div>'
            . '<div class="item-detail">Rp ' . $fmt($item->unit_price) . ' x ' . $fmtQty($item->qty) . ' ' . e($unit) . '<br>'
            . 'Potongan Harga = Rp ' . $fmt($item->discount) . '<br>'
            . 'PPnBM (' . $fmt($item->ppnbm_rate) . '%) = Rp ' . $fmt($item->ppnbm) . '</div></td>'
            . '<td class="r">' . $fmt($item->line_total) . '</td>'
            . '</tr>';
    };
@endphp
<style>
    @page { size: A4 portrait; margin: 0; }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        padding: 12pt 0;
        background: #e5e7eb;
        color: #000;
        font: 10pt/1.35 Arial, "Liberation Sans", Helvetica, sans-serif;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    body.pdf { padding: 0; background: #fff; }
    .page {
        position: relative;
        width: 595.28pt;
        min-height: 841.89pt;
        margin: 0 auto 14pt;
        padding: 24pt 30pt 20pt;
        background: #fff;
        box-shadow: 0 2pt 10pt rgba(0, 0, 0, .18);
        page-break-after: always;
    }
    body.pdf .page { width: auto; min-height: 0; margin: 0; box-shadow: none; }
    .page:last-child { page-break-after: auto; }
    .wm {
        position: absolute;
        top: 320pt;
        left: -35pt;
        width: 665pt;
        text-align: center;
        pointer-events: none;
        z-index: 0;
    }
    .wm span {
        font: bold 110pt/1 Arial, "Liberation Sans", sans-serif;
        color: rgba(255, 204, 0, .16);
        transform: rotate(-45deg);
        white-space: nowrap;
    }
    .page-inner { position: relative; z-index: 1; width: 100%; }
    .topbar { width: 100%; border-collapse: collapse; margin-bottom: 8pt; }
    .topbar td {
        border: 0;
        padding: 0;
        vertical-align: top;
        font-size: 8pt;
        line-height: 10.5pt;
        font-weight: bold;
        color: #333;
    }
    .topbar td.right { text-align: right; }
    .title {
        margin: 0 0 10pt;
        text-align: center;
        font-size: 16pt;
        line-height: 19pt;
        font-weight: bold;
    }
    .seller-wrap { width: 100%; border-collapse: collapse; margin-bottom: 10pt; }
    .seller-wrap td {
        border: 0;
        padding: 0;
        vertical-align: top;
        font-size: 9pt;
        line-height: 11.5pt;
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    .seller-wrap td.spacer { width: 42%; }
    .seller-wrap td.info { width: 58%; }
    table.doc-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
    }
    .doc-table td {
        border: .75pt solid #000;
        padding: 4pt 6pt;
        vertical-align: top;
        font-size: 9.5pt;
        line-height: 12pt;
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    .doc-table tr.section-row td { padding: 5pt 6pt; vertical-align: middle; }
    .doc-table tr.header-row td {
        padding: 5pt 4pt;
        text-align: center;
        vertical-align: middle;
        line-height: 11.5pt;
    }
    .doc-table td.c { text-align: center; padding: 4pt 2pt; vertical-align: middle; }
    .doc-table td.r { text-align: right; white-space: nowrap; }
    .doc-table tr.total-row td { vertical-align: middle; padding: 5pt 6pt; }
    .item-name { font-size: 9.5pt; line-height: 12pt; }
    .item-detail { margin-top: 2pt; font-size: 8.4pt; line-height: 10.8pt; color: #111; }
    .nsfp { font-weight: bold; letter-spacing: .5pt; }
    .signature-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 12pt;
        page-break-inside: avoid;
    }
    .signature-table td {
        border: 0;
        padding: 0;
        vertical-align: top;
        font-size: 9pt;
        line-height: 11.5pt;
    }
    .facility-box {
        width: 155pt;
        min-height: 48pt;
        border: .75pt solid #000;
        padding: 6pt 7pt;
        font-size: 8.6pt;
        line-height: 11pt;
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    .signature-right { width: 45%; padding-left: 18pt; overflow-wrap: anywhere; }
    .signature-space { height: 50pt; }
    .reference {
        margin-top: 8pt;
        font-size: 6.5pt;
        line-height: 8pt;
        color: #222;
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    .footer-table { width: 100%; border-collapse: collapse; margin-top: 12pt; }
    .footer-table td {
        border: 0;
        padding: 0;
        vertical-align: bottom;
        font-size: 6.5pt;
        line-height: 8pt;
        color: #333;
    }
    .footer-table td.note { overflow-wrap: anywhere; word-break: break-word; }
    .footer-table td.right { width: 22%; text-align: right; white-space: nowrap; }
    @media print {
        body { padding: 0; background: #fff; }
        .page { margin: 0; box-shadow: none; }
    }
</style>

<div class="page">
    <div class="wm"><span>{{ $watermark }}</span></div>
    <div class="page-inner">
        <table class="topbar">
            <tr>
                <td>{{ $approved ? 'STATUS: APPROVED' : 'STATUS: MOCKUP / DRAFT' }}</td>
                <td class="right">Invoice: {{ $invoice->invoice_no }}</td>
            </tr>
        </table>

        <div class="title">Faktur Pajak</div>

        <table class="seller-wrap">
            <tr>
                <td class="spacer"></td>
                <td class="info">
                    <div><strong>Nama:</strong> {{ $invoice->seller_name }}</div>
                    <div><strong>Alamat:</strong> {{ $invoice->seller_address }}@if($sellerNitku !== '') (NITKU: {{ $sellerNitku }})@endif</div>
                </td>
            </tr>
        </table>

        <table class="doc-table">
            <colgroup>
                <col style="width: 42pt">
                <col style="width: 58pt">
                <col style="width: 285pt">
                <col style="width: 150pt">
            </colgroup>
            <tr class="section-row">
                <td colspan="4">Kode dan Nomor Seri Faktur Pajak: <span class="nsfp">{{ $maskedNsfp }}</span></td>
            </tr>
            <tr class="section-row">
                <td colspan="4">Pengusaha Kena Pajak:</td>
            </tr>
            <tr>
                <td colspan="4">
                    Nama : {{ $invoice->seller_name }}<br>
                    Alamat : {{ $invoice->seller_address }}<br>
                    NPWP : {{ $invoice->seller_tin }}
                </td>
            </tr>
            <tr class="section-row">
                <td colspan="4">Pembeli Barang Kena Pajak/Penerima Jasa Kena Pajak:</td>
            </tr>
            <tr>
                <td colspan="4">
                    Nama : {{ $invoice->buyer_name }}<br>
                    Alamat : {{ $invoice->buyer_address }}<br>
                    @if($buyerNitku !== '')NITKU : {{ $buyerNitku }}<br>@endif
                    NPWP : {{ $isKtp ? '-' : ($invoice->buyer_tin ?: '-') }}<br>
                    NIK : {{ $isKtp ? ($invoice->buyer_tin ?: '-') : '-' }}<br>
                    Nomor Paspor : -<br>
                    Identitas Lain : -<br>
                    Email : {{ $invoice->buyer_email ?: '-' }}
                </td>
            </tr>
            <tr class="header-row">
                <td>No.</td>
                <td>Kode<br>Barang/<br>Jasa</td>
                <td>Nama Barang Kena Pajak / Jasa Kena Pajak</td>
                <td>Harga Jual / Penggantian /<br>Uang Muka / Termin<br>(Rp)</td>
            </tr>
            @foreach($firstChunk as $index => $item)
                {!! $itemRow($item, $index + 1) !!}
            @endforeach
        </table>

        <table class="footer-table">
            <tr>
                <td class="note">{{ $footerNote }}</td>
                <td class="right">Halaman 1 dari {{ $totalPages }}</td>
            </tr>
        </table>
    </div>
</div>

@foreach($pages as $pageKey => $page)
    @php
        $pageNo = $pageKey + 2;
        $pageItems = $page['items'];
        $itemOffset = $pageOffsets[$pageKey] ?? 9;
    @endphp
    <div class="page">
        <div class="wm"><span>{{ $watermark }}</span></div>
        <div class="page-inner">
            <table class="topbar">
                <tr>
                    <td>{{ $approved ? 'STATUS: APPROVED' : 'STATUS: MOCKUP / DRAFT' }}</td>
                    <td class="right">Invoice: {{ $invoice->invoice_no }}</td>
                </tr>
            </table>

            <table class="doc-table">
                <colgroup>
                    <col style="width: 42pt">
                    <col style="width: 58pt">
                    <col style="width: 285pt">
                    <col style="width: 150pt">
                </colgroup>
                @if($pageItems !== [])
                    <tr class="header-row">
                        <td>No.</td>
                        <td>Kode<br>Barang/<br>Jasa</td>
                        <td>Nama Barang Kena Pajak / Jasa Kena Pajak</td>
                        <td>Harga Jual / Penggantian /<br>Uang Muka / Termin<br>(Rp)</td>
                    </tr>
                @endif
                @foreach($pageItems as $idx => $item)
                    {!! $itemRow($item, $itemOffset + $idx + 1) !!}
                @endforeach

                @if($page['final'])
                    <tr class="total-row"><td colspan="3">Harga Jual / Penggantian / Uang Muka / Termin</td><td class="r">{{ $fmt($invoice->selling_total) }}</td></tr>
                    <tr class="total-row"><td colspan="3">Dikurangi Potongan Harga</td><td class="r">{{ $fmt($invoice->discount_total) }}</td></tr>
                    <tr class="total-row"><td colspan="3">Dikurangi Uang Muka yang telah diterima</td><td class="r">{{ (float) $invoice->down_payment > 0 ? $fmt($invoice->down_payment) : '' }}</td></tr>
                    <tr class="total-row"><td colspan="3">Dasar Pengenaan Pajak</td><td class="r">{{ $fmt($invoice->dpp) }}</td></tr>
                    <tr class="total-row"><td colspan="3">Jumlah PPN (Pajak Pertambahan Nilai)</td><td class="r">{{ $fmt($invoice->vat) }}</td></tr>
                    <tr class="total-row"><td colspan="3">Jumlah PPnBM (Pajak Penjualan atas Barang Mewah)</td><td class="r">{{ $fmt($invoice->ppnbm) }}</td></tr>
                @endif
            </table>

            @if($page['final'])
                <table class="signature-table">
                    <tr>
                        <td>
                            <div class="facility-box">
                                @if(trim((string) $invoice->facility_note) !== '')
                                    {{ $invoice->facility_note }}
                                @endif
                            </div>
                            <div style="padding: 5pt 0 0 6pt;">-</div>
                        </td>
                        <td class="signature-right">
                            <div>{{ $invoice->signer_city }}, {{ $day }} {{ $monthName }} {{ $year }}</div>
                            <div class="signature-space"></div>
                            <div>{{ $invoice->signer_name }}</div>
                        </td>
                    </tr>
                </table>

                <div class="reference">
                    (Referensi: {{ $invoice->invoice_no }}@if($invoice->po_number) ({{ $invoice->po_number }})@endif)
                    &nbsp;|&nbsp; Kode Transaksi: {{ $invoice->trx_code }}@if($invoice->trx_code === '08') (Dibebaskan)@endif
                    &nbsp;|&nbsp; Kode Status: {{ $invoice->tax_status_code ?: '00' }}
                </div>
            @endif

            <table class="footer-table">
                <tr>
                    <td class="note">{{ $footerNote }}</td>
                    <td class="right">Halaman {{ $pageNo }} dari {{ $totalPages }}</td>
                </tr>
            </table>
        </div>
    </div>
@endforeach
