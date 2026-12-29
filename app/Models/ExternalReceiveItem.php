<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExternalReceiveItem extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_EXISTS = 'exists';

    public const STATUS_EXISTS_DIFF = 'exists_diff';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_FAILED = 'failed';

    public const STATUS_INVALID = 'invalid';

    protected $fillable = [
        'vendor_no',
        'vendor_name',
        'receive_number',
        'transaction_id',
        'sequence_no',
        'trans_date',
        'ship_date',
        'tax_date',
        'currency_code',
        'rate',
        'taxable',
        'inclusive_tax',
        'tax1_code',
        'tax2_code',
        'tax1_rate',
        'tax2_rate',
        'payment_term_name',
        'warehouse_name',
        'description',
        'total_amount',
        'cash_discount',
        'cash_disc_percent',
        'po_number',
        'ap_account',
        'fob',
        'branch_code',
        'status',
        'warning_count',
        'accurate_id',
        'accurate_number',
        'accurate_status',
        'message',
        'payload',
        'response',
        'compare_data',
        'compared_at',
        'raw_data',
        'source_file',
        'uploaded_at',
        'submitted_at',
    ];

    protected $casts = [
        'trans_date' => 'date',
        'ship_date' => 'date',
        'tax_date' => 'date',
        'rate' => 'float',
        'taxable' => 'boolean',
        'inclusive_tax' => 'boolean',
        'tax1_rate' => 'float',
        'tax2_rate' => 'float',
        'total_amount' => 'float',
        'cash_discount' => 'float',
        'cash_disc_percent' => 'float',
        'warning_count' => 'integer',
        'accurate_id' => 'integer',
        'uploaded_at' => 'datetime',
        'submitted_at' => 'datetime',
        'compared_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(ExternalReceiveItemLine::class)->orderBy('line_no');
    }

    public function isReadOnly(): bool
    {
        return in_array($this->status, [self::STATUS_EXISTS, self::STATUS_EXISTS_DIFF, self::STATUS_SUBMITTED], true);
    }

    public function canSubmit(): bool
    {
        return in_array($this->status, [self::STATUS_NEW, self::STATUS_FAILED], true);
    }

    public function canCompare(): bool
    {
        return $this->accurate_id !== null
            && in_array($this->status, [self::STATUS_EXISTS, self::STATUS_EXISTS_DIFF], true);
    }

    public function hasAccurateDocument(): bool
    {
        return $this->accurate_id !== null
            || in_array($this->status, [self::STATUS_EXISTS, self::STATUS_EXISTS_DIFF, self::STATUS_SUBMITTED], true);
    }
}
