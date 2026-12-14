<?php

namespace App\Console\Commands;

use App\Models\Device;
use Illuminate\Console\Command;
use PhpMqtt\Client\Facades\MQTT;
use Throwable;

class TestMqttPublish extends Command
{
    protected $signature = 'mqtt:test-publish
        {deviceCode=PADEL-01 : Device code stored in the devices table}
        {--member=MBR001 : Dummy member code to include in the test payload}
        {--action=access : Action sent to the device}
        {--topic= : Override the MQTT topic}';

    protected $description = 'Publish a dummy access message to the configured MQTT broker';

    public function handle(): int
    {
        $device = Device::query()
            ->where('device_code', $this->argument('deviceCode'))
            ->where('connection_type', 'mqtt')
            ->where('status', 'active')
            ->first();

        $topic = $this->option('topic') ?: $device?->mqtt_topic;

        if (! $topic) {
            $this->error('MQTT topic not found. Check the device code or pass --topic=');

            return self::FAILURE;
        }

        $payload = [
            'event' => 'access.test',
            'device_code' => $device?->device_code ?? $this->argument('deviceCode'),
            'member_code' => $this->option('member'),
            'action' => $this->option('action'),
            'source' => 'laravel-artisan-test',
            'sent_at' => now()->toIso8601String(),
        ];

        $mqtt = null;

        try {
            $mqtt = MQTT::connection();
            $mqtt->publish($topic, json_encode($payload, JSON_THROW_ON_ERROR), 1);
            $mqtt->loop(true, true);
            $mqtt->disconnect();

            $this->info('MQTT message published successfully.');
            $this->line('Topic: '.$topic);
            $this->line('Payload: '.json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            try {
                $mqtt?->disconnect();
            } catch (Throwable) {
                // Preserve the original connection/publish error.
            }

            $this->error('MQTT publish failed: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
