<?php

namespace Database\Seeders;

use App\Models\BookingTimeSlot;
use App\Models\Sport;
use Illuminate\Database\Seeder;

class BookingTimeSlotSeeder extends Seeder
{
    private const DAYS = [
        'monday', 'tuesday', 'wednesday', 'thursday', 'friday',
        'saturday', 'sunday',
    ];

    public function run(): void
    {
        // Deactivate master slots for sports that no longer offer booking.
        BookingTimeSlot::query()
            ->whereHas('sport', fn ($query) => $query->where('has_booking', false))
            ->update(['is_active' => false]);

        Sport::query()
            ->where('slug', 'spinning')
            ->where('has_booking', true)
            ->each(function (Sport $sport): void {
                // Spinning hanya membuka slot satu jam tertentu yang sama setiap hari.
                // Hapus slot lama agar tidak ada jam operasional generik yang ikut tampil.
                BookingTimeSlot::query()->where('sport_id', $sport->id)->delete();

                $dailySlots = [
                    ['08:00', '09:00'],
                    ['10:00', '11:00'],
                    ['13:00', '14:00'],
                    ['15:00', '16:00'],
                    ['17:00', '18:00'],
                    ['19:00', '20:00'],
                ];

                foreach (self::DAYS as $day) {
                    foreach ($dailySlots as [$start, $end]) {
                        BookingTimeSlot::create([
                            'sport_id' => $sport->id,
                            'day' => $day,
                            'start_time' => $start,
                            'end_time' => $end,
                            'price' => 50000,
                            'is_active' => true,
                        ]);
                    }
                }
            });

        Sport::query()
            ->where('has_booking', true)
            ->where('slug', '!=', 'spinning')
            ->each(function (Sport $sport): void {
                $basePrice = $this->basePriceFor($sport->name);
                $turnaround = max(0, (int) $sport->turnaround_minutes);

                // Remove only legacy rows migrated without a price.
                BookingTimeSlot::query()
                    ->where('sport_id', $sport->id)
                    ->where('price', 0)
                    ->delete();

                foreach (self::DAYS as $day) {
                    $weekend = in_array($day, ['saturday', 'sunday'], true);
                    $multiplier = $weekend ? 1.25 : 1;

                    $periods = [
                        ['07:00', $this->toTime(12 * 60 - $turnaround), 1.00],
                        ['12:00', $this->toTime(17 * 60 - $turnaround), 1.20],
                        ['17:00', '23:00', 1.50],
                    ];

                    foreach ($periods as [$start, $end, $periodMultiplier]) {
                        BookingTimeSlot::firstOrCreate(
                            [
                                'sport_id' => $sport->id,
                                'day' => $day,
                                'start_time' => $start,
                                'end_time' => $end,
                            ],
                            [
                                'price' => (int) (round(($basePrice * $multiplier * $periodMultiplier) / 1000) * 1000),
                                'is_active' => true,
                            ],
                        );
                    }
                }
            });
    }

    private function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function basePriceFor(string $sportName): int
    {
        $name = strtolower($sportName);

        return match (true) {
            str_contains($name, 'badminton') => 50000,
            str_contains($name, 'padel') => 150000,
            str_contains($name, 'futsal') => 120000,
            str_contains($name, 'tennis') => 100000,
            str_contains($name, 'basket') => 100000,
            str_contains($name, 'voli') => 90000,
            str_contains($name, 'renang') => 75000,
            default => 75000,
        };
    }
}
