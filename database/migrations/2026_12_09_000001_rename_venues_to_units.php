<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        // MySQL DDL can partially apply before a migration fails. Check each
        // constraint/index so rollback can safely resume from that state.
        $this->dropForeignIfExists('bookings', 'unit_id');
        $this->dropForeignIfExists('devices', 'unit_id');

        // Drop the foreign key before its supporting index.
        $this->dropForeignIfExists('sport_usage_sessions', 'unit_id');
        $this->dropIndexIfExists('sport_usage_sessions', 'sport_usage_unit_status_window_idx');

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
