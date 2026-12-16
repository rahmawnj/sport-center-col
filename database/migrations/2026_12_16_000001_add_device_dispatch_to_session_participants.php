<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_participants', function (Blueprint $table) {
            $table->timestamp('device_dispatched_at')->nullable()->after('transaction_id');
            $table->index(['session_date', 'status', 'device_dispatched_at'], 'session_participants_dispatch_index');
        });
    }

    public function down(): void
    {
        Schema::table('session_participants', function (Blueprint $table) {
            $table->dropIndex('session_participants_dispatch_index');
            $table->dropColumn('device_dispatched_at');
        });
    }
};
