<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_session_device_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_schedule_id')->constrained('class_schedules')->cascadeOnDelete();
            $table->date('session_date');
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['class_schedule_id', 'session_date', 'device_id'],
                'class_session_device_dispatch_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_session_device_dispatches');
    }
};
