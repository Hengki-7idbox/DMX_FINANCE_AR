<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedBigInteger('accurate_id')->nullable();
            $table->string('accurate_category', 100)->nullable();
            $table->string('id_card', 30)->nullable();
            $table->string('tax_name', 255)->nullable();
            $table->string('nppkp', 50)->nullable();
            $table->string('payable_account', 30)->nullable();
            $table->string('default_description', 255)->nullable();
            $table->string('supplier_type', 50)->nullable();
            $table->date('balance_date')->nullable();
            $table->string('branch_name', 100)->nullable();
            $table->boolean('use_bill_number')->default(true);

            $table->index('accurate_id');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropIndex(['accurate_id']);
            $table->dropColumn([
                'accurate_id',
                'accurate_category',
                'id_card',
                'tax_name',
                'nppkp',
                'payable_account',
                'default_description',
                'supplier_type',
                'balance_date',
                'branch_name',
                'use_bill_number',
            ]);
        });
    }
};
