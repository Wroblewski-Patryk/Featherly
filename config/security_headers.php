<?php

$viteDevelopmentOrigins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env(
        'FEATHERLY_CSP_VITE_DEV_SERVER_ORIGINS',
        'http://localhost:5173,ws://localhost:5173,http://127.0.0.1:5173,ws://127.0.0.1:5173',
    )),
)));

return [
    'sentry_dsn' => env('VITE_SENTRY_DSN'),
    'vite_development_origins' => $viteDevelopmentOrigins,
];
