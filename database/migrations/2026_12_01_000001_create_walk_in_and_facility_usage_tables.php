<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // This migration may be retried after a previous partial failure.
        if (! Schema::hasColumn('facilities', 'has_walk_in')) {
            Schema::table('facilities', function (Blueprint $table) {
                $table->boolean('has_walk_in')->default(false)->after('has_membership');
            });
        }

        if (! Schema::hasTable('facility_usage_sessions')) {
            Schema::create('facility_usage_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('transaction_id')->unique()->constrained('transactions')->cascadeOnDelete();
                $table->foreignId('facility_id')->constrained('facilities')->restrictOnDelete();
                $table->foreignId('court_id')->nullable()->constrained('courts')->nullOnDelete();
                $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();

                $table->dateTime('start_time');
                $table->dateTime('end_time');
                $table->unsignedInteger('duration_minutes');
                $table->decimal('subtotal', 15, 2);
                $table->json('pricing_breakdown')->nullable();

                $table->dateTime('started_at')->nullable();
                $table->dateTime('finished_at')->nullable();
                $table->enum('status', ['pending', 'active', 'completed', 'cancelled'])->default('pending');
                $table->timestamps();

                $table->index(
                    ['facility_id', 'status', 'start_time', 'end_time'],
                    'facility_usage_facility_status_window_idx'
                );
                $table->index(
                    ['court_id', 'status', 'start_time', 'end_time'],
                    'facility_usage_court_status_window_idx'
                );
            });
        }

        if (! Schema::hasTable('facility_walk_in_pricing_rules')) {
            Schema::create('facility_walk_in_pricing_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
                $table->enum('day_of_week', [
                    'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday',
                ]);
                $table->enum('pricing_type', ['regular', 'promo', 'duration_promo']);

                $table->time('start_time')->nullable();
                $table->time('end_time')->nullable();
                $table->decimal('price', 15, 2)->nullable();
                $table->unsignedSmallInteger('min_duration_minutes')->nullable()->default(60);

                $table->unsignedInteger('duration_threshold_minutes')->nullable();
                $table->unsignedInteger('max_duration_minutes')->nullable();
                $table->enum('discount_type', ['percentage', 'fixed'])->nullable();
                $table->decimal('discount_value', 15, 2)->nullable();
                $table->boolean('is_active')->default(true);

                $table->timestamps();
                $table->index(
                    ['facility_id', 'day_of_week', 'pricing_type'],
                    'walk_in_rules_facility_day_type_idx'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_walk_in_pricing_rules');
        Schema::dropIfExists('facility_usage_sessions');

        if (Schema::hasColumn('facilities', 'has_walk_in')) {
            Schema::table('facilities', function (Blueprint $table) {
                $table->dropColumn('has_walk_in');
            });
        }
    }
};
