<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pelunasan DBM — simpan diskon XML apa adanya + hasil hitung PPN dari
 * invoice Accurate Online. Dengan begitu payload sales-receipt bisa
 * mengirim paymentAmount bruto (uang + diskon) tanpa overpay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dbm_receipts', function (Blueprint $table) {
            $table->decimal('ar_overpay', 18, 2)->nullable()->after('is_ppn');
            $table->decimal('overpay_used', 18, 2)->nullable()->after('ar_overpay');
        });

        Schema::table('dbm_receipt_lines', function (Blueprint $table) {
            $table->json('xml_discount_lines')->nullable()->after('disctaken_amount');
            $table->decimal('invoice_total', 18, 2)->nullable()->after('xml_discount_lines');
            $table->decimal('invoice_dpp', 18, 2)->nullable()->after('invoice_total');
            $table->decimal('invoice_ppn', 18, 2)->nullable()->after('invoice_dpp');
            $table->decimal('ppn_discount', 18, 2)->default(0)->after('invoice_ppn');
            $table->decimal('fee_amount', 18, 2)->default(0)->after('ppn_discount');
            $table->string('fee_account', 50)->nullable()->after('fee_amount');
        });
    }

    public function down(): void
    {
        Schema::table('dbm_receipt_lines', function (Blueprint $table) {
            $table->dropColumn([
                'xml_discount_lines', 'invoice_total', 'invoice_dpp', 'invoice_ppn',
                'ppn_discount', 'fee_amount', 'fee_account',
            ]);
        });

        Schema::table('dbm_receipts', function (Blueprint $table) {
            $table->dropColumn(['ar_overpay', 'overpay_used']);
        });
    }
};
