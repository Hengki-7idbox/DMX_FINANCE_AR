<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jurnal Voucher External Lama (XML Accurate Desktop) -> Accurate Online.
 *
 * Satu JV = satu header + banyak baris akun. Mapping akun memakai tabel
 * mapping_journal_accounts yang sudah dipakai modul Jurnal Voucher internal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_voucher_imports', function (Blueprint $table) {
            $table->id();
            $table->string('file_name');
            $table->string('exim_id', 50)->nullable();
            $table->string('branch_code', 50)->nullable();
            $table->unsignedInteger('voucher_count')->default(0);
            $table->unsignedInteger('line_count')->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('journal_vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upload_id')->nullable()
                ->constrained('journal_voucher_imports')->nullOnDelete();
            $table->string('transaction_id', 50)->nullable();
            $table->string('number', 100)->unique();
            $table->date('trans_date')->nullable()->index();
            $table->text('description')->nullable();
            $table->string('source', 20)->nullable();
            $table->string('trans_type', 50)->nullable();
            $table->decimal('amount', 18, 2)->default(0);
            // ready | sent | exists | failed | reverted | skipped
            $table->string('status', 20)->default('ready')->index();
            $table->unsignedBigInteger('accurate_id')->nullable()->index();
            $table->string('accurate_number', 100)->nullable();
            $table->text('message')->nullable();
            $table->longText('request_json')->nullable();
            $table->longText('response_json')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('reverted_at')->nullable();
            $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['trans_date', 'status']);
        });

        Schema::create('journal_voucher_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_voucher_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('key_id')->nullable();
            $table->string('account_internal', 30)->index();
            $table->string('account_external', 30)->nullable()->index();
            $table->decimal('amount', 18, 2)->default(0);
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->text('description')->nullable();
            $table->string('customer_no', 100)->nullable()->index();
            $table->string('vendor_no', 100)->nullable()->index();
            $table->decimal('rate', 18, 6)->default(1);
            $table->decimal('prime_amount', 18, 2)->default(0);
            $table->string('currency', 10)->nullable();
            $table->timestamps();
        });

        // Kode di XML Desktop yang berbeda dari Accurate Online.
        if (Schema::hasTable('mapping_journal_accounts')) {
            DB::table('mapping_journal_accounts')->updateOrInsert(
                ['kode_internal' => '2104P4'],
                [
                    'nama_internal' => 'PPh Final Pasal 4 YMH Dibayar',
                    'kode_external' => '210404',
                    'nama_external' => 'PPh Final Pasal 4 YMH Dibayar',
                    'match_type' => 'manual',
                    'is_active' => true,
                    'catatan' => 'Mapping dari XML Accurate Desktop (2104P4 -> 210404).',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_voucher_lines');
        Schema::dropIfExists('journal_vouchers');
        Schema::dropIfExists('journal_voucher_imports');
    }
};
