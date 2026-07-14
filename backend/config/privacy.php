<?php

return [
    'privacy_version' => env('PRIVACY_POLICY_VERSION', '2026-07-13'),
    'terms_version' => env('TERMS_VERSION', '2026-07-13'),
    'erasure_confirmation' => 'DELETE',
    'erasure_trash_directory' => '.privacy-erasure',
    'erasure_trash_retention_hours' => (int) env('PRIVACY_ERASURE_TRASH_RETENTION_HOURS', 24),
];
