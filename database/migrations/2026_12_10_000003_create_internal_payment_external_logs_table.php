<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail create / refresh / revert Jurnal Voucher Payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_payment_external_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('internal_payment_id')
                ->constrained('internal_payments')
                ->cascadeOnDelete();
            $table->string('jv_number', 100)->nullable();
            $table->string('action', 20)->index(); // create | refresh | revert
            $table->boolean('success')->default(false)->index();
            $table->text('message')->nullable();
            $table->json('context')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_payment_external_logs');
    }
};
