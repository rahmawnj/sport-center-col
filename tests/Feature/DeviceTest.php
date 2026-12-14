<?php

use App\Models\Device;
use App\Models\Sport;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates, updates and deletes a device for a sport', function () {
    $adminRole = Role::firstOrCreate(['name' => 'Superadmin']);
    $user = User::factory()->create(['role_id' => $adminRole->id]);

    $sport = Sport::create([
        'name' => 'Gym',
        'slug' => 'gym',
        'is_bookable_online' => true,
        'turnaround_minutes' => 5,
        'status' => 'active',
    ]);

    $this->actingAs($user)->post("/admin/sports/{$sport->id}/devices", [
        'name' => 'Sensor Pintu',
        'type' => 'RFID Reader',
        'device_code' => 'SN-001',
        'status' => 'active',
    ])->assertRedirect();

    $device = Device::sole();

    expect($device->name)->toBe('Sensor Pintu');
    expect($device->sport_id)->toBe($sport->id);

    $this->actingAs($user)->put("/admin/devices/{$device->id}", [
        'name' => 'Sensor Pintu (update)',
        'status' => 'maintenance',
    ])->assertRedirect();

    expect($device->fresh()->name)->toBe('Sensor Pintu (update)');
    expect($device->fresh()->status)->toBe('maintenance');

    $this->actingAs($user)->delete("/admin/devices/{$device->id}")->assertRedirect();

    expect(Device::count())->toBe(0);
});
