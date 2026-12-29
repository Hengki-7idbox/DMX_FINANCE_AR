<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, SoftDeletes;

    public const SOURCE_INTERNAL = 'internal';
    public const SOURCE_EXTERNAL = 'external';

    protected $fillable = [
        'source_type',
        'accurate_id',
        'accurate_sync_status',
        'accurate_sync_message',
        'accurate_synced_at',
        'supplier_code',
        'supplier_name',
        'category',
        'accurate_category',
        'tax_number',
        'id_card',
        'tax_name',
        'nppkp',
        'payable_account',
        'tax_address',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'zip_code',
        'country',
        'phone',
        'contact',
        'fax',
        'email',
        'website',
        'currency',
        'payment_term_id',
        'balance',
        'balance_date',
        'branch_name',
        'use_bill_number',
        'default_description',
        'supplier_type',
        'default_inclusive_tax',
        'status',
        'notes',
    ];

    protected $casts = [
        'accurate_id' => 'integer',
        'accurate_synced_at' => 'datetime',
        'balance' => 'decimal:2',
        'balance_date' => 'date',
        'use_bill_number' => 'boolean',
        'default_inclusive_tax' => 'boolean',
    ];

    public function paymentTerm()
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    public function isSyncedToAccurate(): bool
    {
        return $this->accurate_id !== null || $this->accurate_sync_status === 'sent';
    }

    public function canPushToAccurate(): bool
    {
        return $this->source_type === self::SOURCE_EXTERNAL && ! $this->isSyncedToAccurate();
    }
}
