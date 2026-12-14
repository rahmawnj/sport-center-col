<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
            $table->dropForeign(['court_id']);
            $table->dropIndex('sport_usage_court_status_window_idx');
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
        // Rollback may be retried after MySQL partially applied DDL.
        $this->dropForeignIfExists('bookings', 'venue_id');
        $this->dropForeignIfExists('devices', 'venue_id');

        // Remove the foreign key before its supporting index.
        $this->dropForeignIfExists('sport_usage_sessions', 'venue_id');
        $this->dropIndexIfExists('sport_usage_sessions', 'sport_usage_venue_status_window_idx');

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

    private function dropForeignIfExists(string $tableName, string $columnName): void
    {
        $constraint = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $tableName)
            ->where('COLUMN_NAME', $columnName)
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->value('CONSTRAINT_NAME');

        if ($constraint) {
            Schema::table($tableName, function (Blueprint $table) use ($constraint) {
                $table->dropForeign($constraint);
            });
        }
    }

    private function dropIndexIfExists(string $tableName, string $indexName): void
    {
        $exists = DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $tableName)
            ->where('INDEX_NAME', $indexName)
            ->exists();

        if ($exists) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                $table->dropIndex($indexName);
            });
        }
    }
};
