<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalVoucherLine extends Model
{
    protected $fillable = [
        'journal_voucher_id',
        'key_id',
        'account_internal',
        'account_external',
        'amount',
        'debit',
        'credit',
        'description',
        'customer_no',
        'vendor_no',
        'rate',
        'prime_amount',
        'currency',
    ];

    protected $casts = [
        'key_id' => 'integer',
        'amount' => 'decimal:2',
        'debit' => 'decimal:2',
        'credit' => 'decimal:2',
        'rate' => 'decimal:6',
        'prime_amount' => 'decimal:2',
    ];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(JournalVoucher::class, 'journal_voucher_id');
    }

    public function isDebit(): bool
    {
        return (float) $this->amount >= 0;
    }
}
