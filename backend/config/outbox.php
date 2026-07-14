<?php

return [
    'batch_size' => (int) env('DOMAIN_OUTBOX_BATCH_SIZE', 100),
    'stale_reservation_seconds' => (int) env('DOMAIN_OUTBOX_STALE_RESERVATION_SECONDS', 300),
    'max_backoff_seconds' => (int) env('DOMAIN_OUTBOX_MAX_BACKOFF_SECONDS', 300),
    'retention_days' => (int) env('DOMAIN_OUTBOX_RETENTION_DAYS', 30),
];
