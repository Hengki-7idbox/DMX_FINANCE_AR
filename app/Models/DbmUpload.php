<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DbmUpload extends Model
{
    protected $fillable = [
        'file_name', 'exim_id', 'branch', 'receipt_count', 'line_count',
        'total_amount', 'uploaded_by',
    ];

    protected $casts = [
        'receipt_count' => 'integer',
        'line_count' => 'integer',
        'total_amount' => 'decimal:2',
    ];

    public function receipts(): HasMany
    {
        return $this->hasMany(DbmReceipt::class, 'upload_id');
    }
}