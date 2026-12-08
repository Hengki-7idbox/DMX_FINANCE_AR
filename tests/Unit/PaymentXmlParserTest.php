<?php

namespace Tests\Unit;

use App\Services\PaymentXmlParser;
use PHPUnit\Framework\TestCase;

class PaymentXmlParserTest extends TestCase
{
    public function test_parse_menyimpan_discount_line_dan_ar_overpay(): void
    {
        $xml = <<<'XML'
<?xml version="1.0"?>
<NMEXML EximID="EXIM-1">
  <TRANSACTIONS>
    <CUSTOMERRECEIPT>
      <TRANSACTIONID>1187184</TRANSACTIONID>
      <SEQUENCENO>DBM-2601-0251</SEQUENCENO>
      <PAYMENTDATE>2026-01-06</PAYMENTDATE>
      <CHEQUENO/>
      <BANKACCOUNT>110201</BANKACCOUNT>
      <CHEQUEDATE>2026-01-06</CHEQUEDATE>
      <CHEQUEAMOUNT>2280000</CHEQUEAMOUNT>
      <DESCRIPTION/>
      <VOID>0</VOID>
      <BILLTOID>FAUZIAH V-017-C</BILLTOID>
      <AROVERPAY>110311</AROVERPAY>
      <OVERPAYUSED/>
      <APPLYFROMCREDIT>0</APPLYFROMCREDIT>
      <RETURNCREDIT>0</RETURNCREDIT>
      <RATE>1</RATE>
      <InvoiceLine>
        <PAYMENTAMOUNT>2280000</PAYMENTAMOUNT>
        <PPH23AMOUNT>0</PPH23AMOUNT>
        <PPH23RATE>0</PPH23RATE>
        <PPH23NUMBER/>
        <DISCTAKENAMOUNT>10000</DISCTAKENAMOUNT>
        <DiscountLine>
          <DISCOUNT>10000</DISCOUNT>
          <DISCACCOUNT>602100</DISCACCOUNT>
        </DiscountLine>
        <ARINVOICEID>DMXS26010369</ARINVOICEID>
      </InvoiceLine>
    </CUSTOMERRECEIPT>
  </TRANSACTIONS>
</NMEXML>
XML;

        $parsed = (new PaymentXmlParser())->parse($xml);

        $this->assertSame(1, $parsed['receipt_count']);
        $this->assertSame(1, $parsed['line_count']);

        $receipt = $parsed['receipts'][0];
        $this->assertSame('DBM-2601-0251', $receipt['sequence_no']);
        $this->assertSame(110311.0, $receipt['ar_overpay']);
        $this->assertNull($receipt['overpay_used']);

        $line = $receipt['lines'][0];
        $this->assertSame('DMXS26010369', $line['ar_invoice_id']);
        $this->assertSame(2280000.0, $line['payment_amount']);
        $this->assertSame(10000.0, $line['disctaken_amount']);
        $this->assertSame(
            [['accountNo' => '602100', 'amount' => 10000.0]],
            $line['discount_lines']
        );
    }
}
