<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['bookings', 'sport_usage_sessions'] as $tableName) {
            if (Schema::hasColumn($tableName, 'mqtt_dispatched_at')
                && ! Schema::hasColumn($tableName, 'device_dispatched_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->renameColumn('mqtt_dispatched_at', 'device_dispatched_at');
                });
            } elseif (! Schema::hasColumn($tableName, 'device_dispatched_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->timestamp('device_dispatched_at')->nullable()->after('status');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['bookings', 'sport_usage_sessions'] as $tableName) {
            if (Schema::hasColumn($tableName, 'device_dispatched_at')
                && ! Schema::hasColumn($tableName, 'mqtt_dispatched_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->renameColumn('device_dispatched_at', 'mqtt_dispatched_at');
                });
            }
        }
    }
};
