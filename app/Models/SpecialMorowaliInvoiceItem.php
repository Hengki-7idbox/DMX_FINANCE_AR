<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpecialMorowaliInvoiceItem extends Model
{
    protected $fillable = [
        'special_morowali_invoice_id',
        'mapping_product_id',
        'item_code',
        'item_name',
        'unit_label',
        'unit_core_tax',
        'qty',
        'unit_price',
        'discount',
        'ppnbm_rate',
        'ppnbm',
        'line_total',
        'sort_order',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'discount' => 'decimal:2',
        'ppnbm_rate' => 'decimal:2',
        'ppnbm' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SpecialMorowaliInvoice::class, 'special_morowali_invoice_id');
    }

    public function mappingProduct(): BelongsTo
    {
        return $this->belongsTo(MappingProduct::class, 'mapping_product_id');
    }
}
