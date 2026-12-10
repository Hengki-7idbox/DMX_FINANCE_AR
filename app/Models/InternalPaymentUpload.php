<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InternalPaymentUpload extends Model
{
    protected $fillable = [
        'file_name',
        'exim_id',
        'branch_code',
        'payment_count',
        'line_count',
        'total_amount',
        'user_id',
    ];

    protected $casts = [
        'payment_count' => 'integer',
        'line_count' => 'integer',
        'total_amount' => 'decimal:2',
    ];

    public function payments(): HasMany
    {
        return $this->hasMany(InternalPayment::class, 'upload_id');
    }
}
