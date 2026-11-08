<?php
// Local development only (docker-compose.yml). Never use these values on a real server.
return [
    'site_url' => 'http://localhost:8088',
    'base_path' => '',
    'require_https' => false,
    'db' => [
        'dsn' => 'mysql:host=db;dbname=blackbox;charset=utf8mb4',
        'user' => 'blackbox',
        'password' => 'blackbox-dev',
    ],
    'secret_key' => 'ZGV2LW9ubHktc2VjcmV0LWtleS0zMi1ieXRlcyEhISE=',
    'trust_proxy' => false,
    'debug' => true,
    'mail' => [
        'transport' => 'smtp', 'host' => 'mail', 'port' => 1025, 'encryption' => 'none',
        'from' => 'no-reply@blackbox.test', 'from_name' => 'BlackBox (dev)',
    ],
    'session_path' => '/tmp/blackbox-sessions',
    'log_file' => '/tmp/blackbox-error.log',
];
