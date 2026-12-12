<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalVoucherImport extends Model
{
    protected $fillable = [
        'file_name',
        'exim_id',
        'branch_code',
        'voucher_count',
        'line_count',
        'total_amount',
        'user_id',
    ];

    protected $casts = [
        'voucher_count' => 'integer',
        'line_count' => 'integer',
        'total_amount' => 'decimal:2',
    ];

    public function vouchers(): HasMany
    {
        return $this->hasMany(JournalVoucher::class, 'upload_id');
    }
}
