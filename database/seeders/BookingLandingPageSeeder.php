<?php

namespace Database\Seeders;

use App\Models\Sport;
use App\Models\Package;
use App\Models\PackagePricingRule;
use App\Models\Trainer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BookingLandingPageSeeder extends Seeder
{
    /**
     * Seed the existing booking catalog only. This deliberately does not
     * create/alter tables; entry control rules for tripod/face/Qris belong
     * to application logic and cannot be enforced by catalog seed data alone.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $sportData = [
                // has_membership / has_booking / has_session follow each sport's real service model.
                ['name' => 'Padel', 'slug' => 'padel', 'unit_type' => 'court', 'booking_mode' => 'exclusive', 'icon' => '🎾', 'online' => true, 'membership' => false, 'booking' => true, 'session' => false, 'turnaround_minutes' => 5, 'image' => 'https://media.istockphoto.com/id/2163796732/id/foto/lapangan-olahraga-raket-tenis-padel-dan-bola.jpg?s=1024x1024&w=is&k=20&c=LWF--FYUz5_SnR_h94lixIApFqjUbENycdNtZw6yR7k='],
                ['name' => 'Billiard', 'slug' => 'billiard', 'unit_type' => 'table', 'booking_mode' => 'exclusive', 'icon' => '🎱', 'online' => true, 'membership' => false, 'booking' => true, 'session' => false, 'turnaround_minutes' => 5, 'image' => 'https://media.istockphoto.com/id/1370682737/id/foto/sekelompok-anak-muda-datang-untuk-bermain-biliar-dan-di-tangan-muda-ada-tongkat-dan-lapisan.jpg?s=612x612&w=0&k=20&c=a9rBG_wMxIRaV16QNYqYT7VSNLYcn24l9ObOegNkj_g='],
                ['name' => 'Gym', 'slug' => 'gym', 'unit_type' => 'area', 'booking_mode' => 'shared', 'icon' => '🏋️', 'online' => false, 'membership' => true, 'booking' => false, 'session' => true, 'turnaround_minutes' => 5, 'image' => 'https://media.istockphoto.com/id/2202976374/id/foto/gym-modern-dengan-mesin-olahraga.jpg?s=612x612&w=0&k=20&c=NqXq4cAH0JUrHIyjbmjZpqkogSmhBtsH1axcTimi2yU='],
                ['name' => 'Ice Skating', 'slug' => 'ice-skating', 'unit_type' => 'rink', 'booking_mode' => 'shared', 'icon' => '⛸️', 'online' => false, 'membership' => false, 'booking' => false, 'session' => true, 'turnaround_minutes' => 5, 'image' => 'https://media.istockphoto.com/id/530118781/id/foto/arena-hoki-es-dramatis.jpg?s=1024x1024&w=is&k=20&c=QFlBL1zMH2RKiZwAeUR5gpJYJOO4HKnb5LARFGelPgI='],
                ['name' => 'Yoga', 'slug' => 'yoga', 'unit_type' => 'room', 'booking_mode' => 'shared', 'icon' => '🧘', 'online' => true, 'membership' => false, 'booking' => false, 'session' => true, 'turnaround_minutes' => 10, 'image' => 'https://media.istockphoto.com/id/1483989816/id/foto/pria-arab-dewasa-dengan-kuncir-kuda-bermeditasi-di-kelas-yoga.jpg?s=612x612&w=0&k=20&c=DPCX_iFUUvW2-V_X7L8ibQctTicQoDWXRW4bSvVu1p8='],
                ['name' => 'Pilates', 'slug' => 'pilates', 'unit_type' => 'room', 'booking_mode' => 'shared', 'icon' => '🤸', 'online' => true, 'membership' => false, 'booking' => false, 'session' => true, 'turnaround_minutes' => 10, 'image' => 'https://media.istockphoto.com/id/1483989758/id/foto/peserta-kelas-yoga-yang-beragam-melakukan-papan-samping-di-matras-yoga-mereka-di-studio-yoga.jpg?s=612x612&w=0&k=20&c=1TPnOI3D4HKnP9W46u7lJHuEchcY-nSdj0OxDj26oDI='],
                ['name' => 'Spinning', 'slug' => 'spinning', 'unit_type' => 'bike', 'booking_mode' => 'shared', 'icon' => '🚴', 'online' => false, 'membership' => false, 'booking' => false, 'session' => true, 'turnaround_minutes' => 10, 'image' => 'https://media.istockphoto.com/id/820404152/id/foto/merangkul-kekuatan-sepeda.jpg?s=612x612&w=0&k=20&c=Cjy-5mMZGWIDcW88epiqqzCFOqU49ZljcQYllvxjvCw='],
            ];

            // Amenities belong to a venue unit, not to the sport itself.
            $amenitiesBySport = [
                'padel' => ['AC', 'Free WiFi', 'Loker'],
                'billiard' => ['AC', 'Free WiFi'],
                'gym' => ['AC', 'Free WiFi', 'Loker'],
                'ice-skating' => ['Loker'],
                'yoga' => ['AC', 'Free WiFi', 'Loker'],
                'pilates' => ['AC', 'Free WiFi', 'Loker'],
                'spinning' => ['AC', 'Loker'],
            ];

            // Remove legacy amenity rows that older seeds stored as sports.
            Sport::query()
                ->whereIn('slug', ['ac', 'free-wifi', 'loker'])
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')->from('units')->whereColumn('units.sport_id', 'sports.id');
                })
                ->whereDoesntHave('packages')
                ->delete();

            $sportsBySlug = collect($sportData)->mapWithKeys(function (array $data) {
                $attributes = [
                    'name' => $data['name'],
                    'unit_type' => $data['unit_type'],
                    'booking_mode' => $data['booking_mode'],
                    'icon' => $data['icon'],
                    'image' => $data['image'],
                    'is_bookable_online' => $data['online'],
                    'has_membership' => $data['membership'],
                    'has_booking' => $data['booking'],
                    'has_session' => $data['session'],
                    'status' => 'active',
                ];

                // Support existing databases that do not have this optional column.
                if (Schema::hasColumn('sports', 'turnaround_minutes')) {
                    $attributes['turnaround_minutes'] = $data['turnaround_minutes'];
                }

                $sport = Sport::updateOrCreate(
                    ['slug' => $data['slug']],
                    $attributes
                );

                return [$data['slug'] => $sport];
            });

            // Each price rule is [day_type, start_time, end_time, price, priority].
            $sportCatalog = [
                [
                    'name' => 'Padel', 'slug' => 'padel', 'model' => 'per_unit',
                    'open' => '08:00:00', 'close' => '23:00:00',
                    'units' => [
                        ['name' => 'Padel Court A', 'capacity' => 4],
                        ['name' => 'Padel Court B', 'capacity' => 4],
                    ],
                    'packages' => [
                        ['name' => 'Sewa Padel per Jam', 'type' => 'session', 'minutes' => 60, 'days' => null,
                            'rules' => [
                                ['weekday', '08:00', '16:00', 100000, 10],
                                ['weekday', '16:00', '23:00', 150000, 10],
                                ['weekend', '08:00', '16:00', 125000, 10],
                                ['weekend', '16:00', '23:00', 175000, 10],
                            ]],
                        ['name' => 'Padel Promo Happy Hour', 'type' => 'session', 'minutes' => 60, 'days' => null,
                            'rules' => [['all', '10:00', '14:00', 75000, 100]]],
                    ],
                ],
                [
                    'name' => 'Billiard', 'slug' => 'billiard', 'model' => 'per_table',
                    'open' => '10:00:00', 'close' => '23:00:00',
                    'units' => [
                        ['name' => 'Billiard Table 1', 'capacity' => 4],
                        ['name' => 'Billiard Table 2', 'capacity' => 4],
                    ],
                    'packages' => [
                        ['name' => 'Billiard per Jam', 'type' => 'session', 'minutes' => 60, 'days' => null,
                            'rules' => [['all', '10:00', '23:00', 50000, 10]]],
                        ['name' => 'Billiard Promo Siang', 'type' => 'session', 'minutes' => 60, 'days' => null,
                            'rules' => [['weekday', '12:00', '16:00', 35000, 100]]],
                    ],
                ],
                [
                    'name' => 'Gym', 'slug' => 'gym', 'model' => 'per_person',
                    'open' => '06:00:00', 'close' => '22:00:00',
                    'units' => [['name' => 'Gym Floor', 'capacity' => 20]],
                    'packages' => [
                        ['name' => 'Gym Membership 1 Bulan', 'type' => 'membership', 'minutes' => 0, 'days' => 30,
                            'rules' => [['all', null, null, 250000, 10]]],
                        ['name' => 'Gym Membership 2 Bulan', 'type' => 'membership', 'minutes' => 0, 'days' => 60,
                            'rules' => [['all', null, null, 475000, 10]]],
                        ['name' => 'Gym Membership 3 Bulan', 'type' => 'membership', 'minutes' => 0, 'days' => 90,
                            'rules' => [['all', null, null, 675000, 10]]],
                        ['name' => 'Gym Membership 6 Bulan', 'type' => 'membership', 'minutes' => 0, 'days' => 180,
                            'rules' => [['all', null, null, 1200000, 10]]],
                        ['name' => 'Gym Membership 9 Bulan', 'type' => 'membership', 'minutes' => 0, 'days' => 270,
                            'rules' => [['all', null, null, 1650000, 10]]],
                        ['name' => 'Gym Membership 12 Bulan', 'type' => 'membership', 'minutes' => 0, 'days' => 365,
                            'rules' => [['all', null, null, 2000000, 10]]],
                        ['name' => 'Gym Iuran Harian', 'type' => 'entry', 'minutes' => 60, 'days' => null,
                            'rules' => [['all', null, null, 50000, 10]]],
                        ['name' => 'Gym Akses Jam Tertentu Harian', 'type' => 'entry', 'minutes' => 60, 'days' => null,
                            'rules' => [['all', '06:00', '10:00', 30000, 20]]],
                    ],
                ],
                [
                    'name' => 'Ice Skating', 'slug' => 'ice-skating', 'model' => 'per_unit',
                    'open' => '09:00:00', 'close' => '22:00:00',
                    'units' => [['name' => 'Ice Rink', 'capacity' => 30]],
                    'packages' => [
                        ['name' => 'Ice Skating per Jam', 'type' => 'entry', 'minutes' => 60, 'days' => null,
                            'rules' => [
                                ['weekday', '10:00', '22:00', 80000, 10],
                                ['weekend', '09:00', '22:00', 100000, 10],
                            ]],
                        ['name' => 'Ice Skating Unlimited 1x Masuk', 'type' => 'entry', 'minutes' => 60, 'days' => null,
                            'rules' => [['all', '09:00', '22:00', 120000, 20]]],
                        ['name' => 'Ice Skating Paket Jam Tertentu', 'type' => 'entry', 'minutes' => 120, 'days' => null,
                            'rules' => [['all', '18:00', '20:00', 150000, 50]]],
                    ],
                ],
                [
                    'name' => 'Yoga', 'slug' => 'yoga', 'model' => 'per_trainer_session',
                    'open' => '08:00:00', 'close' => '20:00:00',
                    'units' => [['name' => 'Yoga Studio', 'capacity' => 20]],
                    'packages' => [
                        ['name' => 'Yoga Member Paket 8 Sesi', 'type' => 'membership', 'minutes' => 60, 'days' => 30,
                            'rules' => [['all', null, null, 500000, 10]]],
                    ],
                ],
                [
                    'name' => 'Pilates', 'slug' => 'pilates', 'model' => 'per_trainer_session',
                    'open' => '08:00:00', 'close' => '20:00:00',
                    'units' => [['name' => 'Pilates Studio', 'capacity' => 12]],
                    'packages' => [
                        ['name' => 'Pilates Member Paket 8 Sesi', 'type' => 'membership', 'minutes' => 60, 'days' => 30,
                            'rules' => [['all', null, null, 700000, 10]]],
                    ],
                ],
                [
                    'name' => 'Spinning', 'slug' => 'spinning', 'model' => 'per_unit',
                    'open' => '08:00:00', 'close' => '21:00:00',
                    'units' => [['name' => 'Spinning Studio', 'capacity' => 20]],
                    'packages' => [
                        ['name' => 'Spinning 1x Masuk Ruang', 'type' => 'entry', 'minutes' => 60, 'days' => null,
                            'rules' => [['all', '08:00', '21:00', 50000, 10]]],
                    ],
                ],
            ];

            foreach ($sportCatalog as $sport) {
                // Booking and walk-in use units as bookable units.
                foreach ($sport['units'] as $unitData) {
                    $venueQuery = DB::table('units')
                        ->where('sport_id', $sportsBySlug[$sport['slug']]->id)
                        ->where('name', $unitData['name']);

                    $venueAttributes = [
                        'status' => 'available',
                        'booking_mode' => $sport['model'] === 'per_unit' && in_array($sport['slug'], ['padel', 'billiard'], true) ? 'exclusive' : 'shared',
                        'amenities' => json_encode($amenitiesBySport[$sport['slug']] ?? []),
                        'updated_at' => now(),
                    ];

                    if ($venueQuery->exists()) {
                        // Preserve admin capacity edits, except the seeded Spinning limit.
                        if ($sport['slug'] === 'spinning') {
                            $venueAttributes['capacity'] = 20;
                        }
                        $venueQuery->update($venueAttributes);
                    } else {
                        DB::table('units')->insert(array_merge(
                            [
                                'sport_id' => $sportsBySlug[$sport['slug']]->id,
                                'name' => $unitData['name'],
                                'capacity' => $unitData['capacity'] ?? null,
                                'created_at' => now(),
                            ],
                            $venueAttributes
                        ));
                    }
                }

                // Reconcile stale venue units from older seed data per sport.
                $expectedUnitNames = collect($sport['units'])->pluck('name')->all();
                $staleVenues = DB::table('units')
                    ->where('sport_id', $sportsBySlug[$sport['slug']]->id)
                    ->whereNotIn('name', $expectedUnitNames)
                    ->get();

                foreach ($staleVenues as $staleVenue) {
                    $hasBookings = DB::table('transaction_bookings')->where('unit_id', $staleVenue->id)->exists();

                    if ($hasBookings) {
                        DB::table('units')->where('id', $staleVenue->id)->update([
                            'status' => 'inactive',
                            'updated_at' => now(),
                        ]);
                    } else {
                        DB::table('units')->where('id', $staleVenue->id)->delete();
                    }
                }

                foreach ($sport['packages'] as $packageData) {
                    $package = Package::updateOrCreate(
                        ['sport_id' => $sportsBySlug[$sport['slug']]->id, 'name' => $packageData['name']],
                        [
                            'type' => $packageData['type'],
                            'duration_minutes' => $packageData['minutes'] ?? 60,
                            'duration_days' => $packageData['days'],
                            'price' => $packageData['type'] === 'membership'
                                ? (float) ($packageData['rules'][0][3] ?? 0)
                                : 0,
                        ]
                    );

                    if ($packageData['type'] === 'membership') {
                        // Membership memakai satu harga tetap di packages.price.
                        // Tidak membuat package_pricing_rules untuk membership.
                        continue;
                    }

                    foreach ($packageData['rules'] as [$dayType, $start, $end, $price, $priority]) {
                        PackagePricingRule::updateOrCreate(
                            [
                                'package_id' => $package->id,
                                'day_type' => $dayType,
                                'start_time' => $start,
                                'end_time' => $end,
                                'priority' => $priority,
                            ],
                            [
                                'date_start' => null,
                                'date_end' => null,
                                'price' => $price,
                            ]
                        );
                    }
                }
            }

            // Membership hanya tersedia untuk Gym. Pertahankan tepat enam
            // paket aktif yang didefinisikan di katalog seed.
            $gymMembershipNames = [
                'Gym Membership 1 Bulan',
                'Gym Membership 2 Bulan',
                'Gym Membership 3 Bulan',
                'Gym Membership 6 Bulan',
                'Gym Membership 9 Bulan',
                'Gym Membership 12 Bulan',
            ];

            Package::query()
                ->where('type', 'membership')
                ->whereHas('sport', fn ($query) => $query->where('slug', 'gym'))
                ->whereNotIn('name', $gymMembershipNames)
                ->whereDoesntHave('userMemberships')
                ->delete();

            // Paket membership olahraga lain dihapus jika belum pernah dibeli.
            // Paket yang sudah terikat member dipertahankan untuk histori.
            Package::query()
                ->where('type', 'membership')
                ->whereHas('sport', fn ($query) => $query->where('slug', '!=', 'gym'))
                ->whereDoesntHave('userMemberships')
                ->delete();

            // Bersihkan aturan harga lama milik membership. Harga membership
            // sekarang hanya disimpan pada packages.price.
            PackagePricingRule::query()
                ->whereHas('package', fn ($query) => $query->where('type', 'membership'))
                ->delete();

            // Controllers: one per unit for Padel/Billiard, one per sport for Gym/Ice Skating.
            // Only Gym and Ice Skating use API; other seeded controllers use MQTT.
            $devicePlan = [
                'padel' => ['per_unit' => true, 'connection_type' => 'mqtt', 'type' => 'qrcode'],
                'billiard' => ['per_unit' => true, 'connection_type' => 'mqtt', 'type' => 'qrcode'],
                'gym' => ['per_unit' => false, 'connection_type' => 'api', 'type' => 'faceid'],
                'ice-skating' => ['per_unit' => false, 'connection_type' => 'api', 'type' => 'qrcode'],
            ];

            foreach ($devicePlan as $slug => $plan) {
                $sport = $sportsBySlug[$slug] ?? null;

                if (! $sport) {
                    continue;
                }

                $prefix = strtoupper(str_replace('-', '', $slug));

                if ($plan['per_unit']) {
                    $units = DB::table('units')
                        ->where('sport_id', $sport->id)
                        ->orderBy('name')
                        ->get();

                    foreach ($units as $index => $unit) {
                        $code = $prefix.'-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);

                        DB::table('devices')->updateOrInsert(
                            ['device_code' => $code],
                            [
                                'sport_id' => $sport->id,
                                'unit_id' => $unit->id,
                                'name' => $unit->name.' Controller',
                                'type' => $plan['type'],
                                'connection_type' => $plan['connection_type'],
                                'status' => 'active',
                            ]
                        );
                    }

                    continue;
                }

                $code = $prefix.'-01';

                DB::table('devices')->updateOrInsert(
                    ['device_code' => $code],
                    [
                        'sport_id' => $sport->id,
                        'unit_id' => null,
                        'name' => $sport->name.' Controller',
                        'type' => $plan['type'],
                        'connection_type' => $plan['connection_type'],
                        'status' => 'active',
                    ]
                );
            }

            foreach ([
                ['name' => 'Coach Padel 1', 'specialty' => 'Padel', 'sport' => 'padel'],
                ['name' => 'Coach Gym 1', 'specialty' => 'Personal Training', 'sport' => 'gym'],
                ['name' => 'Instruktur Yoga', 'specialty' => 'Yoga', 'sport' => 'yoga'],
                ['name' => 'Instruktur Pilates', 'specialty' => 'Pilates', 'sport' => 'pilates'],
                ['name' => 'Instruktur Spinning', 'specialty' => 'Spinning', 'sport' => 'spinning'],
            ] as $trainerData) {
                $trainer = Trainer::updateOrCreate(
                    ['name' => $trainerData['name']],
                    ['specialty' => $trainerData['specialty']]
                );

                // Keep demo trainers connected to their sport through sport_trainer.
                if (isset($sportsBySlug[$trainerData['sport']])) {
                    $trainer->sports()->syncWithoutDetaching([$sportsBySlug[$trainerData['sport']]->id]);
                }
            }
        });
    }
}
