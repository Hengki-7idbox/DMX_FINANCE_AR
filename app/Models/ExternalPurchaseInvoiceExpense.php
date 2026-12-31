<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalPurchaseInvoiceExpense extends Model
{
    protected $fillable = [
        'external_purchase_invoice_id',
        'line_no',
        'key_id',
        'gl_account',
        'mapped_account',
        'gl_amount',
        'description',
        'apply_to_item',
        'charge_to_vendor',
        'raw_data',
    ];

    protected $casts = [
        'line_no' => 'integer',
        'gl_amount' => 'float',
        'apply_to_item' => 'boolean',
        'charge_to_vendor' => 'boolean',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ExternalPurchaseInvoice::class, 'external_purchase_invoice_id');
    }
}
