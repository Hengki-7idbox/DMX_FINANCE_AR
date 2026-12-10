<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InternalPayment extends Model
{
    protected $fillable = [
        'upload_id',
        'transaction_id',
        'jv_number',
        'trans_date',
        'branch',
        'cash_bank_account',
        'payee',
        'description',
        'amount',
        'cheque_no',
        'void_cheque',
        'source',
        'trans_type',
        'rate',
    ];

    protected $casts = [
        'trans_date' => 'date',
        'amount' => 'decimal:2',
        'void_cheque' => 'boolean',
        'rate' => 'decimal:6',
    ];

    public function upload(): BelongsTo
    {
        return $this->belongsTo(InternalPaymentUpload::class, 'upload_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InternalPaymentLine::class);
    }

    public function external(): HasOne
    {
        return $this->hasOne(InternalPaymentExternal::class);
    }
}
