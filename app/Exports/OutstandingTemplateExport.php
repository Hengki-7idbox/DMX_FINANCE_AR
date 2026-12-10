<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template import Outstanding Invoices.
 *
 * Header mengikuti report Accurate ("Outstanding Invoices") dan dibaca oleh
 * OutstandingInvoicesImport berdasarkan nama kolom, bukan posisi.
 *
 * Isi hanya 2 baris contoh (tanpa data asli) — hapus keduanya sebelum import.
 */
class OutstandingTemplateExport implements FromArray, WithHeadings, WithStyles
{
    public function headings(): array
    {
        return [
            'Customer No.', 'Customer Name', 'Customer Suspended', 'Terms Net Days',
            'Invoice No.', 'Invoice Date', 'Due Date', 'Invoice Amount',
            'Prime Owing', 'Tax Owing', 'Age fr Due',
        ];
    }

    public function array(): array
    {
        return [
            [
                'CONTOH-001', 'PT CONTOH SATU', 'Active', '30', 'DMXS26010001',
                '01 Jan 2026', '31 Jan 2026', '3000000,00', '2400000,00', '0,00', '30 Day',
            ],
            [
                'CONTOH-002', 'PT CONTOH DUA', 'Active', '30', 'DMXS26010002',
                '02 Jan 2026', '01 Feb 2026', '600000,00', '600000,00', '0,00', '28 Day',
            ],
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:K1')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '999999']]],
        ]);

        foreach (range('A', 'K') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return [];
    }
}
