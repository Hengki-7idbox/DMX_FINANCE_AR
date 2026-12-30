<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\SpecialMorowaliInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SpecialMorowaliInvoiceService
{
    public const DEFAULT_SELLER_NAME = 'PT. DMX TRADING INDONESIA';
    public const DEFAULT_SELLER_ADDRESS = 'JL. AGUNG BARAT 1 BLOK A3 NO.18 -19, SUNTER AGUNG, JAKARTA UTARA';
    public const DEFAULT_FACILITY_NOTE = 'PPN Dibebaskan berdasarkan PP Nomor 49 Tahun 2022';
    public const DEFAULT_SIGNER = 'YANG XIAO QIANG';
    public const DEFAULT_BANK_NAME = 'BCA KCP PLUIT RAYA';
    public const DEFAULT_BANK_ACCOUNT_NAME = 'PT DMX TRADING INDONESIA';
    public const DEFAULT_BANK_ACCOUNT_NO = '3863015738';

    /**
     * @return array<string,mixed>
     */
    public function defaults(): array
    {
        $sellerTinRaw = preg_replace('/\D+/', '', (string) Setting::get('seller_tin', '0029327129041000')) ?: '0029327129041000';
        $sellerTinDisplay = strlen($sellerTinRaw) === 16
            ? trim(chunk_split($sellerTinRaw, 4, ' '))
            : $sellerTinRaw;

        return [
            'seller_name' => self::DEFAULT_SELLER_NAME,
            'seller_address' => self::DEFAULT_SELLER_ADDRESS,
            'seller_tin' => $sellerTinDisplay,
            'seller_nitku' => $sellerTinRaw . '000000',
            'trx_code' => '01',
            'tax_status_code' => '00',
            'tax_invoice_serial' => null,
            'vat_rate' => (float) Setting::get('tax2_rate', '12'),
            'facility_note' => self::DEFAULT_FACILITY_NOTE,
            'signer_name' => self::DEFAULT_SIGNER,
            'signer_city' => 'KOTA ADM. JAKARTA UTARA',
            'bank_name' => self::DEFAULT_BANK_NAME,
            'bank_account_name' => self::DEFAULT_BANK_ACCOUNT_NAME,
            'bank_account_no' => self::DEFAULT_BANK_ACCOUNT_NO,
            'buyer_name' => 'PT. SINAR GUNUNG MOROWALI',
            'buyer_id_type' => 'TIN',
            'down_payment' => 0,
        ];
    }

    /**
     * Simpan header + item lalu hitung ulang seluruh total.
     *
     * @param  array<string,mixed>  $data
     */
    public function save(SpecialMorowaliInvoice $invoice, array $data, ?int $userId = null): SpecialMorowaliInvoice
    {
        return DB::transaction(function () use ($invoice, $data, $userId) {
            $items = is_array($data['items'] ?? null) ? $data['items'] : [];
            $vatRate = (float) ($data['vat_rate'] ?? $invoice->vat_rate ?? 12);
            $downPayment = (float) ($data['down_payment'] ?? $invoice->down_payment ?? 0);
            $totals = $this->calculate($items, $vatRate, $downPayment);

            $attributes = [
                'invoice_no' => $data['invoice_no'],
                'invoice_date' => $data['invoice_date'],
                'po_number' => $data['po_number'] ?? null,
                'buyer_id_type' => $data['buyer_id_type'] ?? 'TIN',
                'buyer_tin' => $data['buyer_tin'] ?? null,
                'buyer_name' => $data['buyer_name'] ?? null,
                'buyer_address' => $data['buyer_address'] ?? null,
                'buyer_nitku' => $data['buyer_nitku'] ?? null,
                'buyer_email' => $data['buyer_email'] ?? null,
                'seller_name' => $data['seller_name'] ?? self::DEFAULT_SELLER_NAME,
                'seller_address' => $data['seller_address'] ?? self::DEFAULT_SELLER_ADDRESS,
                'seller_tin' => $data['seller_tin'] ?? null,
                'seller_nitku' => $data['seller_nitku'] ?? null,
                'trx_code' => $data['trx_code'] ?? '01',
                'tax_status_code' => $data['tax_status_code'] ?? $invoice->tax_status_code ?? '00',
                'tax_invoice_serial' => array_key_exists('tax_invoice_serial', $data)
                    ? $this->normalizeSerial($data['tax_invoice_serial'])
                    : $invoice->tax_invoice_serial,
                'vat_rate' => $vatRate,
                'facility_note' => $data['facility_note'] ?? null,
                'signer_name' => $data['signer_name'] ?? self::DEFAULT_SIGNER,
                'signer_city' => $data['signer_city'] ?? 'KOTA ADM. JAKARTA UTARA',
                'bank_name' => $data['bank_name'] ?? null,
                'bank_account_name' => $data['bank_account_name'] ?? null,
                'bank_account_no' => $data['bank_account_no'] ?? null,
                'down_payment' => $downPayment,
                'selling_total' => $totals['selling_total'],
                'discount_total' => $totals['discount_total'],
                'tax_base' => $totals['tax_base'],
                'dpp' => $totals['dpp'],
                'vat' => $totals['vat'],
                'ppnbm' => $totals['ppnbm'],
                'grand_total' => $totals['grand_total'],
                'notes' => $data['notes'] ?? null,
            ];

            if (! $invoice->exists) {
                $attributes['created_by'] = $userId;
                $attributes['status'] = SpecialMorowaliInvoice::STATUS_DRAFT;
            }

            $invoice->fill($attributes)->save();

            $invoice->items()->delete();
            foreach (array_values($items) as $index => $item) {
                $qty = (float) ($item['qty'] ?? 0);
                $price = (float) ($item['unit_price'] ?? 0);
                $discount = (float) ($item['discount'] ?? 0);
                $ppnbmRate = (float) ($item['ppnbm_rate'] ?? 0);
                $gross = $qty * $price;
                $net = max(0.0, $gross - $discount);
                $ppnbm = round($net * $ppnbmRate / 100, 2);

                $invoice->items()->create([
                    'mapping_product_id' => ($item['mapping_product_id'] ?? null) ?: null,
                    'item_code' => trim((string) ($item['item_code'] ?? '')) ?: null,
                    'item_name' => trim((string) ($item['item_name'] ?? '')),
                    'unit_label' => trim((string) ($item['unit_label'] ?? '')) ?: null,
                    'unit_core_tax' => trim((string) ($item['unit_core_tax'] ?? '')) ?: null,
                    'qty' => $qty,
                    'unit_price' => $price,
                    'discount' => $discount,
                    'ppnbm_rate' => $ppnbmRate,
                    'ppnbm' => $ppnbm,
                    'line_total' => round($gross, 2),
                    'sort_order' => $index,
                ]);
            }

            return $invoice->fresh('items');
        });
    }

    public function normalizeSerial(?string $serial): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $serial);

        return $digits === '' ? null : $digits;
    }

    /**
     * Simpan nomor seri faktur pajak asli (bisa dilakukan marketing setelah approved).
     * Hanya mengubah kolom tax_invoice_serial; data invoice lain tetap terkunci.
     */
    public function saveTaxInvoiceSerial(SpecialMorowaliInvoice $invoice, ?string $serial): SpecialMorowaliInvoice
    {
        $invoice->tax_invoice_serial = $this->normalizeSerial($serial);
        $invoice->save();

        return $invoice;
    }

    /**
     * @param  array<int,array<string,mixed>>  $items
     * @return array{selling_total:float,discount_total:float,tax_base:float,dpp:float,vat:float,ppnbm:float,grand_total:float}
     */
    public function calculate(array $items, float $vatRate, float $downPayment = 0.0): array
    {
        $selling = 0.0;
        $discount = 0.0;
        $ppnbm = 0.0;

        foreach ($items as $item) {
            $qty = (float) ($item['qty'] ?? 0);
            $price = (float) ($item['unit_price'] ?? 0);
            $discountRow = (float) ($item['discount'] ?? 0);
            $ppnbmRate = (float) ($item['ppnbm_rate'] ?? 0);
            $gross = $qty * $price;

            $selling += $gross;
            $discount += $discountRow;
            $ppnbm += max(0.0, $gross - $discountRow) * $ppnbmRate / 100;
        }

        $netBase = max(0.0, $selling - $discount - $downPayment);
        $dpp = $vatRate > 0 ? $netBase * ($vatRate - 1) / $vatRate : $netBase;
        $vat = $dpp * $vatRate / 100;

        return [
            'selling_total' => round($selling, 2),
            'discount_total' => round($discount, 2),
            'tax_base' => round($netBase, 2),
            'dpp' => round($dpp, 2),
            'vat' => round($vat, 2),
            'ppnbm' => round($ppnbm, 2),
            'grand_total' => round($selling - $discount + $vat + $ppnbm, 2),
        ];
    }

    /**
     * Validasi kelengkapan data sebelum approve / XML.
     *
     * @return array<int,string>
     */
    public function approvalProblems(SpecialMorowaliInvoice $invoice): array
    {
        $invoice->loadMissing('items');
        $problems = [];

        if (trim((string) $invoice->invoice_no) === '') {
            $problems[] = 'Nomor invoice wajib diisi.';
        }
        if ($invoice->invoice_date === null) {
            $problems[] = 'Tanggal invoice wajib diisi.';
        }
        if (! in_array((string) $invoice->trx_code, ['01', '04', '08'], true)) {
            $problems[] = 'Kode transaksi harus 01, 04, atau 08.';
        }

        $buyerTin = preg_replace('/\D+/', '', (string) $invoice->buyer_tin);
        if ($buyerTin === '' || strlen($buyerTin) !== 16) {
            $problems[] = 'NPWP/NIK pembeli harus 16 digit angka.';
        }
        if (trim((string) $invoice->buyer_name) === '') {
            $problems[] = 'Nama pembeli wajib diisi.';
        }
        if (trim((string) $invoice->buyer_address) === '') {
            $problems[] = 'Alamat pembeli wajib diisi.';
        }
        $nitku = trim((string) $invoice->buyer_nitku);
        if ($nitku !== '' && ! preg_match('/^\d{22}$/', $nitku)) {
            $problems[] = 'NITKU pembeli harus 22 digit angka.';
        }

        if ($invoice->items->isEmpty()) {
            $problems[] = 'Minimal harus ada 1 item barang/jasa.';
        }

        foreach ($invoice->items as $index => $item) {
            $row = $index + 1;
            if (! preg_match('/^\d{6}$/', trim((string) $item->item_code))) {
                $problems[] = "Baris {$row}: kode barang/jasa Coretax harus 6 digit.";
            }
            if (trim((string) $item->item_name) === '') {
                $problems[] = "Baris {$row}: nama barang/jasa wajib diisi.";
            }
            if (trim((string) $item->unit_core_tax) === '') {
                $problems[] = "Baris {$row}: satuan Coretax wajib dipilih.";
            }
            if ((float) $item->qty <= 0) {
                $problems[] = "Baris {$row}: qty harus lebih dari 0.";
            }
            if ((float) $item->unit_price < 0) {
                $problems[] = "Baris {$row}: harga satuan tidak boleh negatif.";
            }
            if ((float) $item->discount < 0) {
                $problems[] = "Baris {$row}: diskon tidak boleh negatif.";
            }
        }

        return array_values(array_unique($problems));
    }

    public function approve(SpecialMorowaliInvoice $invoice, int $userId): SpecialMorowaliInvoice
    {
        $problems = $this->approvalProblems($invoice);

        if ($problems !== []) {
            throw ValidationException::withMessages(['approval' => $problems]);
        }

        $invoice->forceFill([
            'status' => SpecialMorowaliInvoice::STATUS_APPROVED,
            'approved_at' => now(),
            'approved_by' => $userId,
        ])->save();

        return $invoice->fresh('items');
    }

    public function reopen(SpecialMorowaliInvoice $invoice): SpecialMorowaliInvoice
    {
        $invoice->forceFill([
            'status' => SpecialMorowaliInvoice::STATUS_DRAFT,
            'approved_at' => null,
            'approved_by' => null,
        ])->save();

        return $invoice->fresh('items');
    }
}
