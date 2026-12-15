<?php

declare(strict_types=1);

use PhpMqtt\\Client\\MqttClient;
use PhpMqtt\\Client\\Repositories\\MemoryRepository;

// Empty values in .env are returned as empty strings by Laravel's env() helper.
// The MQTT client interprets a blank username as an invalid authentication value,
// so normalize blank credentials to null to disable authentication on public brokers.
$mqttUsername = trim((string) env('MQTT_AUTH_USERNAME', ''));
$mqttPassword = env('MQTT_AUTH_PASSWORD');
$mqttPassword = is_string($mqttPassword) && trim($mqttPassword) !== ''
    ? $mqttPassword
    : null;

return [
    'default_connection' => 'default',

    'connections' => [
        'default' => [
            'host' => env('MQTT_HOST', 'broker.emqx.io'),
            'port' => (int) env('MQTT_PORT', 1883),
            'protocol' => MqttClient::MQTT_3_1_1,
            'client_id' => env('MQTT_CLIENT_ID'),
            'use_clean_session' => true,
            'enable_logging' => true,
            'log_channel' => env('MQTT_LOG_CHANNEL'),
            'repository' => MemoryRepository::class,
            'connection_settings' => [
                'tls' => [
                    'enabled' => (bool) env('MQTT_TLS_ENABLED', false),
                    'allow_self_signed_certificate' => false,
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'ca_file' => null,
                    'ca_path' => null,
                    'client_certificate_file' => null,
                    'client_certificate_key_file' => null,
                    'client_certificate_key_passphrase' => null,
                    'alpn' => null,
                ],
                'auth' => [
                    'username' => $mqttUsername !== '' ? $mqttUsername : null,
                    'password' => $mqttPassword,
                ],
                'last_will' => [
                    'topic' => null,
                    'message' => null,
                    'quality_of_service' => 0,
                    'retain' => false,
                ],
                'connect_timeout' => 10,
                'socket_timeout' => 5,
                'resend_timeout' => 10,
                'keep_alive_interval' => 10,
                'auto_reconnect' => [
                    'enabled' => false,
                    'max_reconnect_attempts' => 3,
                    'delay_between_reconnect_attempts' => 0,
                ],
            ],
        ],
    ],
];
