<?php

$origins = 'https://easy-rent-gamma.vercel.app,https://frontend-production-13cd.up.railway.app,https://easyrent.vip';
if (in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)) {
    $origins .= ',http://localhost:3000';
}

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', env('CORS_ALLOWED_ORIGINS', $origins))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
