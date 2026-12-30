<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SpecialMorowaliInvoice extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';

    protected $fillable = [
        'invoice_no',
        'invoice_date',
        'po_number',
        'buyer_id_type',
        'buyer_tin',
        'buyer_name',
        'buyer_address',
        'buyer_nitku',
        'buyer_email',
        'seller_name',
        'seller_address',
        'seller_tin',
        'seller_nitku',
        'trx_code',
        'tax_status_code',
        'tax_invoice_serial',
        'vat_rate',
        'facility_note',
        'signer_name',
        'signer_city',
        'bank_name',
        'bank_account_name',
        'bank_account_no',
        'selling_total',
        'discount_total',
        'down_payment',
        'tax_base',
        'dpp',
        'vat',
        'ppnbm',
        'grand_total',
        'status',
        'approved_at',
        'approved_by',
        'created_by',
        'notes',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'approved_at' => 'datetime',
        'vat_rate' => 'decimal:2',
        'selling_total' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'down_payment' => 'decimal:2',
        'tax_base' => 'decimal:2',
        'dpp' => 'decimal:2',
        'vat' => 'decimal:2',
        'ppnbm' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(SpecialMorowaliInvoiceItem::class, 'special_morowali_invoice_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * Nomor seri faktur pajak untuk tampilan mockup/PDF.
     * Selalu 17 karakter: 2 digit kode transaksi + 2 digit kode status + 13 X.
     * Nomor seri asli yang tersimpan di tax_invoice_serial tidak pernah diubah.
     */
    public function maskedTaxInvoiceNumber(): string
    {
        $trx = str_pad(substr(preg_replace('/\D+/', '', (string) $this->trx_code) ?: '01', 0, 2), 2, '0', STR_PAD_LEFT);
        $status = str_pad(substr(preg_replace('/\D+/', '', (string) ($this->tax_status_code ?: '00')), 0, 2), 2, '0', STR_PAD_LEFT);

        return $trx . $status . str_repeat('X', 13);
    }
}
