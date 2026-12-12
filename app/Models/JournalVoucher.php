<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalVoucher extends Model
{
    public const STATUS_READY = 'ready';
    public const STATUS_SENT = 'sent';
    public const STATUS_EXISTS = 'exists';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REVERTED = 'reverted';
    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_LABELS = [
        self::STATUS_READY => 'Siap dikirim',
        self::STATUS_SENT => 'Dibuat aplikasi',
        self::STATUS_EXISTS => 'Sudah ada',
        self::STATUS_FAILED => 'Gagal',
        self::STATUS_REVERTED => 'Dihapus',
        self::STATUS_SKIPPED => 'Dilewati',
    ];

    public const STATUS_BADGES = [
        self::STATUS_READY => 'info',
        self::STATUS_SENT => 'success',
        self::STATUS_EXISTS => 'secondary',
        self::STATUS_FAILED => 'destructive',
        self::STATUS_REVERTED => 'warning',
        self::STATUS_SKIPPED => 'warning',
    ];

    protected $fillable = [
        'upload_id',
        'transaction_id',
        'number',
        'trans_date',
        'description',
        'source',
        'trans_type',
        'amount',
        'status',
        'accurate_id',
        'accurate_number',
        'message',
        'request_json',
        'response_json',
        'sent_at',
        'reverted_at',
        'reverted_by',
    ];

    protected $casts = [
        'trans_date' => 'date',
        'amount' => 'decimal:2',
        'accurate_id' => 'integer',
        'sent_at' => 'datetime',
        'reverted_at' => 'datetime',
    ];

    public function upload(): BelongsTo
    {
        return $this->belongsTo(JournalVoucherImport::class, 'upload_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalVoucherLine::class);
    }

    public function revertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reverted_by');
    }

    public function alreadyInAccurate(): bool
    {
        return in_array($this->status, [self::STATUS_SENT, self::STATUS_EXISTS], true);
    }

    public function totalDebit(): float
    {
        return round((float) $this->lines->sum(fn (JournalVoucherLine $line) => max(0, (float) $line->amount)), 2);
    }

    public function totalCredit(): float
    {
        return round((float) $this->lines->sum(fn (JournalVoucherLine $line) => abs(min(0, (float) $line->amount))), 2);
    }
}
