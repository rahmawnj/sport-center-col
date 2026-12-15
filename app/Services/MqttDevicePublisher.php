<?php

namespace App\\Services;

use App\\Models\\Device;
use Illuminate\\Support\\Facades\\Log;
use PhpMqtt\\Client\\Facades\\MQTT;
use RuntimeException;

class MqttDevicePublisher
{
    /**
     * Publish a command to the shared MQTT topic for an active MQTT device.
     *
     * @param  array<string, mixed>  $payload
     */
    public function publish(Device $device, array $payload): void
    {
        if ($device->connection_type !== 'mqtt' || $device->status !== 'active') {
            return;
        }

        $topic = trim((string) config('services.mqtt.topic'));
        if ($topic === '') {
            throw new RuntimeException('The shared MQTT topic is not configured.');
        }

        $message = array_merge($payload, [
            'device_id' => (int) $device->id,
            'device_code' => $device->device_code,
            'sent_at' => now()->toIso8601String(),
        ]);

        $mqtt = null;

        try {
            $mqtt = MQTT::connection();
            $mqtt->publish($topic, json_encode($message, JSON_THROW_ON_ERROR), 1);
            $mqtt->loop(true, true);
        } finally {
            $mqtt?->disconnect();
        }

        Log::info('MQTT message published.', [
            'topic' => $topic,
            'device_id' => $device->id,
            'event' => $message['event'] ?? null,
        ]);
    }
}
