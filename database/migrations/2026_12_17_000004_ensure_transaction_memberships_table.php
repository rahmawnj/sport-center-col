<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends \Illuminate\Database\Migrations\Migration
{
    public function up(): void
    {
        // Repair databases where the earlier restore migration renamed this
        // table back to user_memberships.
        if (Schema::hasTable('user_memberships') && ! Schema::hasTable('transaction_memberships')) {
            Schema::rename('user_memberships', 'transaction_memberships');
        }

        if (! Schema::hasTable('transaction_memberships')) {
            return;
        }

        $tableName = 'transaction_memberships';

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

            if ($foreignKey) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignKey) {
                    $table->dropForeign($foreignKey['name']);
                });
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->renameColumn('last_device_id', 'last_access_device_id');
            });
        }

        if (
            Schema::hasColumn($tableName, 'last_access_device_id')
            && ! collect(Schema::getForeignKeys($tableName))->contains(
                fn (array $foreignKey) => in_array('last_access_device_id', $foreignKey['columns'] ?? [], true)
            )
        ) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreign('last_access_device_id', 'transaction_memberships_access_device_fk')
                    ->references('id')
                    ->on('devices')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('transaction_memberships')) {
            return;
        }

        // Remove the device foreign key before restoring the legacy table name.
        // Otherwise the later rollback of create_devices_table cannot drop devices.
        $foreignKey = collect(Schema::getForeignKeys('transaction_memberships'))
            ->first(fn (array $key) => in_array('last_access_device_id', $key['columns'] ?? [], true));

        if ($foreignKey) {
            Schema::table('transaction_memberships', function (Blueprint $table) use ($foreignKey) {
                $table->dropForeign($foreignKey['name']);
            });
        }

        if (! Schema::hasTable('user_memberships')) {
            Schema::rename('transaction_memberships', 'user_memberships');
        }
    }
};
