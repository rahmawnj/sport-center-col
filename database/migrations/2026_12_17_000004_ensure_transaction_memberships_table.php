<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Repair databases where the earlier restore migration renamed this
        // table back to user_memberships.
        if (Schema::hasTable('user_memberships') && ! Schema::hasTable('transaction_memberships')) {
            Schema::rename('user_memberships', 'transaction_memberships');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transaction_memberships') && ! Schema::hasTable('user_memberships')) {
            Schema::rename('transaction_memberships', 'user_memberships');
        }
    }
};
