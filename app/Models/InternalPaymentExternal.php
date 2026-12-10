<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InternalPaymentExternal extends Model
{
    public const STATUS_NOT_CREATED = 'not_created';
    public const STATUS_EXISTS = 'exists';
    public const STATUS_CREATED = 'created';
    public const STATUS_MISMATCH = 'mismatch';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REVERTED = 'reverted';

    public const SOURCE_APP = 'app';
    public const SOURCE_EXISTING = 'existing';
    public const SOURCE_NONE = 'none';

    public const MATCH_UNKNOWN = 'unknown';
    public const MATCH_SAME = 'same';
    public const MATCH_DIFFERENT = 'different';

    public const STATUS_LABELS = [
        self::STATUS_NOT_CREATED => 'Belum dibuat',
        self::STATUS_EXISTS => 'Sudah ada',
        self::STATUS_CREATED => 'Dibuat aplikasi',
        self::STATUS_MISMATCH => 'Beda',
        self::STATUS_FAILED => 'Gagal',
        self::STATUS_REVERTED => 'Dihapus',
    ];

    public const STATUS_BADGES = [
        self::STATUS_NOT_CREATED => 'secondary',
        self::STATUS_EXISTS => 'info',
        self::STATUS_CREATED => 'success',
        self::STATUS_MISMATCH => 'warning',
        self::STATUS_FAILED => 'destructive',
        self::STATUS_REVERTED => 'secondary',
    ];

    protected $fillable = [
        'internal_payment_id',
        'jv_number',
        'accurate_id',
        'status',
        'source',
        'match_status',
        'accurate_line_count',
        'accurate_total',
        'compare_note',
        'last_error',
        'synced_at',
        'pushed_at',
        'pushed_by',
        'reverted_at',
        'reverted_by',
    ];

    protected $casts = [
        'accurate_id' => 'integer',
        'accurate_line_count' => 'integer',
        'accurate_total' => 'decimal:2',
        'synced_at' => 'datetime',
        'pushed_at' => 'datetime',
        'reverted_at' => 'datetime',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(InternalPayment::class, 'internal_payment_id');
    }

    public function pushedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pushed_by');
    }

    public function revertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reverted_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function statusBadge(): string
    {
        return self::STATUS_BADGES[$this->status] ?? 'secondary';
    }

    public function canRevert(): bool
    {
        return $this->source === self::SOURCE_APP
            && in_array($this->status, [self::STATUS_CREATED, self::STATUS_MISMATCH], true)
            && $this->accurate_id !== null;
    }
}
