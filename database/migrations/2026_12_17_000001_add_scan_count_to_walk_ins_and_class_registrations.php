<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transaction_walk_ins') && ! Schema::hasColumn('transaction_walk_ins', 'scan_count')) {
            Schema::table('transaction_walk_ins', function (Blueprint $table) {
                $table->unsignedInteger('scan_count')->default(0)->after('last_accessed_at');
            });
        }

        if (Schema::hasTable('transaction_class_registrations') && ! Schema::hasColumn('transaction_class_registrations', 'scan_count')) {
            Schema::table('transaction_class_registrations', function (Blueprint $table) {
                $table->unsignedInteger('scan_count')->default(0)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transaction_walk_ins') && Schema::hasColumn('transaction_walk_ins', 'scan_count')) {
            Schema::table('transaction_walk_ins', function (Blueprint $table) {
                $table->dropColumn('scan_count');
            });
        }

        if (Schema::hasTable('transaction_class_registrations') && Schema::hasColumn('transaction_class_registrations', 'scan_count')) {
            Schema::table('transaction_class_registrations', function (Blueprint $table) {
                $table->dropColumn('scan_count');
            });
        }
    }
};
