<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DbmReceiptLine extends Model
{
    protected $fillable = [
        'receipt_id', 'ar_invoice_id', 'invoice_date', 'payment_amount',
        'disctaken_amount', 'disc_account', 'xml_discount_lines',
        'invoice_total', 'invoice_dpp', 'invoice_ppn',
        'ppn_discount', 'fee_amount', 'fee_account',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'payment_amount' => 'decimal:2',
        'disctaken_amount' => 'decimal:2',
        'xml_discount_lines' => 'array',
        'invoice_total' => 'decimal:2',
        'invoice_dpp' => 'decimal:2',
        'invoice_ppn' => 'decimal:2',
        'ppn_discount' => 'decimal:2',
        'fee_amount' => 'decimal:2',
    ];

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(DbmReceipt::class, 'receipt_id');
    }

    /** Total diskon dari XML (602000/410300/602100/602200/130202 dst). */
    public function xmlDiscountTotal(): float
    {
        $total = 0.0;
        foreach ((array) $this->xml_discount_lines as $line) {
            $total += (float) ($line['amount'] ?? 0);
        }

        return round($total, 2);
    }

    /** paymentAmount yang dikirim ke API: uang XML + semua diskon. */
    public function apiPaymentAmount(): float
    {
        return round(
            (float) $this->payment_amount
            + $this->xmlDiscountTotal()
            + (float) $this->ppn_discount
            + (float) $this->fee_amount,
            2
        );
    }
}
