<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The original Walk-in migration may already have run before this
        // field was added to its schema. Keep this safe for fresh databases too.
        if (
            Schema::hasTable('facility_walk_in_pricing_rules')
            && ! Schema::hasColumn('facility_walk_in_pricing_rules', 'duration_threshold_minutes')
        ) {
            Schema::table('facility_walk_in_pricing_rules', function (Blueprint $table) {
                $table->unsignedInteger('duration_threshold_minutes')->nullable()
                    ->after('min_duration_minutes');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('facility_walk_in_pricing_rules')
            && Schema::hasColumn('facility_walk_in_pricing_rules', 'duration_threshold_minutes')
        ) {
            Schema::table('facility_walk_in_pricing_rules', function (Blueprint $table) {
                $table->dropColumn('duration_threshold_minutes');
            });
        }
    }
};
