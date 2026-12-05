<?php

use App\Support\CorsOriginConfiguration;

$localOrigins = 'http://localhost:3000,http://127.0.0.1:3000,http://192.168.0.102:5173';
$defaultOrigins = in_array((string) env('APP_ENV', 'production'), ['local', 'testing'], true) ? $localOrigins : '';

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => CorsOriginConfiguration::parse((string) env('CORS_ALLOWED_ORIGINS', $defaultOrigins)),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,
];
