<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bookings', 'mqtt_dispatched_at')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->timestamp('mqtt_dispatched_at')->nullable()->after('status');
            });
        }

        if (! Schema::hasColumn('sport_usage_sessions', 'mqtt_dispatched_at')) {
            Schema::table('sport_usage_sessions', function (Blueprint $table) {
                $table->timestamp('mqtt_dispatched_at')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sport_usage_sessions', 'mqtt_dispatched_at')) {
            Schema::table('sport_usage_sessions', function (Blueprint $table) {
                $table->dropColumn('mqtt_dispatched_at');
            });
        }

        if (Schema::hasColumn('bookings', 'mqtt_dispatched_at')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropColumn('mqtt_dispatched_at');
            });
        }
    }
};
