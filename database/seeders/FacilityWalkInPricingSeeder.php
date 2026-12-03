<?php

namespace Database\Seeders;

use App\Models\Facility;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FacilityWalkInPricingSeeder extends Seeder
{
    /**
     * Default Walk-in rates for every operating day.
     *
     * Regular and promo rates are stored as separate time windows.
     * Running this seeder repeatedly updates the same rules instead of
     * creating duplicates.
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

        // Amounts follow the existing BookingLandingPageSeeder catalog.
        // Yoga and Pilates use the existing 8-session package price / 8
        // as the walk-in reference rate.
        $pricing = [
            'padel' => [
                'regular' => [
                    ['start' => '08:00:00', 'end' => '16:00:00', 'weekday' => 100000, 'weekend' => 125000],
                    ['start' => '16:00:00', 'end' => '23:00:00', 'weekday' => 150000, 'weekend' => 175000],
                ],
                'promo' => [
                    ['start' => '10:00:00', 'end' => '14:00:00', 'weekday' => 75000, 'weekend' => 90000],
                ],
            ],
            'billiard' => [
                'regular' => [
                    ['start' => '10:00:00', 'end' => '23:00:00', 'weekday' => 50000, 'weekend' => 50000],
                ],
                'promo' => [
                    ['start' => '12:00:00', 'end' => '16:00:00', 'weekday' => 35000, 'weekend' => 35000],
                ],
            ],
            'gym' => [
                'regular' => [
                    ['start' => '06:00:00', 'end' => '22:00:00', 'weekday' => 50000, 'weekend' => 50000],
                ],
                'promo' => [
                    ['start' => '10:00:00', 'end' => '14:00:00', 'weekday' => 35000, 'weekend' => 35000],
                ],
            ],
            'ice-skating' => [
                'regular' => [
                    ['start' => '09:00:00', 'end' => '22:00:00', 'weekday' => 80000, 'weekend' => 100000],
                ],
                'promo' => [
                    ['start' => '13:00:00', 'end' => '16:00:00', 'weekday' => 60000, 'weekend' => 75000],
                ],
            ],
            'yoga' => [
                'regular' => [
                    ['start' => '08:00:00', 'end' => '20:00:00', 'weekday' => 62500, 'weekend' => 62500],
                ],
                'promo' => [
                    ['start' => '10:00:00', 'end' => '13:00:00', 'weekday' => 50000, 'weekend' => 50000],
                ],
            ],
            'pilates' => [
                'regular' => [
                    ['start' => '08:00:00', 'end' => '20:00:00', 'weekday' => 87500, 'weekend' => 87500],
                ],
                'promo' => [
                    ['start' => '10:00:00', 'end' => '13:00:00', 'weekday' => 70000, 'weekend' => 70000],
                ],
            ],
            'spinning' => [
                'regular' => [
                    ['start' => '08:00:00', 'end' => '21:00:00', 'weekday' => 50000, 'weekend' => 50000],
                ],
                'promo' => [
                    ['start' => '10:00:00', 'end' => '14:00:00', 'weekday' => 35000, 'weekend' => 35000],
                ],
            ],
        ];

        DB::transaction(function () use ($days, $pricing): void {
            $facilities = Facility::query()
                ->whereIn('slug', array_keys($pricing))
                ->get()
                ->keyBy('slug');

            $missing = array_values(array_diff(array_keys($pricing), $facilities->keys()->all()));

            if ($missing !== []) {
                throw new RuntimeException(
                    'Fasilitas Walk-in belum ditemukan. Jalankan BookingLandingPageSeeder terlebih dahulu: '
                    .implode(', ', $missing)
                );
            }

            foreach ($pricing as $slug => $types) {
                $facility = $facilities[$slug];

                $facility->forceFill(['has_walk_in' => true])->save();

                foreach ($days as $day) {
                    $isWeekend = in_array($day, ['saturday', 'sunday'], true);

                    foreach ($types as $type => $periods) {
                        foreach ($periods as $period) {
                            $facility->walkInPricingRules()->updateOrCreate(
                                [
                                    'day_of_week' => $day,
                                    'pricing_type' => $type,
                                    'start_time' => $period['start'],
                                    'end_time' => $period['end'],
                                ],
                                [
                                    'price' => $isWeekend ? $period['weekend'] : $period['weekday'],
                                    'min_duration_minutes' => 60,
                                    'duration_threshold_minutes' => null,
                                    'max_duration_minutes' => null,
                                    'discount_type' => null,
                                    'discount_value' => null,
                                    'is_active' => true,
                                ]
                            );
                        }
                    }
                }
            }
        });
    }
}
