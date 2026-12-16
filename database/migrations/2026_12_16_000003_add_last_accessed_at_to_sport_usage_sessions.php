<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sport_usage_sessions') && ! Schema::hasColumn('sport_usage_sessions', 'last_accessed_at')) {
            Schema::table('sport_usage_sessions', function (Blueprint $table) {
                $table->timestamp('last_accessed_at')->nullable()->after('started_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sport_usage_sessions') && Schema::hasColumn('sport_usage_sessions', 'last_accessed_at')) {
            Schema::table('sport_usage_sessions', function (Blueprint $table) {
                $table->dropColumn('last_accessed_at');
            });
        }
    }
};
