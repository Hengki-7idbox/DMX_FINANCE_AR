<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InternalPaymentExternalLog extends Model
{
    protected $fillable = [
        'internal_payment_id',
        'jv_number',
        'action',
        'success',
        'message',
        'context',
        'user_id',
    ];

    protected $casts = [
        'success' => 'boolean',
        'context' => 'array',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(InternalPayment::class, 'internal_payment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
