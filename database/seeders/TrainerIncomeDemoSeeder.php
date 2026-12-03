<?php

namespace Database\Seeders;

use App\Models\MemberTrainerPackage;
use App\Models\Role;
use App\Models\Trainer;
use App\Models\TrainerPackage;
use App\Models\TrainerSessionSchedule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TrainerIncomeDemoSeeder extends Seeder
{
    /**
     * Create sample completed sessions for every trainer so each trainer
     * account can preview its own income page.
     */
    public function run(): void
    {
        $trainers = Trainer::query()
            ->with('facilities:id')
            ->orderBy('id')
            ->get();

        $packages = TrainerPackage::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($trainers->isEmpty()) {
            $this->command?->warn('TrainerIncomeDemoSeeder dilewati: belum ada data trainer.');

            return;
        }

        if ($packages->isEmpty()) {
            $this->command?->warn('TrainerIncomeDemoSeeder dilewati: belum ada paket trainer aktif.');

            return;
        }

        $memberRole = Role::firstOrCreate(['name' => 'Member']);
        $createdMembers = 0;
        $createdPackages = 0;
        $createdSessions = 0;

        foreach ($trainers as $trainerIndex => $trainer) {
            $trainerFacilityId = $trainer->facilities->first()?->id;

            // Utamakan paket pada fasilitas trainer. Jika belum tersedia,
            // gunakan paket aktif yang ada agar semua akun trainer tetap punya
            // data demo pendapatan untuk diuji.
            $trainerPackage = $packages->first(
                fn (TrainerPackage $package) => (int) $package->facility_id === (int) $trainerFacilityId
            ) ?? $packages->first();

            $member = User::firstOrNew([
                'email' => 'income.demo.trainer'.$trainer->id.'@example.test',
            ]);

            $member->name = 'Demo Member '.$trainer->name;
            $member->role_id = $memberRole->id;

            if (! $member->exists) {
                $member->password = Hash::make('password');
                $member->email_verified_at = now();
                $createdMembers++;
            }

            $member->save();

            $totalSessions = max(1, (int) $trainerPackage->total_sessions);
            $completedCount = min(8, $totalSessions);
            $durationDays = max(1, (int) $trainerPackage->duration_days);
            $startDate = today()->copy()->subDays($durationDays);
            $endDate = today()->copy()->subDay();
            $sharePercentage = (float) $trainerPackage->trainer_share_percentage > 0
                ? (float) $trainerPackage->trainer_share_percentage
                : 60.00;

            $memberPackage = MemberTrainerPackage::firstOrNew([
                'user_id' => $member->id,
                'trainer_id' => $trainer->id,
                'trainer_package_id' => $trainerPackage->id,
            ]);

            $memberPackage->facility_id = $trainerPackage->facility_id;
            $memberPackage->start_date = $startDate->toDateString();
            $memberPackage->expires_at = $endDate->toDateString();
            $memberPackage->total_sessions = $totalSessions;
            $memberPackage->used_sessions = $completedCount;
            $memberPackage->trainer_share_percentage = $sharePercentage;
            $memberPackage->status = $completedCount >= $totalSessions ? 'completed' : 'expired';
            $memberPackage->save();

            if ($memberPackage->wasRecentlyCreated) {
                $createdPackages++;
            }

            $intervalDays = max(1, (int) floor($durationDays / ($completedCount + 1)));

            for ($sessionIndex = 0; $sessionIndex < $completedCount; $sessionIndex++) {
                $daysAgo = $intervalDays * ($completedCount - $sessionIndex);
                $sessionDate = today()->copy()->subDays($daysAgo);
                $hour = 7 + (($trainerIndex + $sessionIndex) % 10);
                $startTime = sprintf('%02d:00:00', $hour);
                $endTime = sprintf('%02d:00:00', $hour + 1);

                $schedule = TrainerSessionSchedule::firstOrCreate(
                    [
                        'member_trainer_package_id' => $memberPackage->id,
                        'session_date' => $sessionDate->toDateString(),
                        'start_time' => $startTime,
                    ],
                    [
                        'end_time' => $endTime,
                        'status' => 'completed',
                        'member_attended' => true,
                        'trainer_attended' => true,
                        'member_confirmed_at' => $sessionDate->copy()->setTime($hour, 0),
                        'trainer_confirmed_at' => $sessionDate->copy()->setTime($hour, 0),
                    ]
                );

                if ($schedule->wasRecentlyCreated) {
                    $createdSessions++;
                } elseif ($schedule->status !== 'completed') {
                    $schedule->update([
                        'end_time' => $endTime,
                        'status' => 'completed',
                        'member_attended' => true,
                        'trainer_attended' => true,
                        'member_confirmed_at' => $sessionDate->copy()->setTime($hour, 0),
                        'trainer_confirmed_at' => $sessionDate->copy()->setTime($hour, 0),
                    ]);
                }
            }
        }

        $this->command?->info(
            'Demo pendapatan trainer selesai: '
            .$trainers->count().' trainer diproses, '
            .$createdMembers.' member demo baru, '
            .$createdPackages.' paket member baru, dan '
            .$createdSessions.' sesi selesai baru.'
        );
    }
}
