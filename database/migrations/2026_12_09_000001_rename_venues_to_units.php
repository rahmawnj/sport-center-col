<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Drop foreign keys before renaming the referenced table and columns.
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['venue_id']);
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropForeign(['venue_id']);
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->dropForeign(['venue_id']);
            $table->dropIndex('sport_usage_venue_status_window_idx');
        });

        Schema::rename('venues', 'units');

        Schema::table('bookings', function (Blueprint $table) {
            $table->renameColumn('venue_id', 'unit_id');
            $table->foreign('unit_id')->references('id')->on('units')->cascadeOnDelete();
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->renameColumn('venue_id', 'unit_id');
            $table->foreign('unit_id')->references('id')->on('units')->nullOnDelete();
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->renameColumn('venue_id', 'unit_id');
            $table->foreign('unit_id')->references('id')->on('units')->nullOnDelete();
            $table->index(
                ['unit_id', 'status', 'start_time', 'end_time'],
                'sport_usage_unit_status_window_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['unit_id']);
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropForeign(['unit_id']);
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->dropIndex('sport_usage_unit_status_window_idx');
            $table->dropForeign(['unit_id']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->renameColumn('unit_id', 'venue_id');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->renameColumn('unit_id', 'venue_id');
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->renameColumn('unit_id', 'venue_id');
            $table->index(
                ['venue_id', 'status', 'start_time', 'end_time'],
                'sport_usage_venue_status_window_idx'
            );
        });

        Schema::rename('units', 'venues');

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreign('venue_id')->references('id')->on('venues')->cascadeOnDelete();
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->foreign('venue_id')->references('id')->on('venues')->nullOnDelete();
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->foreign('venue_id')->references('id')->on('venues')->nullOnDelete();
        });
    }
};
