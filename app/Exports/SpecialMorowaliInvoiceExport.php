<?php

namespace App\Exports;

use App\Models\SpecialMorowaliInvoice;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SpecialMorowaliInvoiceExport implements FromArray, WithColumnWidths, WithEvents, WithStyles
{
    private const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public function __construct(private readonly SpecialMorowaliInvoice $invoice)
    {
        $this->invoice->loadMissing('items');
    }

    public function array(): array
    {
        $invoice = $this->invoice;
        $date = $invoice->invoice_date;
        $dateLabel = $date
            ? $date->day . ' ' . (self::MONTHS[(int) $date->month] ?? $date->format('F')) . ' ' . $date->year
            : '';

        $rows = [
            ['INVOICE', '', '', '', '', ''],
            ['', '', '', '', '', ''],
            ['Penjual :', $invoice->seller_name, '', 'Nomor Invoice :', $invoice->invoice_no, ''],
            ['Alamat :', $invoice->seller_address, '', 'Tanggal :', $dateLabel, ''],
            ['', '', '', 'Nomor PO :', $invoice->po_number, ''],
            ['NPWP :', $this->formatTin($invoice->seller_tin), '', '', '', ''],
            ['', '', '', '', '', ''],
            ['Pembeli :', $invoice->buyer_name, '', '', '', ''],
            ['', '', '', '', '', ''],
            ['No', 'Nama Barang', 'Kuantiti', 'Satuan', 'Harga Satuan', 'Jumlah'],
        ];

        $no = 1;
        foreach ($invoice->items as $item) {
            $rows[] = [
                $no++,
                $item->item_name,
                (float) $item->qty,
                $item->unit_label ?: $item->unit_core_tax,
                (float) $item->unit_price,
                (float) $item->line_total,
            ];
        }

        $rows[] = ['Total', '', '', '', '', (float) $invoice->selling_total];
        $rows[] = ['PPN', '', '', '', '', (float) $invoice->vat];
        $rows[] = ['Total Akhir', '', '', '', '', (float) $invoice->grand_total];
        $rows[] = ['', '', '', '', '', ''];
        $rows[] = ['Nama Bank', '', ':', $invoice->bank_name, '', ''];
        $rows[] = ['Nama Rekening', '', ':', $invoice->bank_account_name, '', ''];
        $rows[] = ['No.Rekening', '', ':', $invoice->bank_account_no, '', ''];
        $rows[] = ['', '', '', '', '', ''];
        $rows[] = ['', '', '', $invoice->seller_name, '', ''];
        $rows[] = ['', '', '', '', '', ''];
        $rows[] = ['', '', '', '', '', ''];
        $rows[] = ['', '', '', '', '', ''];
        $rows[] = ['', '', '', $invoice->signer_name, '', ''];

        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 22,
            'B' => 46,
            'C' => 14,
            'D' => 22,
            'E' => 22,
            'F' => 20,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = 10 + $this->invoice->items->count() + 13;
        $thin = ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]];
        $headerRow = 10;
        $totalRow = 11 + $this->invoice->items->count();

        $sheet->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center'],
        ]);

        $sheet->getStyle("A{$headerRow}:F{$headerRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E7E6E6']],
            'borders' => $thin,
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
        ]);

        if ($this->invoice->items->isNotEmpty()) {
            $firstItem = $headerRow + 1;
            $lastItem = $headerRow + $this->invoice->items->count();
            $sheet->getStyle("A{$firstItem}:F{$lastItem}")->applyFromArray([
                'borders' => $thin,
                'alignment' => ['vertical' => 'center'],
            ]);
            $sheet->getStyle("C{$firstItem}:C{$lastItem}")->getNumberFormat()->setFormatCode('#,##0.##');
            $sheet->getStyle("E{$firstItem}:F{$lastItem}")->getNumberFormat()->setFormatCode('#,##0');
        }

        $sheet->getStyle("A{$totalRow}:F" . ($totalRow + 2))->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $sheet->getStyle("F{$totalRow}:F" . ($totalRow + 2))->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle('A1:F' . $lastRow)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = 10 + $this->invoice->items->count() + 13;

                $sheet->mergeCells('A1:F1');
                $sheet->mergeCells('B3:C3');
                $sheet->mergeCells('E3:F3');
                $sheet->mergeCells('B4:C4');
                $sheet->mergeCells('E4:F4');
                $sheet->mergeCells('E5:F5');
                $sheet->mergeCells('B6:C6');
                $sheet->mergeCells('B8:F8');
                $sheet->mergeCells("D{$lastRow}:F{$lastRow}");
                $sheet->getStyle('B4')->getAlignment()->setWrapText(true);
                $sheet->getStyle("D{$lastRow}:F{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('A1:F' . $lastRow)->getFont()->setName('Calibri');
            },
        ];
    }

    private function formatTin(?string $tin): string
    {
        $digits = preg_replace('/\D+/', '', (string) $tin);
        if (strlen($digits) === 16) {
            return substr($digits, 0, 4) . ' ' . substr($digits, 4, 4) . ' ' . substr($digits, 8, 4) . ' ' . substr($digits, 12, 4);
        }

        return (string) $tin;
    }
}
