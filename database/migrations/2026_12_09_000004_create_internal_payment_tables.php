<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_payment_uploads', function (Blueprint $table) {
            $table->id();
            $table->string('file_name');
            $table->string('exim_id', 50)->nullable();
            $table->string('branch_code', 50)->nullable();
            $table->unsignedInteger('payment_count')->default(0);
            $table->unsignedInteger('line_count')->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('internal_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upload_id')->nullable()
                ->constrained('internal_payment_uploads')->nullOnDelete();
            $table->string('transaction_id', 50)->unique();
            $table->string('jv_number', 100)->index();
            $table->date('trans_date')->index();
            $table->string('branch', 10)->default('JKT')->index();
            $table->string('cash_bank_account', 30)->nullable()->index();
            $table->string('payee', 255)->nullable();
            $table->text('description')->nullable();
            $table->decimal('amount', 18, 2)->default(0);
            $table->string('cheque_no', 100)->nullable();
            $table->boolean('void_cheque')->default(false);
            $table->string('source', 20)->nullable();
            $table->string('trans_type', 50)->nullable();
            $table->decimal('rate', 18, 6)->default(1);
            $table->timestamps();

            $table->index(['branch', 'trans_date']);
        });

        Schema::create('internal_payment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('internal_payment_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('key_id')->nullable();
            $table->string('gl_account', 30)->index();
            $table->decimal('amount', 18, 2)->default(0);
            $table->decimal('prime_amount', 18, 2)->default(0);
            $table->text('description')->nullable();
            $table->decimal('rate', 18, 6)->default(1);
            $table->string('currency', 10)->nullable();
            $table->date('tax_date')->nullable();
            $table->boolean('posted')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_payment_lines');
        Schema::dropIfExists('internal_payments');
        Schema::dropIfExists('internal_payment_uploads');
    }
};
