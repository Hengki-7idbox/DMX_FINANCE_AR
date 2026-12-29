<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('accurate_sync_status', 20)->nullable()->after('accurate_id');
            $table->text('accurate_sync_message')->nullable()->after('accurate_sync_status');
            $table->timestamp('accurate_synced_at')->nullable()->after('accurate_sync_message');

            $table->index('accurate_sync_status');
        });

        DB::table('suppliers')
            ->whereNotNull('accurate_id')
            ->update(['accurate_sync_status' => 'sent']);
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropIndex(['accurate_sync_status']);
            $table->dropColumn([
                'accurate_sync_status',
                'accurate_sync_message',
                'accurate_synced_at',
            ]);
        });
    }
};
