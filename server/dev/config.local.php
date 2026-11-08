<?php
// Local development with PHP's built-in server and a MariaDB on port 3307 (see DEPLOY.md, "Local testing").
// Never use these values on a real server.
return [
    'base_path' => '',
    'require_https' => false,
    'db' => [
        'dsn' => 'mysql:host=127.0.0.1;port=3307;dbname=blackbox;charset=utf8mb4',
        'user' => 'blackbox',
        'password' => 'blackbox-dev',
    ],
    'secret_key' => 'ZGV2LW9ubHktc2VjcmV0LWtleS0zMi1ieXRlcyEhISE=',
    'trust_proxy' => false,
    'debug' => true,
    'session_path' => sys_get_temp_dir() . '/blackbox-sessions',
    'log_file' => sys_get_temp_dir() . '/blackbox-error.log',
];
