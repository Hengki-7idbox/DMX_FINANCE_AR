<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InternalPaymentLine extends Model
{
    protected $fillable = [
        'internal_payment_id',
        'key_id',
        'gl_account',
        'amount',
        'prime_amount',
        'description',
        'rate',
        'currency',
        'tax_date',
        'posted',
    ];

    protected $casts = [
        'key_id' => 'integer',
        'amount' => 'decimal:2',
        'prime_amount' => 'decimal:2',
        'rate' => 'decimal:6',
        'tax_date' => 'date',
        'posted' => 'boolean',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(InternalPayment::class, 'internal_payment_id');
    }
}
