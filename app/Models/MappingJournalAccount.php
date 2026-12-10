<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mapping akun khusus Jurnal Voucher Payment.
 *
 * - name      : cocok berdasarkan nama akun
 * - code      : cocok berdasarkan kode akun
 * - manual    : diisi manual oleh user
 * - ambiguous : nama sama tetapi ada lebih dari satu akun external
 */
class MappingJournalAccount extends Model
{
    public const MATCH_NAME = 'name';
    public const MATCH_CODE = 'code';
    public const MATCH_MANUAL = 'manual';
    public const MATCH_AMBIGUOUS = 'ambiguous';

    public const MATCH_LABELS = [
        self::MATCH_NAME => 'Nama sama',
        self::MATCH_CODE => 'Kode sama',
        self::MATCH_MANUAL => 'Manual',
        self::MATCH_AMBIGUOUS => 'Nama ganda',
    ];

    protected $fillable = [
        'kode_internal',
        'nama_internal',
        'kode_external',
        'nama_external',
        'match_type',
        'is_active',
        'catatan',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function isMapped(): bool
    {
        return $this->kode_external !== null && $this->kode_external !== '';
    }
}
