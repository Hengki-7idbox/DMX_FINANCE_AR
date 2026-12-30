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
    $firstChunk = array_slice($allItems, 0, min(9, $totalItems));
    $rest = array_slice($allItems, min(9, $totalItems));
    $pages = [];
    while (count($rest) > 10) {
        $pages[] = ['items' => array_slice($rest, 0, 10), 'final' => false];
        $rest = array_slice($rest, 10);
    }
    $pages[] = ['items' => $rest, 'final' => true];
    $totalPages = 1 + count($pages);
    $pageOffsets = [];
    $runningOffset = min(9, $totalItems);
    foreach ($pages as $offsetKey => $offsetPage) {
        $pageOffsets[$offsetKey] = $runningOffset;
        $runningOffset += count($offsetPage['items']);
    }

    $buyerTin = preg_replace('/\D+/', '', (string) $invoice->buyer_tin);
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
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $approved ? 'APPROVED' : 'MOCKUP' }} Faktur Pajak {{ $invoice->invoice_no }}</title>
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
        .page {
            position: relative;
            width: 595.28pt;
            min-height: 841.89pt;
            margin: 0 auto 14pt;
            padding: 24pt 30pt 16pt;
            background: #fff;
            box-shadow: 0 2pt 10pt rgba(0, 0, 0, .18);
            page-break-after: always;
        }
        .page:last-child { page-break-after: auto; margin-bottom: 0; }
        .wm {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            pointer-events: none;
            z-index: 0;
        }
        .wm span {
            font: bold 110pt/1 Arial, "Liberation Sans", sans-serif;
            color: rgba(255, 204, 0, .16);
            transform: rotate(-45deg);
            white-space: nowrap;
        }
        .page-content {
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: column;
            min-height: calc(841.89pt - 40pt);
            width: 100%;
        }
        .topbar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: flex-start;
            gap: 8pt;
            margin-bottom: 8pt;
            font-size: 8pt;
            line-height: 10.5pt;
            font-weight: bold;
            color: #333;
        }
        .topbar .right { text-align: right; }
        .title {
            margin: 0 0 10pt;
            text-align: center;
            font-size: 16pt;
            line-height: 19pt;
            font-weight: bold;
        }
        .seller-top {
            width: 58%;
            margin: 0 0 10pt auto;
            font-size: 9pt;
            line-height: 11.5pt;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        .seller-top div { margin: 0; }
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
        .page-footer {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 12pt;
            margin-top: auto;
            padding-top: 10pt;
            font-size: 6.5pt;
            line-height: 8pt;
            color: #333;
        }
        .page-footer .note { max-width: 78%; overflow-wrap: anywhere; }
        .page-footer .page-number { white-space: nowrap; text-align: right; }
        @media print {
            body { padding: 0; background: #fff; }
            .page { margin: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="page">
        <div class="wm"><span>{{ $watermark }}</span></div>
        <div class="page-content">
            <div class="topbar">
                <div>{{ $approved ? 'STATUS: APPROVED' : 'STATUS: MOCKUP / DRAFT' }}</div>
                <div class="right">Invoice: {{ $invoice->invoice_no }}</div>
            </div>

            <div class="title">Faktur Pajak</div>

            <div class="seller-top">
                <div><strong>Nama:</strong> {{ $invoice->seller_name }}</div>
                <div><strong>Alamat:</strong> {{ $invoice->seller_address }}@if($sellerNitku !== '') (NITKU: {{ $sellerNitku }})@endif</div>
            </div>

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

            <div class="page-footer">
                <div class="note">{{ $footerNote }}</div>
                <div class="page-number">Halaman 1 dari {{ $totalPages }}</div>
            </div>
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
            <div class="page-content">
                <div class="topbar">
                    <div>{{ $approved ? 'STATUS: APPROVED' : 'STATUS: MOCKUP / DRAFT' }}</div>
                    <div class="right">Invoice: {{ $invoice->invoice_no }}</div>
                </div>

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

                <div class="page-footer">
                    <div class="note">{{ $footerNote }}</div>
                    <div class="page-number">Halaman {{ $pageNo }} dari {{ $totalPages }}</div>
                </div>
            </div>
        </div>
    @endforeach
</body>
</html>
