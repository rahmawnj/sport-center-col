<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep the previous court/date-based rules intact as an archive.
        // Their meaning cannot be converted safely into day-based regular
        // and promo periods without knowing which legacy rules were intended
        // to override one another.
        Schema::rename(
            'facility_walk_in_pricing_rules',
            'facility_walk_in_pricing_rules_legacy',
        );

        Schema::create('facility_walk_in_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->enum('day_of_week', [
                'monday',
                'tuesday',
                'wednesday',
                'thursday',
                'friday',
                'saturday',
                'sunday',
            ]);
            $table->time('regular_start_time');
            $table->time('regular_end_time');
            $table->decimal('regular_price', 15, 2);
            $table->time('promo_start_time');
            $table->time('promo_end_time');
            $table->decimal('promo_price', 15, 2);
            $table->timestamps();

            $table->unique(
                ['facility_id', 'day_of_week'],
                'walk_in_pricing_facility_day_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_walk_in_pricing_rules');

        Schema::rename(
            'facility_walk_in_pricing_rules_legacy',
            'facility_walk_in_pricing_rules',
        );
    }
};
