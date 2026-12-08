<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemetaan akun Accurate Desktop (internal) ke Accurate Online (external).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mapping_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('branch', 10)->default('ALL')->index();
            $table->string('jenis', 20)->default('OTHER')->index();
            $table->string('kode_internal', 50);
            $table->string('kode_external', 50);
            $table->string('nama');
            $table->timestamps();

            $table->unique(['branch', 'kode_internal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapping_accounts');
    }
};