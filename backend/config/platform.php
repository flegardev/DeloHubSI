<?php

return [
    'settings' => [
        'support_email' => [
            'rules' => ['required', 'email:rfc', 'max:255'],
            'default' => 'support@delohub.si',
            'public' => true,
        ],
        'maintenance_banner' => [
            'rules' => ['nullable', 'string', 'max:300'],
            'default' => null,
            'public' => true,
        ],
        'job_default_expiry_days' => [
            'rules' => ['required', 'integer', 'min:7', 'max:180'],
            'default' => 30,
            'public' => false,
        ],
        'max_active_job_alerts' => [
            'rules' => ['required', 'integer', 'min:1', 'max:50'],
            'default' => 20,
            'public' => false,
        ],
        'application_retention_days' => [
            'rules' => ['required', 'integer', 'min:90', 'max:3650'],
            'default' => 730,
            'public' => false,
        ],
    ],
];
