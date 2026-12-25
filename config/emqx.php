<?php

return [
    // "php" talks to the broker; "fake" simulates it for local demos.
    'transport' => env('EMQX_TRANSPORT', 'php'),
    'host' => env('EMQX_HOST'),
    'port' => (int) env('EMQX_PORT', 8883),
    'scheme' => env('EMQX_SCHEME', 'tls'),
    'client_id' => env('EMQX_BACKEND_CLIENT_ID', 'laravel-reservasi-backend'),
    'username' => env('EMQX_BACKEND_USERNAME'),
    'password' => env('EMQX_BACKEND_PASSWORD'),
    'ca_file' => env('EMQX_CA_FILE'),
    'allowed_ports' => array_map('intval', explode(',', (string) env('EMQX_ALLOWED_PORTS', '8883,1883'))),
    // Comma separated host names or ".suffix" entries. Empty allows any public or local host name.
    'allowed_hosts' => array_filter(array_map('trim', explode(',', (string) env('EMQX_ALLOWED_HOSTS', '')))),
];
