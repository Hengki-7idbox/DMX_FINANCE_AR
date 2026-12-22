<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DbmReceipt extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_READY = 'ready';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_REVERTED = 'reverted';

    public const CREATED_VIA_RECEIPT = 'receipt';
    public const CREATED_VIA_JOURNAL = 'journal';

    protected $fillable = [
        'upload_id', 'parent_receipt_id', 'sequence_no', 'transaction_id', 'branch', 'payment_date',
        'bank_account', 'cheque_no', 'cheque_date', 'cheque_amount',
        'bill_to_id', 'bill_to_id_ext', 'is_ppn', 'ar_overpay', 'overpay_used',
        'description', 'status', 'created_via', 'accurate_id', 'accurate_number', 'message',
        'request_json', 'response_json', 'sent_at', 'reverted_at',
        'reverted_by', 'version',
    ];

    protected $casts = [
        'parent_receipt_id' => 'integer',
        'payment_date' => 'date',
        'cheque_date' => 'date',
        'cheque_amount' => 'decimal:2',
        'ar_overpay' => 'decimal:2',
        'overpay_used' => 'decimal:2',
        'is_ppn' => 'boolean',
        'accurate_id' => 'integer',
        'sent_at' => 'datetime',
        'reverted_at' => 'datetime',
        'version' => 'integer',
    ];

    public function upload(): BelongsTo
    {
        return $this->belongsTo(DbmUpload::class, 'upload_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DbmReceiptLine::class, 'receipt_id');
    }
}
