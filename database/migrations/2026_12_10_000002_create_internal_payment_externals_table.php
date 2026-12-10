<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status Jurnal Voucher Accurate Online untuk setiap Payment Internal.
 * Satu payment = satu baris status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_payment_externals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('internal_payment_id')
                ->unique()
                ->constrained('internal_payments')
                ->cascadeOnDelete();
            $table->string('jv_number', 100)->index();
            $table->unsignedBigInteger('accurate_id')->nullable()->index();

            // not_created | exists | created | mismatch | failed | reverted
            $table->string('status', 30)->default('not_created')->index();
            // app = dibuat aplikasi ini, existing = sudah ada sebelum fitur ini.
            $table->string('source', 20)->default('none')->index();
            // unknown | same | different
            $table->string('match_status', 20)->default('unknown')->index();

            $table->unsignedInteger('accurate_line_count')->nullable();
            $table->decimal('accurate_total', 18, 2)->nullable();
            $table->text('compare_note')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('pushed_at')->nullable();
            $table->foreignId('pushed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reverted_at')->nullable();
            $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_payment_externals');
    }
};
