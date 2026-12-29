<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalReceiveItemLine extends Model
{
    protected $fillable = [
        'external_receive_item_id',
        'line_no',
        'key_id',
        'item_no',
        'description',
        'quantity',
        'item_unit',
        'unit_ratio',
        'bruto_unit_price',
        'unit_price',
        'disc_percent',
        'warehouse_id',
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
        return $this->belongsTo(ExternalReceiveItem::class, 'external_receive_item_id');
    }
}
