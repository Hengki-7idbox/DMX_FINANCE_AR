<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('special_morowali_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 100)->unique();
            $table->date('invoice_date');
            $table->string('po_number', 150)->nullable();

            $table->string('buyer_id_type', 10)->default('TIN');
            $table->string('buyer_tin', 30)->nullable();
            $table->string('buyer_name', 255)->nullable();
            $table->text('buyer_address')->nullable();
            $table->string('buyer_nitku', 30)->nullable();
            $table->string('buyer_email', 255)->nullable();

            $table->string('seller_name', 255)->default('PT. DMX TRADING INDONESIA');
            $table->text('seller_address')->nullable();
            $table->string('seller_tin', 30)->nullable();
            $table->string('seller_nitku', 30)->nullable();

            $table->string('trx_code', 10)->default('01');
            $table->decimal('vat_rate', 5, 2)->default(12);
            $table->string('facility_note', 500)->nullable();
            $table->string('signer_name', 150)->default('YANG XIAO QIANG');
            $table->string('signer_city', 100)->default('KOTA ADM. JAKARTA UTARA');

            $table->string('bank_name', 150)->nullable();
            $table->string('bank_account_name', 255)->nullable();
            $table->string('bank_account_no', 100)->nullable();

            $table->decimal('selling_total', 18, 2)->default(0);
            $table->decimal('discount_total', 18, 2)->default(0);
            $table->decimal('down_payment', 18, 2)->default(0);
            $table->decimal('tax_base', 18, 2)->default(0);
            $table->decimal('dpp', 18, 2)->default(0);
            $table->decimal('vat', 18, 2)->default(0);
            $table->decimal('ppnbm', 18, 2)->default(0);
            $table->decimal('grand_total', 18, 2)->default(0);

            $table->string('status', 20)->default('draft');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'invoice_date']);
        });

        Schema::create('special_morowali_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('special_morowali_invoice_id');
            $table->foreign('special_morowali_invoice_id', 'sm_invoice_items_invoice_fk')
                ->references('id')
                ->on('special_morowali_invoices')
                ->cascadeOnDelete();
            $table->foreignId('mapping_product_id')->nullable()->constrained('mapping_products')->nullOnDelete();
            $table->string('item_code', 20)->nullable();
            $table->string('item_name', 500);
            $table->string('unit_label', 50)->nullable();
            $table->string('unit_core_tax', 20)->nullable();
            $table->decimal('qty', 18, 2)->default(1);
            $table->decimal('unit_price', 18, 2)->default(0);
            $table->decimal('discount', 18, 2)->default(0);
            $table->decimal('ppnbm_rate', 5, 2)->default(0);
            $table->decimal('ppnbm', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('special_morowali_invoice_items');
        Schema::dropIfExists('special_morowali_invoices');
    }
};
