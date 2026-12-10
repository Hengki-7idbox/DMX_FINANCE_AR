<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mapping_suppliers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('source_id')->nullable();
            $table->string('branch', 10)->default('ALL');
            $table->string('kode_internal', 100)->unique();
            $table->string('kode_external', 100);
            $table->string('nama_internal', 255);
            $table->string('nama_external', 255);
            $table->timestamps();

            $table->index('kode_external');
            $table->index('branch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapping_suppliers');
    }
};
