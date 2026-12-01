<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->enum('status', ['active', 'maintenance', 'inactive'])->default('active');
            $table->timestamps();
            $table->unique(['facility_id', 'name']);
            $table->index(['facility_id', 'status']);
        });

        Schema::create('facility_walk_in_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained()->cascadeOnDelete();
            $table->enum('day_type', ['weekday', 'weekend', 'all'])->default('all');
            $table->date('date_start')->nullable();
            $table->date('date_end')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->decimal('price', 15, 2);
            $table->integer('priority')->default(0);
            $table->timestamps();
            $table->index(['facility_id', 'day_type', 'priority']);
        });

        Schema::table('facility_usage_sessions', function (Blueprint $table) {
            $table->foreignId('facility_unit_id')
                ->nullable()
                ->after('facility_id')
                ->constrained('facility_units')
                ->nullOnDelete();
            $table->index(
                ['facility_unit_id', 'status', 'start_time', 'end_time'],
                'facility_usage_unit_status_window_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('facility_usage_sessions', function (Blueprint $table) {
            $table->dropIndex('facility_usage_unit_status_window_idx');
            $table->dropConstrainedForeignId('facility_unit_id');
        });

        Schema::dropIfExists('facility_walk_in_pricing_rules');
        Schema::dropIfExists('facility_units');
    }
};