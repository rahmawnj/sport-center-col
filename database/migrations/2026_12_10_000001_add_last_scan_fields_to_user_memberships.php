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
        if (! Schema::hasTable('user_memberships')) {
            return;
        }

        if (Schema::hasColumn('user_memberships', 'last_device_id')) {
            $foreignKey = collect(Schema::getForeignKeys('user_memberships'))
                ->first(fn (array $key) => in_array('last_device_id', $key['columns'] ?? [], true));

            Schema::table('user_memberships', function (Blueprint $table) use ($foreignKey) {
                if ($foreignKey) {
                    $table->dropForeign($foreignKey['name']);
                }

                $table->dropColumn('last_device_id');
            });
        }

        if (Schema::hasColumn('user_memberships', 'last_scanned_at')) {
            Schema::table('user_memberships', function (Blueprint $table) {
                $table->dropColumn('last_scanned_at');
            });
        }
    }
};
