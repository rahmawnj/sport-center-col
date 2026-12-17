<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed master data required by the application.
     *
     * Demo users, trainers, memberships, and transactions are intentionally
     * excluded so a fresh database starts without confusing sample records.
     */
    public function run(): void
    {
        $this->call([
            BookingLandingPageSeeder::class,
            FacilityWalkInPricingSeeder::class,
            BookingTimeSlotSeeder::class,
            BookingPricingSeeder::class,
            MembershipPackageSeeder::class,
            ClassSeeder::class,
            TrainerPackageSeeder::class,
        ]);

        // Roles are master data required when admins create accounts.
        $adminRole = Role::firstOrCreate([
            'name' => 'Superadmin',
        ]);

        Role::firstOrCreate([
            'name' => 'Trainer',
        ]);

        Role::firstOrCreate([
            'name' => 'Member',
        ]);

        // Keep one administrator account so the application remains accessible.
        $admin = User::firstOrNew([
            'email' => 'superadmin@example.com',
        ]);

        $admin->name = 'Superadmin';
        $admin->role_id = $adminRole->id;

        if (! $admin->exists) {
            $admin->password = Hash::make('password');
            $admin->email_verified_at = now();
        }

        $admin->save();

        /*
         * Demo data intentionally disabled:
         *
         * TrainerSeeder::class
         * ActiveMemberTrainerSeeder::class
         * ReportDemoSeeder::class
         *
         * TransactionSeeder, MonitoringTodayDemoSeeder, and
         * TrainerIncomeDemoSeeder are standalone demo seeders and are not
         * invoked by DatabaseSeeder.
         */
    }
}
