<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pelunasan Finance AR (DBM) — XML pelunasan dari Accurate Desktop
 * (internal) yang dikonversi ke format external lalu dikirim ke
 * Accurate Online lewat API sales-receipt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dbm_uploads', function (Blueprint $table) {
            $table->id();
            $table->string('file_name');
            $table->string('exim_id', 50)->nullable();
            $table->unsignedInteger('receipt_count')->default(0);
            $table->unsignedInteger('line_count')->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('dbm_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upload_id')->constrained('dbm_uploads')->cascadeOnDelete();
            $table->string('sequence_no', 100)->index();
            $table->string('transaction_id', 100)->nullable();
            $table->date('payment_date')->nullable()->index();
            $table->string('bank_account', 50)->nullable();
            $table->string('cheque_no', 100)->nullable();
            $table->date('cheque_date')->nullable();
            $table->decimal('cheque_amount', 18, 2)->default(0);
            $table->string('bill_to_id', 100)->nullable();
            $table->string('bill_to_id_ext', 100)->nullable();
            $table->boolean('is_ppn')->default(false);
            $table->string('description', 255)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedBigInteger('accurate_id')->nullable();
            $table->string('accurate_number', 100)->nullable();
            $table->text('message')->nullable();
            $table->longText('request_json')->nullable();
            $table->longText('response_json')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('reverted_at')->nullable();
            $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('dbm_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained('dbm_receipts')->cascadeOnDelete();
            $table->string('ar_invoice_id', 100)->index();
            $table->decimal('payment_amount', 18, 2)->default(0);
            $table->decimal('disctaken_amount', 18, 2)->default(0);
            $table->string('disc_account', 50)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dbm_receipt_lines');
        Schema::dropIfExists('dbm_receipts');
        Schema::dropIfExists('dbm_uploads');
    }
};
