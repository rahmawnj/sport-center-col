<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_usage_sessions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('transaction_id')
                ->unique()
                ->constrained('transactions')
                ->cascadeOnDelete();

            $table->foreignId('facility_id')
                ->constrained('facilities')
                ->restrictOnDelete();

            $table->foreignId('court_id')
                ->nullable()
                ->constrained('courts')
                ->nullOnDelete();

            $table->foreignId('device_id')
                ->nullable()
                ->constrained('devices')
                ->nullOnDelete();

            // Planned usage window selected/confirmed during checkout.
            $table->dateTime('start_time');
            $table->dateTime('end_time');
            $table->unsignedInteger('duration_minutes');

            // Price snapshot for this usage; detailed tariff segments are stored as JSON.
            $table->decimal('subtotal', 15, 2);
            $table->json('pricing_breakdown')->nullable();

            // Actual usage timestamps, separate from the planned usage window.
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();

            $table->enum('status', [
                'pending',
                'active',
                'completed',
                'cancelled',
            ])->default('pending');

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

    public function down(): void
    {
        Schema::dropIfExists('facility_usage_sessions');
    }
};
