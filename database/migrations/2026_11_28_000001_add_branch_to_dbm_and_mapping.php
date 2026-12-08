<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda cabang (JKT / SBY) untuk pelunasan DBM dan mapping customer.
 *
 * Satu halaman Pelunasan dipakai Jakarta & Surabaya. Cabang dideteksi dari
 * BranchCode XML / prefix nomor DBM, bukan dipilih manual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dbm_uploads', function (Blueprint $table) {
            $table->string('branch', 10)->nullable()->index()->after('exim_id');
        });

        Schema::table('dbm_receipts', function (Blueprint $table) {
            $table->string('branch', 10)->nullable()->index()->after('transaction_id');
        });

        Schema::table('mapping_customers', function (Blueprint $table) {
            $table->string('branch', 10)->default('JKT')->index()->after('source_id');
            $table->dropUnique(['kode_internal', 'kode_external']);
            $table->unique(['branch', 'kode_internal', 'kode_external']);
        });
    }

    public function down(): void
    {
        Schema::table('mapping_customers', function (Blueprint $table) {
            $table->dropUnique(['branch', 'kode_internal', 'kode_external']);
            $table->unique(['kode_internal', 'kode_external']);
            $table->dropColumn('branch');
        });

        Schema::table('dbm_receipts', function (Blueprint $table) {
            $table->dropColumn('branch');
        });

        Schema::table('dbm_uploads', function (Blueprint $table) {
            $table->dropColumn('branch');
        });
    }
};