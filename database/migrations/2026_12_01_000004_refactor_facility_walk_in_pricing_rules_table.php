<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DAYS = [
        'monday',
        'tuesday',
        'wednesday',
        'thursday',
        'friday',
        'saturday',
        'sunday',
    ];

    public function up(): void
    {
        Schema::table('facility_walk_in_pricing_rules', function (Blueprint $table) {
            $table->enum('day_of_week', self::DAYS)->nullable();
            $table->time('regular_start_time')->nullable();
            $table->time('regular_end_time')->nullable();
            $table->decimal('regular_price', 15, 2)->nullable();
            $table->time('promo_start_time')->nullable();
            $table->time('promo_end_time')->nullable();
            $table->decimal('promo_price', 15, 2)->nullable();
        });

        // Convert the previous single-price rules into regular-price rows for
        // each matching weekday. Promo values start empty and can be configured
        // from the facility detail form.
        $legacyRules = DB::table('facility_walk_in_pricing_rules')->orderBy('id')->get();

        foreach ($legacyRules as $rule) {
            $days = match ($rule->day_type) {
                'weekday' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
                'weekend' => ['saturday', 'sunday'],
                default => self::DAYS,
            };

            foreach ($days as $index => $day) {
                $values = [
                    'day_of_week' => $day,
                    'regular_start_time' => $rule->start_time ?: '00:00:00',
                    'regular_end_time' => $rule->end_time ?: '23:59:00',
                    'regular_price' => $rule->price,
                    'promo_start_time' => null,
                    'promo_end_time' => null,
                    'promo_price' => null,
                ];

                if ($index === 0) {
                    DB::table('facility_walk_in_pricing_rules')
                        ->where('id', $rule->id)
                        ->update($values);
                } else {
                    DB::table('facility_walk_in_pricing_rules')->insert($values + [
                        // Keep legacy non-null fields populated until they are dropped below.
                        'facility_id' => $rule->facility_id,
                        'court_id' => null,
                        'day_type' => 'all',
                        'date_start' => null,
                        'date_end' => null,
                        'start_time' => $rule->start_time,
                        'end_time' => $rule->end_time,
                        'price' => $rule->price,
                        'priority' => 0,
                        'created_at' => $rule->created_at,
                        'updated_at' => $rule->updated_at,
                    ]);
                }
            }
        }

        Schema::table('facility_walk_in_pricing_rules', function (Blueprint $table) {
            $table->dropIndex('walk_in_pricing_scope_priority_idx');
            $table->dropForeign('facility_walk_in_pricing_rules_court_id_foreign');
            $table->dropColumn([
                'court_id',
                'day_type',
                'date_start',
                'date_end',
                'start_time',
                'end_time',
                'price',
                'priority',
            ]);
            $table->index(['facility_id', 'day_of_week'], 'walk_in_pricing_facility_day_idx');
        });
    }

    public function down(): void
    {
        Schema::table('facility_walk_in_pricing_rules', function (Blueprint $table) {
            $table->foreignId('court_id')->nullable()->constrained('courts')->nullOnDelete();
            $table->enum('day_type', ['weekday', 'weekend', 'all'])->default('all');
            $table->date('date_start')->nullable();
            $table->date('date_end')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->integer('priority')->default(0);
        });

        DB::table('facility_walk_in_pricing_rules')->update(['day_type' => 'all']);
        DB::statement('UPDATE facility_walk_in_pricing_rules SET start_time = regular_start_time, end_time = regular_end_time, price = regular_price');

        Schema::table('facility_walk_in_pricing_rules', function (Blueprint $table) {
            $table->dropIndex('walk_in_pricing_facility_day_idx');
            $table->dropColumn([
                'day_of_week',
                'regular_start_time',
                'regular_end_time',
                'regular_price',
                'promo_start_time',
                'promo_end_time',
                'promo_price',
            ]);
            $table->index(['facility_id', 'court_id', 'day_type', 'priority'], 'walk_in_pricing_scope_priority_idx');
        });
    }
};
