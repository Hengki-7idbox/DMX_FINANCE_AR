@php
    $approved = $invoice->isApproved();
    $watermark = $approved ? 'APPROVED' : 'MOCKUP';
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $dateText = '';
    if ($invoice->invoice_date) {
        $dateText = $invoice->invoice_date->day . ' '
            . ($months[(int) $invoice->invoice_date->month] ?? $invoice->invoice_date->format('F')) . ' '
            . $invoice->invoice_date->year;
    }
    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
    $fmtQty = fn ($v) => number_format((float) $v, 2, ',', '.');
    $sellerTinDigits = preg_replace('/\D+/', '', (string) $invoice->seller_tin);
    $buyerTinDigits = preg_replace('/\D+/', '', (string) $invoice->buyer_tin);
    $buyerNitku = trim((string) $invoice->buyer_nitku);
    $sellerNitku = trim((string) $invoice->seller_nitku) ?: ($sellerTinDigits !== '' ? $sellerTinDigits . '000000' : '');
    $facilityNote = trim((string) $invoice->facility_note);
    $note = $approved
        ? 'APPROVED internal. Belum diupload ke Coretax dan bukan Faktur Pajak yang sah.'
        : 'MOCKUP untuk persetujuan pembeli. Belum diupload ke Coretax dan bukan Faktur Pajak yang sah.';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Faktur Pajak {{ $invoice->invoice_no }}</title>
    <style>
        @page { margin: 34pt 34pt 42pt 34pt; }
        * { box-sizing: border-box; }
        body {
            font-family: Arial, "Liberation Sans", Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 12.4pt;
            color: #000;
            margin: 0;
        }
        .watermark {
            position: fixed;
            top: 330pt;
            left: -40pt;
            width: 680pt;
            text-align: center;
            font-size: 96pt;
            font-weight: bold;
            color: rgba(255, 204, 0, 0.16);
            transform: rotate(-45deg);
            z-index: 0;
        }
        .page-footer {
            position: fixed;
            left: 0;
            right: 0;
            bottom: -28pt;
            font-size: 6pt;
            line-height: 7.4pt;
            color: #333;
        }
        .content { position: relative; z-index: 1; }
        .title {
            text-align: center;
            font-size: 16pt;
            font-weight: bold;
            line-height: 18pt;
            margin-bottom: 8pt;
        }
        .seller-top {
            text-align: right;
            font-size: 9pt;
            line-height: 11pt;
            margin-bottom: 6pt;
        }
        table.box { width: 100%; border-collapse: collapse; }
        table.box td {
            border: 0.75pt solid #000;
            padding: 4pt 7pt;
            vertical-align: top;
            font-size: 9.5pt;
            line-height: 12pt;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        table.items {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: -0.75pt;
        }
        table.items th, table.items td {
            border: 0.75pt solid #000;
            padding: 4pt 7pt;
            vertical-align: top;
            font-size: 9pt;
            line-height: 11.4pt;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        table.items th {
            text-align: center;
            vertical-align: middle;
            font-weight: normal;
            height: 32pt;
        }
        table.items td.c { text-align: center; }
        table.items td.r { text-align: right; }
        table.items tr { page-break-inside: avoid; }
        .item-name { font-size: 9.5pt; }
        .item-detail { font-size: 8.4pt; line-height: 10.6pt; color: #111; }
        table.totals {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid;
        }
        table.totals td {
            border: 0.75pt solid #000;
            padding: 4pt 7pt;
            font-size: 9pt;
            height: 24pt;
            vertical-align: middle;
        }
        table.totals td.r { text-align: right; }
        .signature-wrap {
            width: 100%;
            margin-top: 14pt;
            page-break-inside: avoid;
        }
        .signature-wrap td { vertical-align: top; font-size: 9pt; }
        .facility-box {
            width: 190pt;
            border: 0.75pt solid #000;
            padding: 6pt 7pt;
            font-size: 8.6pt;
            line-height: 10.8pt;
            min-height: 52pt;
        }
        .signature-right { text-align: left; padding-left: 12pt; }
        .signature-space { height: 54pt; }
        .reference {
            margin-top: 8pt;
            font-size: 6.5pt;
            color: #333;
        }
        .muted { color: #444; }
    </style>
</head>
<body>
    <div class="watermark">{{ $watermark }}</div>
    <div class="page-footer">
        (Referensi: {{ $invoice->invoice_no }}@if($invoice->po_number) ({{ $invoice->po_number }})@endif) &nbsp;&nbsp; {{ $note }}
    </div>

    <div class="content">
        <div class="title">Faktur Pajak</div>

        <div class="seller-top">
            @if($approved)
                <div><strong>STATUS: APPROVED</strong></div>
            @else
                <div><strong>STATUS: MOCKUP / DRAFT</strong></div>
            @endif
        </div>

        <table class="box">
            <tr>
                <td>Kode dan Nomor Seri Faktur Pajak: <strong>{{ $invoice->maskedTaxInvoiceNumber() }}</strong></td>
            </tr>
            <tr>
                <td>Pengusaha Kena Pajak:</td>
            </tr>
            <tr>
                <td>
                    Nama : {{ $invoice->seller_name }}<br>
                    Alamat : {{ $invoice->seller_address }}<br>
                    NPWP : {{ $invoice->seller_tin }}@if($sellerNitku !== '') (NITKU: {{ $sellerNitku }})@endif
                </td>
            </tr>
            <tr>
                <td>Pembeli Barang Kena Pajak/Penerima Jasa Kena Pajak:</td>
            </tr>
            <tr>
                <td>
                    Nama : {{ $invoice->buyer_name }}<br>
                    Alamat : {{ $invoice->buyer_address }}<br>
                    @if($buyerNitku !== ''){{ $buyerNitku }}<br>@endif
                    NPWP : {{ $invoice->buyer_id_type === 'National ID' ? '-' : ($invoice->buyer_tin ?: '-') }}<br>
                    NIK : {{ $invoice->buyer_id_type === 'National ID' ? ($invoice->buyer_tin ?: '-') : '-' }}<br>
                    Nomor Paspor : -<br>
                    Identitas Lain : -<br>
                    Email : {{ $invoice->buyer_email ?: '-' }}
                </td>
            </tr>
        </table>

        <table class="items">
            <colgroup>
                <col style="width: 8%;">
                <col style="width: 11%;">
                <col style="width: 54%;">
                <col style="width: 27%;">
            </colgroup>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Kode<br>Barang/Jasa</th>
                    <th style="text-align: left;">Nama Barang Kena Pajak / Jasa Kena Pajak</th>
                    <th>Harga Jual / Penggantian /<br>Uang Muka / Termin<br>(Rp)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($invoice->items as $index => $item)
                    <tr>
                        <td class="c">{{ $index + 1 }}</td>
                        <td class="c">{{ $item->item_code ?: '000000' }}</td>
                        <td>
                            <div class="item-name">{{ $item->item_name }}</div>
                            <div class="item-detail">
                                Rp {{ $fmt($item->unit_price) }} x {{ $fmtQty($item->qty) }} {{ $item->unit_label ?: ($item->unit_core_tax ?: '') }}<br>
                                Potongan Harga = Rp {{ $fmt($item->discount) }}<br>
                                PPnBM ({{ $fmt($item->ppnbm_rate) }}%) = Rp {{ $fmt($item->ppnbm) }}
                            </div>
                        </td>
                        <td class="r">{{ $fmt($item->line_total) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="c muted">Belum ada item.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Harga Jual / Penggantian / Uang Muka / Termin</td>
                    <td class="r">{{ $fmt($invoice->selling_total) }}</td>
                </tr>
                <tr>
                    <td colspan="3">Dikurangi Potongan Harga</td>
                    <td class="r">{{ $fmt($invoice->discount_total) }}</td>
                </tr>
                <tr>
                    <td colspan="3">Dikurangi Uang Muka yang telah diterima</td>
                    <td class="r">{{ (float) $invoice->down_payment > 0 ? $fmt($invoice->down_payment) : '' }}</td>
                </tr>
                <tr>
                    <td colspan="3">Dasar Pengenaan Pajak</td>
                    <td class="r">{{ $fmt($invoice->dpp) }}</td>
                </tr>
                <tr>
                    <td colspan="3">Jumlah PPN (Pajak Pertambahan Nilai)</td>
                    <td class="r">{{ $fmt($invoice->vat) }}</td>
                </tr>
                <tr>
                    <td colspan="3">Jumlah PPnBM (Pajak Penjualan atas Barang Mewah)</td>
                    <td class="r">{{ $fmt($invoice->ppnbm) }}</td>
                </tr>
            </tfoot>
        </table>

        <table class="signature-wrap">
            <tr>
                <td style="width: 50%;">
                    <div class="facility-box">
                        @if($facilityNote !== '')
                            {{ $facilityNote }}
                        @endif
                    </div>
                    <div style="padding: 5pt 0 0 6pt;">-</div>
                </td>
                <td style="width: 50%;" class="signature-right">
                    <div>{{ $invoice->signer_city }}, {{ $dateText }}</div>
                    <div class="signature-space"></div>
                    <div>{{ $invoice->signer_name }}</div>
                </td>
            </tr>
        </table>

        <div class="reference">
            (Referensi: {{ $invoice->invoice_no }}@if($invoice->po_number) ({{ $invoice->po_number }})@endif)
            @if($invoice->trx_code === '08')
                &nbsp;|&nbsp; Kode Transaksi: 08 (Dibebaskan)
            @else
                &nbsp;|&nbsp; Kode Transaksi: {{ $invoice->trx_code }}
            @endif
            &nbsp;|&nbsp; Kode Status: {{ $invoice->tax_status_code ?: '00' }}
        </div>
    </div>
</body>
</html>
