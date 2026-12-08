<?php

namespace Database\\Seeders;

use App\\Models\\ClassSchedule;
use App\\Models\\Sport;
use App\\Models\\SportClass;
use Illuminate\\Database\\Seeder;

class ClassSeeder extends Seeder
{
    /**
     * Seed contoh kelas dan 21 jadwal mingguan untuk setiap kelas.
     *
     * Aman dijalankan berulang kali: jadwal di-upsert berdasarkan
     * kelas, hari, dan jam mulai tanpa menghapus data peserta.
     */
    public function run(): void
    {
        $days = [
            'monday',
            'tuesday',
            'wednesday',
            'thursday',
            'friday',
            'saturday',
            'sunday',
        ];

        $classes = [
            [
                'sport' => 'yoga',
                'name' => 'Yoga Flow',
                'description' => 'Latihan yoga dinamis untuk meningkatkan fleksibilitas, keseimbangan, dan kekuatan tubuh.',
                'duration' => 60,
                'capacity' => 15,
                'price' => 50000,
                'times' => ['06:00', '10:00', '16:00'],
            ],
            [
                'sport' => 'yoga',
                'name' => 'Morning Yoga',
                'description' => 'Sesi yoga santai di pagi hari untuk membantu tubuh lebih rileks dan siap beraktivitas.',
                'duration' => 60,
                'capacity' => 18,
                'price' => 60000,
                'times' => ['07:30', '11:30', '17:30'],
            ],
            [
                'sport' => 'pilates',
                'name' => 'Pilates Mat',
                'description' => 'Latihan mat pilates yang berfokus pada core strength, postur, dan kontrol gerakan.',
                'duration' => 60,
                'capacity' => 12,
                'price' => 75000,
                'times' => ['07:00', '12:00', '18:00'],
            ],
            [
                'sport' => 'spinning',
                'name' => 'Spinning Blast',
                'description' => 'Latihan kardio bersepeda indoor dengan kombinasi tempo dan intensitas yang bervariasi.',
                'duration' => 45,
                'capacity' => 20,
                'price' => 45000,
                'times' => ['08:00', '13:00', '19:00'],
            ],
            [
                'sport' => 'ice-skating',
                'name' => 'Ice Skating Basics',
                'description' => 'Kelas dasar ice skating untuk melatih keseimbangan, teknik meluncur, dan keselamatan di arena.',
                'duration' => 60,
                'capacity' => 10,
                'price' => 85000,
                'times' => ['09:00', '14:00', '20:00'],
            ],
        ];

        // Gym menggunakan membership dan personal trainer, bukan kelas grup publik.
        $gym = Sport::query()->where('slug', 'gym')->first();
        if ($gym) {
            $legacyGymClass = SportClass::query()
                ->where('sport_id', $gym->id)
                ->where('name', 'Strength & Conditioning')
                ->first();

            if ($legacyGymClass) {
                $legacyGymClass->update(['is_active' => false]);
                ClassSchedule::query()
                    ->where('class_id', $legacyGymClass->id)
                    ->update(['is_active' => false]);
            }
        }

        foreach ($classes as $data) {
            $sport = Sport::query()
                ->where('slug', $data['sport'])
                ->where('status', 'active')
                ->where('has_session', true)
                ->first();

            if (! $sport) {
                $this->command?->warn("Class seeder melewati olahraga '{$data['sport']}' karena tidak ditemukan atau tidak aktif.");

                continue;
            }

            $trainerIds = $sport->trainers()
                ->orderBy('trainers.id')
                ->pluck('trainers.id')
                ->all();

            $class = SportClass::updateOrCreate(
                [
                    'sport_id' => $sport->id,
                    'name' => $data['name'],
                ],
                [
                    'description' => $data['description'],
                    'duration_minutes' => $data['duration'],
                    'default_capacity' => $data['capacity'],
                    'is_active' => true,
                ]
            );

            $scheduleCount = 0;

            foreach ($days as $dayIndex => $day) {
                foreach ($data['times'] as $timeIndex => $start) {
                    [$hours, $minutes] = array_map('intval', explode(':', $start));
                    $endMinutes = ($hours * 60) + $minutes + $data['duration'];
                    $end = sprintf('%02d:%02d', intdiv($endMinutes, 60), $endMinutes % 60);

                    $trainerId = empty($trainerIds)
                        ? null
                        : $trainerIds[($dayIndex + $timeIndex) % count($trainerIds)];

                    ClassSchedule::updateOrCreate(
                        [
                            'class_id' => $class->id,
                            'day' => $day,
                            'start_time' => $start,
                        ],
                        [
                            'trainer_id' => $trainerId,
                            'end_time' => $end,
                            'capacity' => $data['capacity'],
                            'price' => $data['price'],
                            'is_active' => true,
                        ]
                    );

                    $scheduleCount++;
                }
            }

            $this->command?->info("{$data['name']}: {$scheduleCount} jadwal mingguan berhasil disiapkan.");
        }
    }
}
