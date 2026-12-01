<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_walk_in_pricing_rules_v2', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->enum('day_of_week', ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']);
            $table->enum('pricing_type', ['regular', 'promo']);
            $table->time('start_time');
            $table->time('end_time');
            $table->decimal('price', 15, 2);
            $table->unsignedSmallInteger('min_duration_minutes')->default(60);
            $table->timestamps();
            $table->index(['facility_id', 'day_of_week', 'pricing_type'], 'walk_in_rules_facility_day_type_idx');
        });

        DB::table('facility_walk_in_pricing_rules')->orderBy('id')->chunkById(100, function ($rules) {
            foreach ($rules as $rule) {
                DB::table('facility_walk_in_pricing_rules_v2')->insert([
                    'id' => $rule->id,
                    'facility_id' => $rule->facility_id,
                    'day_of_week' => $rule->day_of_week,
                    'pricing_type' => 'regular',
                    'start_time' => $rule->regular_start_time,
                    'end_time' => $rule->regular_end_time,
                    'price' => $rule->regular_price,
                    'min_duration_minutes' => 60,
                    'created_at' => $rule->created_at,
                    'updated_at' => $rule->updated_at,
                ]);
                DB::table('facility_walk_in_pricing_rules_v2')->insert([
                    'facility_id' => $rule->facility_id,
                    'day_of_week' => $rule->day_of_week,
                    'pricing_type' => 'promo',
                    'start_time' => $rule->promo_start_time,
                    'end_time' => $rule->promo_end_time,
                    'price' => $rule->promo_price,
                    'min_duration_minutes' => 60,
                    'created_at' => $rule->created_at,
                    'updated_at' => $rule->updated_at,
                ]);
            }
        });

        Schema::drop('facility_walk_in_pricing_rules');
        Schema::rename('facility_walk_in_pricing_rules_v2', 'facility_walk_in_pricing_rules');
    }

    public function down(): void
    {
        Schema::create('facility_walk_in_pricing_rules_old', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->enum('day_of_week', ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']);
            $table->time('regular_start_time');
            $table->time('regular_end_time');
            $table->decimal('regular_price', 15, 2);
            $table->time('promo_start_time');
            $table->time('promo_end_time');
            $table->decimal('promo_price', 15, 2);
            $table->timestamps();
            $table->unique(['facility_id', 'day_of_week'], 'walk_in_pricing_facility_day_unique');
        });

        $rules = DB::table('facility_walk_in_pricing_rules')
            ->orderBy('facility_id')->orderBy('day_of_week')->orderBy('pricing_type')
            ->get()
            ->groupBy(fn ($rule) => $rule->facility_id.'|'.$rule->day_of_week);

        foreach ($rules as $group) {
            $regularRules = $group->where('pricing_type', 'regular');
            $promoRules = $group->where('pricing_type', 'promo');

            if ($regularRules->count() !== 1 || $promoRules->count() !== 1) {
                throw new RuntimeException(
                    'Walk-in pricing rules cannot be rolled back without losing data. '
                    .'Each day must have exactly one Regular and one Promo rule.',
                );
            }

            $regular = $regularRules->first();
            $promo = $promoRules->first();

            DB::table('facility_walk_in_pricing_rules_old')->insert([
                'facility_id' => $regular->facility_id,
                'day_of_week' => $regular->day_of_week,
                'regular_start_time' => $regular->start_time,
                'regular_end_time' => $regular->end_time,
                'regular_price' => $regular->price,
                'promo_start_time' => $promo->start_time,
                'promo_end_time' => $promo->end_time,
                'promo_price' => $promo->price,
                'created_at' => $regular->created_at,
                'updated_at' => $regular->updated_at,
            ]);
        }

        Schema::drop('facility_walk_in_pricing_rules');
        Schema::rename('facility_walk_in_pricing_rules_old', 'facility_walk_in_pricing_rules');
    }
};
