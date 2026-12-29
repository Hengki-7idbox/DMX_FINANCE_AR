<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_receive_items', function (Blueprint $table) {
            $table->longText('compare_data')->nullable()->after('response');
            $table->timestamp('compared_at')->nullable()->after('compare_data');
        });
    }

    public function down(): void
    {
        Schema::table('external_receive_items', function (Blueprint $table) {
            $table->dropColumn(['compare_data', 'compared_at']);
        });
    }
};
