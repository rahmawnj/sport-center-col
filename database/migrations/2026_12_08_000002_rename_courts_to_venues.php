<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Remove constraints before renaming the referenced table and columns.
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['court_id']);
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropForeign(['court_id']);
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->dropIndex('sport_usage_court_status_window_idx');
            $table->dropForeign(['court_id']);
        });

        Schema::rename('courts', 'venues');

        Schema::table('bookings', function (Blueprint $table) {
            $table->renameColumn('court_id', 'venue_id');
            $table->foreign('venue_id')->references('id')->on('venues')->cascadeOnDelete();
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->renameColumn('court_id', 'venue_id');
            $table->foreign('venue_id')->references('id')->on('venues')->nullOnDelete();
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->renameColumn('court_id', 'venue_id');
            $table->foreign('venue_id')->references('id')->on('venues')->nullOnDelete();
            $table->index(
                ['venue_id', 'status', 'start_time', 'end_time'],
                'sport_usage_venue_status_window_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['venue_id']);
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropForeign(['venue_id']);
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->dropIndex('sport_usage_venue_status_window_idx');
            $table->dropForeign(['venue_id']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->renameColumn('venue_id', 'court_id');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->renameColumn('venue_id', 'court_id');
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->renameColumn('venue_id', 'court_id');
            $table->index(
                ['court_id', 'status', 'start_time', 'end_time'],
                'sport_usage_court_status_window_idx'
            );
        });

        Schema::rename('venues', 'courts');

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreign('court_id')->references('id')->on('courts')->cascadeOnDelete();
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->foreign('court_id')->references('id')->on('courts')->nullOnDelete();
        });

        Schema::table('sport_usage_sessions', function (Blueprint $table) {
            $table->foreign('court_id')->references('id')->on('courts')->nullOnDelete();
        });
    }
};
