<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\SpecialMorowaliInvoice;

/**
 * Membangun XML Coretax (TaxInvoiceBulk) dari invoice manual Special Morowali.
 * Dapat diunduh untuk status Draft maupun Approved. Struktur elemen mengikuti CoretaxXmlBuilder.
 */
class SpecialMorowaliXmlBuilder
{
    private string $sellerTin;

    public function __construct()
    {
        $this->sellerTin = preg_replace('/\D+/', '', (string) Setting::get('seller_tin', '0029327129041000')) ?: '';
    }

    /**
     * @param  iterable<int,SpecialMorowaliInvoice>  $invoices
     * @return array{xml:string,count:int,skipped:array<int,string>}
     */
    public function build(iterable $invoices): array
    {
        $xmlInvoices = '';
        $count = 0;
        $skipped = [];

        foreach ($invoices as $invoice) {
            $invoice->loadMissing('items');
            $xmlInvoices .= $this->buildInvoice($invoice);
            $count++;
        }

        $xml = $count === 0
            ? ''
            : '<?xml version="1.0" encoding="utf-8"?>' . "\n"
                . '<TaxInvoiceBulk xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
                . '<TIN>' . $this->esc($this->sellerTin) . '</TIN>'
                . '<ListOfTaxInvoice>' . $xmlInvoices . '</ListOfTaxInvoice>'
                . '</TaxInvoiceBulk>';

        return ['xml' => $xml, 'count' => $count, 'skipped' => $skipped];
    }

    private function buildInvoice(SpecialMorowaliInvoice $invoice): string
    {
        $sellerTin = preg_replace('/\D+/', '', (string) ($invoice->seller_tin ?: $this->sellerTin)) ?: '';
        $sellerNitku = trim((string) $invoice->seller_nitku);
        if ($sellerNitku === '') {
            $sellerNitku = $sellerTin . '000000';
        }

        $buyerTin = preg_replace('/\D+/', '', (string) $invoice->buyer_tin) ?: '';
        $isKtp = $invoice->buyer_id_type === 'National ID';
        $buyerDocument = $isKtp ? 'National ID' : 'TIN';
        $buyerDocumentNumber = $isKtp ? $buyerTin : '0000000000000000';
        $buyerTinOut = $isKtp ? '0000000000000000' : $buyerTin;

        $nitku = trim((string) $invoice->buyer_nitku);
        $buyerIdtku = $nitku !== '' ? $nitku : $buyerTin . '000000';

        $trxCode = in_array((string) $invoice->trx_code, ['01', '04', '08'], true)
            ? (string) $invoice->trx_code
            : '01';
        $addInfo = $trxCode === '08' ? 'TD.00510' : '';
        $facilityStamp = $trxCode === '08' ? 'TD.01110' : '';

        $vatRate = (float) $invoice->vat_rate;
        $goodServices = '';
        foreach ($invoice->items as $item) {
            $price = (float) $item->unit_price;
            $qty = (float) $item->qty;
            $discount = (float) $item->discount;
            $taxBase = ($price * $qty) - $discount;
            $otherTaxBase = $vatRate > 0 ? $taxBase * ($vatRate - 1) / $vatRate : $taxBase;
            $vat = $otherTaxBase * $vatRate / 100;
            $unit = trim((string) $item->unit_core_tax) ?: 'UM.0022';

            $goodServices .= '<GoodService>'
                . $this->tag('Opt', 'A')
                . $this->tag('Code', trim((string) $item->item_code))
                . $this->tag('Name', trim((string) $item->item_name))
                . $this->tag('Unit', $unit)
                . $this->tag('Price', $this->num($price))
                . $this->tag('Qty', $this->num($qty))
                . $this->tag('TotalDiscount', $this->num($discount))
                . $this->tag('TaxBase', $this->num($taxBase))
                . $this->tag('OtherTaxBase', $this->num($otherTaxBase))
                . $this->tag('VATRate', $this->num($vatRate))
                . $this->tag('VAT', $this->num($vat))
                . $this->tag('STLGRate', '0')
                . $this->tag('STLG', '0')
                . '</GoodService>';
        }

        $refDesc = trim((string) $invoice->invoice_no);
        $poNumber = trim((string) ($invoice->po_number ?? ''));
        if ($poNumber !== '') {
            $refDesc .= ' (' . $poNumber . ')';
        }

        return '<TaxInvoice>'
            . $this->tag('TaxInvoiceDate', $invoice->invoice_date?->format('Y-m-d') ?? '')
            . $this->tag('TaxInvoiceOpt', 'Normal')
            . $this->tag('TrxCode', $trxCode)
            . $this->tag('AddInfo', $addInfo)
            . $this->tag('CustomDoc', '-')
            . $this->tag('CustomDocMonthYear', '-')
            . $this->tag('RefDesc', $refDesc)
            . $this->tag('FacilityStamp', $facilityStamp)
            . $this->tag('SellerIDTKU', $sellerNitku !== '' ? $sellerNitku : $sellerTin . '000000')
            . $this->tag('BuyerTin', $buyerTinOut)
            . $this->tag('BuyerDocument', $buyerDocument)
            . $this->tag('BuyerCountry', 'IDN')
            . $this->tag('BuyerDocumentNumber', $buyerDocumentNumber)
            . $this->tag('BuyerName', trim((string) $invoice->buyer_name))
            . $this->tag('BuyerAdress', trim((string) $invoice->buyer_address))
            . $this->tag('BuyerEmail', trim((string) $invoice->buyer_email))
            . $this->tag('BuyerIDTKU', $buyerIdtku)
            . '<ListOfGoodService>' . $goodServices . '</ListOfGoodService>'
            . '</TaxInvoice>';
    }

    private function tag(string $name, mixed $value): string
    {
        $v = (string) $value;
        if ($v === '') {
            return '<' . $name . ' />';
        }

        return '<' . $name . '>' . $this->esc($v) . '</' . $name . '>';
    }

    private function esc(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function num(mixed $value): string
    {
        $v = (float) $value;
        if (floor($v) === $v) {
            return (string) (int) $v;
        }

        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
