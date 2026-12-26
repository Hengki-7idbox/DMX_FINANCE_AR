<?php

namespace App\Http\Controllers;

class ExternalDesktopController extends Controller
{
    public function purchaseOrder()
    {
        return view('external-desktop.purchase-order');
    }

    public function purchaseReceiveItem()
    {
        return view('external-desktop.purchase-receive-item');
    }

    public function purchaseInvoice()
    {
        return view('external-desktop.purchase-invoice');
    }

    public function purchasePayment()
    {
        return view('external-desktop.purchase-payment');
    }

    public function journalVoucher()
    {
        return view('external-desktop.journal-voucher');
    }

    public function payment()
    {
        return view('external-desktop.payment');
    }
}
