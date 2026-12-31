<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('vendor_no', 100);
            $table->string('vendor_no_mapped', 100)->nullable();
            $table->string('vendor_name', 255)->nullable();
            $table->string('invoice_number', 150);
            $table->string('transaction_id', 50)->nullable();
            $table->string('sequence_no', 100)->nullable();
            $table->date('trans_date')->nullable();
            $table->date('ship_date')->nullable();
            $table->date('tax_date')->nullable();
            $table->string('currency_code', 10)->default('IDR');
            $table->decimal('rate', 20, 6)->default(1);
            $table->decimal('fiscal_rate', 20, 6)->default(1);
            $table->boolean('taxable')->default(false);
            $table->boolean('inclusive_tax')->default(false);
            $table->string('tax1_code', 20)->nullable();
            $table->string('tax2_code', 20)->nullable();
            $table->decimal('tax1_rate', 12, 4)->nullable();
            $table->decimal('tax2_rate', 12, 4)->nullable();
            $table->string('inv_tax_no1', 100)->nullable();
            $table->string('inv_tax_no2', 100)->nullable();
            $table->string('payment_term_name', 100)->nullable();
            $table->string('warehouse_name', 100)->nullable();
            $table->text('description')->nullable();
            $table->decimal('total_amount', 24, 4)->default(0);
            $table->decimal('cash_discount', 24, 4)->default(0);
            $table->decimal('cash_disc_percent', 12, 4)->nullable();
            $table->string('po_number', 100)->nullable();
            $table->string('ap_account', 100)->nullable();
            $table->string('fob', 100)->nullable();
            $table->string('branch_code', 100)->nullable();
            $table->string('status', 20)->default('new');
            $table->unsignedInteger('warning_count')->default(0);
            $table->unsignedBigInteger('accurate_id')->nullable();
            $table->string('accurate_number', 100)->nullable();
            $table->string('accurate_status', 50)->nullable();
            $table->text('message')->nullable();
            $table->longText('payload')->nullable();
            $table->longText('response')->nullable();
            $table->longText('compare_data')->nullable();
            $table->timestamp('compared_at')->nullable();
            $table->longText('raw_data')->nullable();
            $table->string('source_file', 255)->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['vendor_no', 'invoice_number']);
            $table->index('invoice_number');
            $table->index('trans_date');
            $table->index('vendor_no');
            $table->index('status');
            $table->index('taxable');
        });

        Schema::create('external_purchase_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_purchase_invoice_id')
                ->constrained('external_purchase_invoices', 'id', 'ext_pi_lines_doc_fk')
                ->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->string('key_id', 50)->nullable();
            $table->string('item_no', 100);
            $table->string('mapped_item_no', 100)->nullable();
            $table->text('description')->nullable();
            $table->decimal('quantity', 24, 6)->default(0);
            $table->string('item_unit', 50)->nullable();
            $table->decimal('unit_ratio', 20, 6)->default(1);
            $table->decimal('bruto_unit_price', 24, 6)->default(0);
            $table->decimal('unit_price', 24, 6)->default(0);
            $table->decimal('disc_percent', 12, 4)->nullable();
            $table->string('tax_code', 20)->nullable();
            $table->string('warehouse_id', 100)->nullable();
            $table->string('receive_item_number', 150)->nullable();
            $table->string('receive_seq', 50)->nullable();
            $table->text('accurate_unit_info')->nullable();
            $table->text('validation_warning')->nullable();
            $table->longText('raw_data')->nullable();
            $table->timestamps();

            $table->index(['external_purchase_invoice_id', 'line_no'], 'ext_pi_lines_doc_line_idx');
            $table->index('item_no');
            $table->index('receive_item_number');
        });

        Schema::create('external_purchase_invoice_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_purchase_invoice_id')
                ->constrained('external_purchase_invoices', 'id', 'ext_pi_expenses_doc_fk')
                ->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->string('key_id', 50)->nullable();
            $table->string('gl_account', 100);
            $table->string('mapped_account', 100)->nullable();
            $table->decimal('gl_amount', 24, 4)->default(0);
            $table->text('description')->nullable();
            $table->boolean('apply_to_item')->default(false);
            $table->boolean('charge_to_vendor')->default(false);
            $table->longText('raw_data')->nullable();
            $table->timestamps();

            $table->index(['external_purchase_invoice_id', 'line_no'], 'ext_pi_expenses_doc_line_idx');
            $table->index('gl_account');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_purchase_invoice_expenses');
        Schema::dropIfExists('external_purchase_invoice_lines');
        Schema::dropIfExists('external_purchase_invoices');
    }
};
