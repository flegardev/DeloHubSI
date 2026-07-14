<?php

return [
    'frontend_url' => env('FRONTEND_URL', env('APP_URL', 'http://localhost')),
    'ttl_hours' => (int) env('COMPANY_INVITATION_TTL_HOURS', 168),
    'max_active_per_company' => 25,
];
