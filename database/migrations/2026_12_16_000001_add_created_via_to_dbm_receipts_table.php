<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda dokumen yang dibuat di Accurate: sales receipt biasa atau jurnal umum
 * (untuk DBM yang invoice-nya tidak ada di Accurate Online).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dbm_receipts', function (Blueprint $table) {
            $table->string('created_via', 20)->default('receipt')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('dbm_receipts', function (Blueprint $table) {
            $table->dropColumn('created_via');
        });
    }
};
