<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private array $tables = [
        'transaction_bookings',
        'transaction_memberships',
        'transaction_walk_ins',
        'transaction_class_registrations',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            if (Schema::hasColumn($tableName, 'scan_count') && ! Schema::hasColumn($tableName, 'access_count')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->renameColumn('scan_count', 'access_count');
                });
            }

            if (Schema::hasColumn($tableName, 'last_scanned_at') && ! Schema::hasColumn($tableName, 'last_accessed_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->renameColumn('last_scanned_at', 'last_accessed_at');
                });
            }

            if (Schema::hasColumn($tableName, 'last_device_id') && ! Schema::hasColumn($tableName, 'last_access_device_id')) {
                $foreignKey = collect(Schema::getForeignKeys($tableName))
                    ->first(fn (array $key) => in_array('last_device_id', $key['columns'] ?? [], true));

                Schema::table($tableName, function (Blueprint $table) use ($foreignKey) {
                    if ($foreignKey) {
                        $table->dropForeign($foreignKey['name']);
                    }

                    $table->renameColumn('last_device_id', 'last_access_device_id');
                });
            }

            if (
                Schema::hasColumn($tableName, 'last_access_device_id')
                && ! collect(Schema::getForeignKeys($tableName))->contains(
                    fn (array $key) => in_array('last_access_device_id', $key['columns'] ?? [], true)
                )
            ) {
                $foreignKeyName = $tableName.'_access_device_fk';

                Schema::table($tableName, function (Blueprint $table) use ($foreignKeyName) {
                    $table->foreign('last_access_device_id', $foreignKeyName)
                        ->references('id')
                        ->on('devices')
                        ->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            if (Schema::hasColumn($tableName, 'last_access_device_id')) {
                $foreignKey = collect(Schema::getForeignKeys($tableName))
                    ->first(fn (array $key) => in_array('last_access_device_id', $key['columns'] ?? [], true));

                Schema::table($tableName, function (Blueprint $table) use ($foreignKey) {
                    if ($foreignKey) {
                        $table->dropForeign($foreignKey['name']);
                    }
                });

                Schema::table($tableName, function (Blueprint $table) {
                    $table->renameColumn('last_access_device_id', 'last_device_id');
                });

                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $legacyForeignKeyName = $tableName === 'transaction_memberships'
                        ? 'user_memberships_last_device_id_foreign'
                        : $tableName.'_last_device_id_foreign';

                    $table->foreign('last_device_id', $legacyForeignKeyName)
                        ->references('id')
                        ->on('devices')
                        ->nullOnDelete();
                });
            }

            if (Schema::hasColumn($tableName, 'last_accessed_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->renameColumn('last_accessed_at', 'last_scanned_at');
                });
            }

            if (Schema::hasColumn($tableName, 'access_count')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->renameColumn('access_count', 'scan_count');
                });
            }
        }
    }
};
