<?php

namespace App\\Console\\Commands;

use App\\Models\\Device;
use App\\Services\\MqttDevicePublisher;
use Illuminate\\Console\\Command;
use Throwable;

class TestMqttPublish extends Command
{
    protected $signature = 'mqtt:test-publish
        {deviceCode=PADEL-01 : Device code stored in the devices table}
        {--member=MBR001 : Dummy member code to include in the test payload}
        {--action=access : Action sent to the device}';

    protected $description = 'Publish a dummy access message to the configured MQTT broker';

    public function handle(MqttDevicePublisher $publisher): int
    {
        $device = Device::query()
            ->where('device_code', $this->argument('deviceCode'))
            ->where('connection_type', 'mqtt')
            ->where('status', 'active')
            ->first();

        if (! $device) {
            $this->error('Active MQTT device not found.');

            return self::FAILURE;
        }

        try {
            $publisher->publish($device, [
                'event' => 'access.test',
                'member_code' => $this->option('member'),
                'action' => $this->option('action'),
                'source' => 'laravel-artisan-test',
            ]);

            $this->info('MQTT message published successfully.');
            $this->line('Topic: '.config('services.mqtt.topic'));
            $this->line('Device ID: '.$device->id);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('MQTT publish failed: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
