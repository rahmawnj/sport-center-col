<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('device_access_logs')) {
            return;
        }

        Schema::create('device_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('sport_id')->nullable()->constrained('sports')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->string('access_type', 30);
            $table->boolean('allowed')->default(false);
            $table->timestamp('scanned_at')->useCurrent();
            $table->index(['unit_id', 'scanned_at']);
            $table->index(['sport_id', 'unit_id', 'scanned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_access_logs');
    }
};
