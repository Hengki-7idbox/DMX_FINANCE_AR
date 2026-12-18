<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Branch 538183507 memakai akun internal 110103 untuk Kas - USD,
 * sedangkan di Accurate Online 110103 adalah Kas - RMB (CNY) dan
 * akun USD adalah 110104.
 *
 * Perbaiki baris JV yang belum terkirim/terkunci agar memakai akun USD.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('journal_voucher_lines as l')
            ->join('journal_vouchers as jv', 'jv.id', '=', 'l.journal_voucher_id')
            ->join('journal_voucher_imports as i', 'i.id', '=', 'jv.upload_id')
            ->where('i.branch_code', '538183507')
            ->where('l.account_internal', '110103')
            ->where('l.account_external', '110103')
            ->whereRaw('UPPER(l.currency) = ?', ['USD'])
            ->whereNotIn('jv.status', ['sent', 'exists'])
            ->update([
                'l.account_external' => '110104',
                'l.updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('journal_voucher_lines as l')
            ->join('journal_vouchers as jv', 'jv.id', '=', 'l.journal_voucher_id')
            ->join('journal_voucher_imports as i', 'i.id', '=', 'jv.upload_id')
            ->where('i.branch_code', '538183507')
            ->where('l.account_internal', '110103')
            ->where('l.account_external', '110104')
            ->whereRaw('UPPER(l.currency) = ?', ['USD'])
            ->whereNotIn('jv.status', ['sent', 'exists'])
            ->update([
                'l.account_external' => '110103',
                'l.updated_at' => now(),
            ]);
    }
};
