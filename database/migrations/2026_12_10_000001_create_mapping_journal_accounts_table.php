<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemetaan akun Accurate Desktop (internal) ke Accurate Online (external)
 * khusus untuk pembuatan Jurnal Voucher dari menu Payment.
 *
 * Dipisahkan dari mapping_accounts agar tidak mengubah aturan Pelunasan DBM.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mapping_journal_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('kode_internal', 50)->unique();
            $table->string('nama_internal')->nullable();
            $table->string('kode_external', 50)->nullable()->index();
            $table->string('nama_external')->nullable();
            // name = cocok nama, code = cocok kode, manual, ambiguous = nama sama tapi >1 akun.
            $table->string('match_type', 20)->default('manual')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapping_journal_accounts');
    }
};
