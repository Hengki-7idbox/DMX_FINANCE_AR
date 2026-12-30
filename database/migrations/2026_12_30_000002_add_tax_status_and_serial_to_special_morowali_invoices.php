<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_morowali_invoices', function (Blueprint $table) {
            $table->string('tax_status_code', 2)->default('00')->after('trx_code');
            $table->string('tax_invoice_serial', 17)->nullable()->after('tax_status_code');
        });
    }

    public function down(): void
    {
        Schema::table('special_morowali_invoices', function (Blueprint $table) {
            $table->dropColumn(['tax_status_code', 'tax_invoice_serial']);
        });
    }
};
