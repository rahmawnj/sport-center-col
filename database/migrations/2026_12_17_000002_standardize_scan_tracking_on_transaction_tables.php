<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'transaction_bookings',
        'transaction_walk_ins',
        'transaction_class_registrations',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            if (! Schema::hasColumn($tableName, 'last_scanned_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->timestamp('last_scanned_at')->nullable();
                });
            }

            if (! Schema::hasColumn($tableName, 'last_device_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreignId('last_device_id')->nullable()
                        ->constrained('devices')->nullOnDelete();
                });
            }
        }

        // Preserve existing walk-in scan timestamps under the common column name.
        if (
            Schema::hasTable('transaction_walk_ins')
            && Schema::hasColumn('transaction_walk_ins', 'last_accessed_at')
            && Schema::hasColumn('transaction_walk_ins', 'last_scanned_at')
        ) {
            DB::table('transaction_walk_ins')
                ->whereNull('last_scanned_at')
                ->whereNotNull('last_accessed_at')
                ->update(['last_scanned_at' => DB::raw('last_accessed_at')]);

            Schema::table('transaction_walk_ins', function (Blueprint $table) {
                $table->dropColumn('last_accessed_at');
            });
        }
    }

    public function down(): void
    {
        // Restore the legacy walk-in timestamp column without losing its values.
        if (
            Schema::hasTable('transaction_walk_ins')
            && Schema::hasColumn('transaction_walk_ins', 'last_scanned_at')
            && ! Schema::hasColumn('transaction_walk_ins', 'last_accessed_at')
        ) {
            Schema::table('transaction_walk_ins', function (Blueprint $table) {
                $table->timestamp('last_accessed_at')->nullable();
            });

            DB::table('transaction_walk_ins')
                ->whereNotNull('last_scanned_at')
                ->update(['last_accessed_at' => DB::raw('last_scanned_at')]);
        }

        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            if (Schema::hasColumn($tableName, 'last_device_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropForeign(['last_device_id']);
                    $table->dropColumn('last_device_id');
                });
            }

            if (Schema::hasColumn($tableName, 'last_scanned_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('last_scanned_at');
                });
            }
        }
    }
};
