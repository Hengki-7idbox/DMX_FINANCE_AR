<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MappingSupplier extends Model
{
    use HasFactory;

    public const BRANCH_ALL = 'ALL';
    public const BRANCH_JKT = 'JKT';
    public const BRANCH_SBY = 'SBY';
    public const DEFAULT_BRANCH = self::BRANCH_ALL;

    protected $fillable = [
        'source_id', 'branch', 'kode_internal', 'kode_external',
        'nama_internal', 'nama_external',
    ];

    protected $casts = [
        'source_id' => 'integer',
    ];
}
