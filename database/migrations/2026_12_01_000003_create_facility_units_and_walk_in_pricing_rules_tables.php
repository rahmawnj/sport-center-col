<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_walk_in_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained()->cascadeOnDelete();
            $table->foreignId('court_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('day_type', ['weekday', 'weekend', 'all'])->default('all');
            $table->date('date_start')->nullable();
            $table->date('date_end')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->decimal('price', 15, 2);
            $table->integer('priority')->default(0);
            $table->timestamps();
            $table->index(['facility_id', 'court_id', 'day_type', 'priority'], 'walk_in_pricing_scope_priority_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_walk_in_pricing_rules');
    }
};