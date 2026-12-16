<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Recover databases where the rename migration ran while the legacy
        // table was absent, or where the original table still has its old name.
        if (! Schema::hasTable('transaction_class_registrations')
            && Schema::hasTable('session_participants')) {
            Schema::rename('session_participants', 'transaction_class_registrations');
        }

        // A missing legacy and replacement table means the local schema was
        // already incomplete. Recreate the complete current registration schema.
        if (! Schema::hasTable('transaction_class_registrations')) {
            Schema::create('transaction_class_registrations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('class_schedule_id')->constrained('class_schedules')->cascadeOnDelete();
                $table->date('session_date');
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('guest_name')->nullable();
                $table->string('guest_email')->nullable();
                $table->string('guest_phone', 50)->nullable();
                $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
                $table->timestamp('device_dispatched_at')->nullable();
                $table->decimal('price', 12, 2)->default(0);
                $table->enum('status', ['pending', 'confirmed', 'cancelled', 'attended', 'no_show'])->default('pending');
                $table->timestamps();

                $table->index(
                    ['class_schedule_id', 'user_id', 'session_date'],
                    'tx_class_reg_schedule_user_date_idx'
                );
                $table->index(['session_date', 'status'], 'tx_class_reg_date_status_idx');
                $table->index(
                    ['session_date', 'status', 'device_dispatched_at'],
                    'tx_class_reg_dispatch_idx'
                );
                $table->index(['transaction_id', 'status'], 'tx_class_reg_transaction_status_idx');
            });
        }
    }

    public function down(): void
    {
        // Intentionally keep the table and its registrations. This is a
        // recovery migration and dropping it would destroy customer records.
    }
};
