<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_memberships', function (Blueprint $table) {
            $table->timestamp('last_scanned_at')->nullable()->after('scan_count');
            $table->foreignId('last_device_id')->nullable()->after('last_scanned_at')
                ->constrained('devices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_memberships', function (Blueprint $table) {
            $table->dropForeign(['last_device_id']);
            $table->dropColumn(['last_device_id', 'last_scanned_at']);
        });
    }
};
