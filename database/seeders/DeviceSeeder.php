<?php

namespace Database\\Seeders;

use App\\Models\\Sport;
use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Facades\\DB;

class DeviceSeeder extends Seeder
{
    /**
     * Seed master access devices and their connection types.
     * Only Gym and Ice Skating use the HTTP API; other seeded controllers use MQTT.
     */
    public function run(): void
    {
        $devicePlan = [
            'padel' => ['per_unit' => true, 'connection_type' => 'mqtt'],
            'billiard' => ['per_unit' => true, 'connection_type' => 'mqtt'],
            'gym' => ['per_unit' => false, 'connection_type' => 'api'],
            'ice-skating' => ['per_unit' => false, 'connection_type' => 'api'],
        ];

        foreach ($devicePlan as $slug => $plan) {
            $sport = Sport::query()->where('slug', $slug)->first();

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
                            'type' => 'controller',
                            'connection_type' => $plan['connection_type'],
                            'mqtt_topic' => $plan['connection_type'] === 'mqtt'
                                ? 'sportcenter/'.$code.'/command'
                                : null,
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
                    'type' => 'controller',
                    'connection_type' => $plan['connection_type'],
                    'mqtt_topic' => $plan['connection_type'] === 'mqtt'
                        ? 'sportcenter/'.$code.'/command'
                        : null,
                    'status' => 'active',
                ]
            );
        }
    }
}
