<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pemetaan kode akun Accurate Desktop (internal) ke Accurate Online (external).
 */
class MappingAccount extends Model
{
    public const JENIS_BANK = 'BANK';
    public const JENIS_DISCOUNT = 'DISCOUNT';
    public const JENIS_PPN = 'PPN';
    public const JENIS_OTHER = 'OTHER';

    public const JENIS_LABELS = [
        self::JENIS_BANK => 'Rekening Bank',
        self::JENIS_DISCOUNT => 'Diskon XML',
        self::JENIS_PPN => 'Diskon PPN',
        self::JENIS_OTHER => 'Lain-lain',
    ];

    public const BRANCH_ALL = 'ALL';

    protected $fillable = ['branch', 'jenis', 'kode_internal', 'kode_external', 'nama'];
}