<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    /**
     * Keep the membership transaction detail table under the transaction_* convention.
     */
    public function up(): void
    {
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
