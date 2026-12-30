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
    while (count($rest) > 9) {
        $pages[] = ['items' => array_slice($rest, 0, 14), 'final' => false];
        $rest = array_slice($rest, 14);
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
    $footerNote = $approved
        ? 'APPROVED internal. Belum diupload ke Coretax dan bukan Faktur Pajak yang sah.'
        : 'MOCKUP untuk persetujuan pembeli. Belum diupload ke Coretax dan bukan Faktur Pajak yang sah.';
    $itemRow = function ($item, int $no) use ($fmt, $fmtQty) {
        $unit = trim((string) ($item->unit_label ?: $item->unit_core_tax));
        return '<tr class="item">'
            . '<td class="c">' . $no . '</td>'
            . '<td class="c">' . e($item->item_code ?: '000000') . '</td>'
            . '<td>' . e($item->item_name)
            . '<br>Rp ' . $fmt($item->unit_price) . ' x ' . $fmtQty($item->qty) . ' ' . e($unit)
            . '<br>Potongan Harga = Rp ' . $fmt($item->discount)
            . '<br>PPnBM (' . $fmt($item->ppnbm_rate) . '%) = Rp ' . $fmt($item->ppnbm) . '</td>'
            . '<td class="r">' . $fmt($item->line_total) . '</td>'
            . '</tr>';
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $approved ? 'APPROVED' : 'MOCKUP' }} Faktur Pajak {{ $invoice->invoice_no }}</title>
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font: 10pt/12.2pt Arial, "Liberation Sans", Helvetica, sans-serif; color: #000; background: #777; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .page { position: relative; width: 595.28pt; height: 841.89pt; margin: 12pt auto; background: #fff; overflow: hidden; page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .a { position: absolute; white-space: nowrap; }
        .frame { position: absolute; left: 28.3pt; width: 550pt; border: .75pt solid #000; }
        table { position: absolute; left: 34.4pt; width: 538.6pt; border-collapse: collapse; table-layout: fixed; }
        td { border: .75pt solid #000; padding: 0 8pt; vertical-align: middle; overflow: hidden; }
        .item { height: 48.85pt; }
        .item td:nth-child(3) { line-height: 12.1pt; }
        .tot { height: 26.35pt; }
        .c { text-align: center; padding: 0; }
        .r { text-align: right; }
        .small { font-size: 8pt; line-height: 9.2pt; }
        .tiny { font-size: 6pt; line-height: 7.35pt; }
        .sheet { position: absolute; left: 26pt; top: 0; width: 609.45pt; height: 935.43pt; zoom: .9; }
        .wm { position: absolute; left: 0; top: 50%; width: 100%; text-align: center; font: bold 110pt/1 Arial, "Liberation Sans", sans-serif; color: rgba(255, 204, 0, .14); transform: translateY(-50%) rotate(-45deg); pointer-events: none; z-index: 9; }
        .top-note { position: absolute; left: 0; width: 100%; top: 80pt; text-align: center; font-size: 8pt; font-weight: bold; color: #555; z-index: 5; }
        @media print { body { background: #fff; } .page { margin: 0; } .top-note { display: none; } }
    </style>
</head>
<body>
    @php $pageNo = 1; @endphp
    <div class="page">
        <div class="wm">{{ $watermark }}</div>
        <div class="top-note">
            {{ $approved ? 'STATUS: APPROVED' : 'STATUS: MOCKUP / DRAFT' }}
            &nbsp;—&nbsp; {{ $invoice->invoice_no }}
            &nbsp;—&nbsp; Halaman 1 dari {{ $totalPages }}
        </div>
        <div class="sheet">
            <div class="frame" style="top:68.7pt;height:811.6pt;border-bottom:0"></div>
            <div class="a" style="left:0;width:100%;top:83pt;text-align:center;font:bold 16pt/18pt Arial,'Liberation Sans',sans-serif">Faktur Pajak</div>
            <div class="a" style="left:332pt;top:111.5pt;width:215pt;white-space:normal;font-size:9pt;line-height:10.5pt">
                Nama: {{ $invoice->seller_name }}<br>
                Alamat: {{ $invoice->seller_address }}@if($sellerNitku !== '') #{{ $sellerNitku }}@endif
            </div>
            <table style="top:147pt">
                <colgroup>
                    <col style="width:39.7pt">
                    <col style="width:56.7pt">
                    <col style="width:294.8pt">
                    <col style="width:147.4pt">
                </colgroup>
                <tr style="height:26.4pt"><td colspan="4">Kode dan Nomor Seri Faktur Pajak: (terbit setelah upload Coretax)</td></tr>
                <tr style="height:26.3pt"><td colspan="4">Pengusaha Kena Pajak:</td></tr>
                <tr style="height:60.2pt">
                    <td colspan="4">
                        Nama : {{ $invoice->seller_name }}<br>
                        Alamat : {{ $invoice->seller_address }}<br>
                        NPWP : {{ $invoice->seller_tin }}
                    </td>
                </tr>
                <tr style="height:26.4pt"><td colspan="4">Pembeli Barang Kena Pajak/Penerima Jasa Kena Pajak:</td></tr>
                <tr style="height:108.2pt">
                    <td colspan="4">
                        Nama : {{ $invoice->buyer_name }}<br>
                        Alamat : {{ $invoice->buyer_address }}<br>
                        @if($buyerNitku !== ''){{ $buyerNitku }}<br>@endif
                        NPWP : {{ $isKtp ? '-' : ($invoice->buyer_tin ?: '-') }}<br>
                        NIK : {{ $isKtp ? ($invoice->buyer_tin ?: '-') : '-' }}<br>
                        Nomor Paspor : -<br>
                        Identitas Lain : -<br>
                        Email: {{ $invoice->buyer_email ?: '-' }}
                    </td>
                </tr>
                <tr style="height:46.2pt">
                    <td class="c">No.</td>
                    <td class="c">Kode<br>Barang/<br>Jasa</td>
                    <td>Nama Barang Kena Pajak / Jasa Kena Pajak</td>
                    <td class="c">Harga Jual / Penggantian /<br>Uang Muka / Termin<br>(Rp)</td>
                </tr>
                @foreach($firstChunk as $index => $item)
                    {!! $itemRow($item, $index + 1) !!}
                @endforeach
            </table>
        </div>
    </div>

    @foreach($pages as $pageKey => $page)
        @php
            $pageNo++;
            $pageItems = $page['items'];
            $n = count($pageItems);
            $tableTop = 56.7;
            $tableBottom = $tableTop + ($n * 48.85) + ($page['final'] ? 6 * 26.35 : 0);
            $frameHeight = $page['final'] ? ($n * 48.85 + 346.75) : ($n * 48.85 + 12);
            $itemOffset = $pageOffsets[$pageKey] ?? 9;
        @endphp
        <div class="page">
            <div class="wm">{{ $watermark }}</div>
            <div class="sheet">
                <div class="frame" style="top:{{ $tableTop }}pt;height:{{ $frameHeight }}pt;border-top:0"></div>
                <table style="top:{{ $tableTop }}pt">
                    <colgroup>
                        <col style="width:39.7pt">
                        <col style="width:56.7pt">
                        <col style="width:294.8pt">
                        <col style="width:147.4pt">
                    </colgroup>
                    @foreach($pageItems as $idx => $item)
                        {!! $itemRow($item, $itemOffset + $idx + 1) !!}
                    @endforeach

                    @if($page['final'])
                        <tr class="tot"><td colspan="3">Harga Jual / Penggantian / Uang Muka / Termin</td><td class="r">{{ $fmt($invoice->selling_total) }}</td></tr>
                        <tr class="tot"><td colspan="3">Dikurangi Potongan Harga</td><td class="r">{{ $fmt($invoice->discount_total) }}</td></tr>
                        <tr class="tot"><td colspan="3">Dikurangi Uang Muka yang telah diterima</td><td class="r">{{ (float) $invoice->down_payment > 0 ? $fmt($invoice->down_payment) : '' }}</td></tr>
                        <tr class="tot"><td colspan="3">Dasar Pengenaan Pajak</td><td class="r">{{ $fmt($invoice->dpp) }}</td></tr>
                        <tr class="tot"><td colspan="3">Jumlah PPN (Pajak Pertambahan Nilai)</td><td class="r">{{ $fmt($invoice->vat) }}</td></tr>
                        <tr class="tot"><td colspan="3">Jumlah PPnBM (Pajak Penjualan atas Barang Mewah)</td><td class="r">{{ $fmt($invoice->ppnbm) }}</td></tr>
                    @endif
                </table>

                @if($page['final'])
                    @php
                        $facilityTop = $tableBottom + 29.65;
                        $dateTop = $tableBottom + 30.35;
                        $signerTop = $tableBottom + 118.35;
                        $refTop = $tableBottom + 143.35;
                        $footerTop = $tableBottom + 159.35;
                    @endphp
                    <div class="a" style="left:141.7pt;top:{{ $facilityTop }}pt;width:125.6pt;height:48.1pt;border:.75pt solid #000"></div>
                    @if(trim((string) $invoice->facility_note) !== '')
                        <div class="a" style="left:148pt;top:{{ $facilityTop + 7.7 }}pt;width:112pt;white-space:normal;font-size:9pt;line-height:12pt">{{ $invoice->facility_note }}</div>
                    @endif
                    <div class="a" style="left:148pt;top:{{ $facilityTop + 51.7 }}pt;font-size:9pt">-</div>
                    <div class="a" style="left:352pt;top:{{ $dateTop }}pt;width:210pt;white-space:normal">{{ $invoice->signer_city }}, {{ $day }} {{ $monthName }}<br>{{ $year }}</div>
                    <div class="a" style="left:352pt;top:{{ $signerTop }}pt">{{ $invoice->signer_name }}</div>
                    <div class="a tiny" style="left:63pt;top:{{ $refTop }}pt">(Referensi: {{ $invoice->invoice_no }}@if($invoice->po_number) ({{ $invoice->po_number }})@endif)</div>
                    <div class="a tiny" style="left:34pt;top:{{ $footerTop }}pt">{{ $footerNote }}</div>
                    <div class="a tiny" style="left:536pt;top:{{ $footerTop }}pt">{{ $pageNo }} dari {{ $totalPages }}</div>
                @else
                    <div class="a tiny" style="left:34pt;top:800pt">{{ $footerNote }}</div>
                    <div class="a tiny" style="left:536pt;top:800pt">{{ $pageNo }} dari {{ $totalPages }}</div>
                @endif
            </div>
        </div>
    @endforeach
</body>
</html>
