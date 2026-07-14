<?php

return [
    'enabled' => (bool) env('ELASTICSEARCH_ENABLED', true),
    'url' => env('ELASTICSEARCH_URL', env('ELASTICSEARCH_HOST', 'http://elasticsearch:9200')),
    'username' => env('ELASTICSEARCH_USERNAME'),
    'password' => env('ELASTICSEARCH_PASSWORD'),
    'verify_tls' => (bool) env('ELASTICSEARCH_VERIFY_TLS', true),
    'ca_bundle' => env('ELASTICSEARCH_CA_BUNDLE'),
    'index' => env('ELASTICSEARCH_JOB_INDEX', 'delo_hub_jobs'),
    'candidate_limit' => (int) env('ELASTICSEARCH_CANDIDATE_LIMIT', 500),
    'connect_timeout_seconds' => (int) env('ELASTICSEARCH_CONNECT_TIMEOUT', 1),
    'timeout_seconds' => (int) env('ELASTICSEARCH_TIMEOUT', 2),
    'shards' => (int) env('ELASTICSEARCH_SHARDS', 1),
    'replicas' => (int) env('ELASTICSEARCH_REPLICAS', 0),
];
