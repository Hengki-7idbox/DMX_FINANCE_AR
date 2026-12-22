<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemecahan receipt untuk invoice yang tanggalnya setelah tanggal pembayaran:
 * - dbm_receipt_lines.invoice_date: tanggal transaksi invoice di Accurate Online
 * - dbm_receipts.parent_receipt_id: receipt turunan yang dibayar lewat titipan customer
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dbm_receipt_lines', function (Blueprint $table) {
            $table->date('invoice_date')->nullable()->after('ar_invoice_id');
        });

        Schema::table('dbm_receipts', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_receipt_id')->nullable()->after('upload_id');
            $table->index('parent_receipt_id');
        });
    }

    public function down(): void
    {
        Schema::table('dbm_receipts', function (Blueprint $table) {
            $table->dropIndex(['parent_receipt_id']);
            $table->dropColumn('parent_receipt_id');
        });

        Schema::table('dbm_receipt_lines', function (Blueprint $table) {
            $table->dropColumn('invoice_date');
        });
    }
};
