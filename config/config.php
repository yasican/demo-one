<?php

$required = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS', 'BASTION_SECRET', 'ADMIN_DEFAULT_PASSWORD'];
$missing = [];
foreach ($required as $key) {
    $value = getenv($key);
    if ($value === false || $value === '') {
        $missing[] = $key;
    }
}
if ($missing) {
    http_response_code(500);
    exit('Missing required environment variables: ' . implode(', ', $missing)
        . '. Please configure .env from .env.example before starting.');
}

return [
    'db' => [
        'host' => getenv('DB_HOST'),
        'port' => (int)getenv('DB_PORT'),
        'name' => getenv('DB_NAME'),
        'user' => getenv('DB_USER'),
        'pass' => getenv('DB_PASS'),
    ],
    'secret' => getenv('BASTION_SECRET'),
    'admin_password' => getenv('ADMIN_DEFAULT_PASSWORD'),
    'ws_port' => 8081,
];
