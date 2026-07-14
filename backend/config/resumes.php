<?php

return [
    'disk' => env('RESUME_DISK', 'local'),
    'max_kilobytes' => (int) env('RESUME_MAX_KILOBYTES', 5120),
    'download_ttl_minutes' => (int) env('RESUME_DOWNLOAD_TTL_MINUTES', 5),
    'scanner' => [
        'host' => env('CLAMAV_HOST', 'clamav'),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'connect_timeout_seconds' => (float) env('CLAMAV_CONNECT_TIMEOUT', 3),
        'read_timeout_seconds' => (int) env('CLAMAV_READ_TIMEOUT', 30),
        'chunk_bytes' => (int) env('CLAMAV_CHUNK_BYTES', 8192),
        'retry_batch_size' => (int) env('RESUME_SCAN_RETRY_BATCH_SIZE', 100),
        'maximum_attempts' => (int) env('RESUME_SCAN_MAXIMUM_ATTEMPTS', 6),
    ],
    'allowed_mime_types' => [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ],
];
