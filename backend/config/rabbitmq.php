<?php

return [
    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => (int) env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),
    'vhost' => env('RABBITMQ_VHOST', '/'),
    'exchange' => env('RABBITMQ_DOMAIN_EXCHANGE', 'delo_hub.domain'),
    'connection_timeout' => (float) env('RABBITMQ_CONNECTION_TIMEOUT', 3.0),
    'read_timeout' => (float) env('RABBITMQ_READ_TIMEOUT', 5.0),
    'write_timeout' => (float) env('RABBITMQ_WRITE_TIMEOUT', 5.0),
    'confirm_timeout' => (float) env('RABBITMQ_CONFIRM_TIMEOUT', 5.0),
    'heartbeat' => (int) env('RABBITMQ_HEARTBEAT', 0),
    'keepalive' => (bool) env('RABBITMQ_KEEPALIVE', false),
    'connection_name' => env('RABBITMQ_CONNECTION_NAME', 'delo-hub-outbox'),
    'tls' => [
        'enabled' => (bool) env('RABBITMQ_TLS', false),
        'verify_peer' => (bool) env('RABBITMQ_TLS_VERIFY_PEER', true),
        'verify_peer_name' => (bool) env('RABBITMQ_TLS_VERIFY_PEER_NAME', true),
        'ca_file' => env('RABBITMQ_TLS_CA_FILE'),
        'certificate_file' => env('RABBITMQ_TLS_CERT_FILE'),
        'private_key_file' => env('RABBITMQ_TLS_KEY_FILE'),
        'private_key_passphrase' => env('RABBITMQ_TLS_KEY_PASSPHRASE'),
    ],
];
