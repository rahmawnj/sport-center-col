<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    /**
     * Rename transaction detail tables to a consistent transaction_* convention.
     *
     * Existing rows and foreign-key relationships are preserved by table rename.
     */
    public function up(): void
    {
        $renames = [
            'sport_usage_sessions' => 'transaction_walk_ins',
            'bookings' => 'transaction_bookings',
            'session_participants' => 'transaction_class_registrations',
            'user_memberships' => 'transaction_memberships',
            'member_trainer_packages' => 'transaction_trainer_packages',
        ];

        foreach ($renames as $oldName => $newName) {
            if (Schema::hasTable($oldName) && ! Schema::hasTable($newName)) {
                Schema::rename($oldName, $newName);
            }
        }
    }

    public function down(): void
    {
        $renames = [
            'transaction_trainer_packages' => 'member_trainer_packages',
            'transaction_memberships' => 'user_memberships',
            'transaction_class_registrations' => 'session_participants',
            'transaction_bookings' => 'bookings',
            'transaction_walk_ins' => 'sport_usage_sessions',
        ];

        foreach ($renames as $oldName => $newName) {
            if (Schema::hasTable($oldName) && ! Schema::hasTable($newName)) {
                Schema::rename($oldName, $newName);
            }
        }
    }
};
