<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalPurchaseInvoiceLine extends Model
{
    protected $fillable = [
        'external_purchase_invoice_id',
        'line_no',
        'key_id',
        'item_no',
        'mapped_item_no',
        'description',
        'quantity',
        'item_unit',
        'unit_ratio',
        'bruto_unit_price',
        'unit_price',
        'disc_percent',
        'tax_code',
        'warehouse_id',
        'receive_item_number',
        'receive_seq',
        'accurate_unit_info',
        'validation_warning',
        'raw_data',
    ];

    protected $casts = [
        'line_no' => 'integer',
        'quantity' => 'float',
        'unit_ratio' => 'float',
        'bruto_unit_price' => 'float',
        'unit_price' => 'float',
        'disc_percent' => 'float',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(ExternalPurchaseInvoice::class, 'external_purchase_invoice_id');
    }
}
