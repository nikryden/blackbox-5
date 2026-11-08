<?php
// Normally you don't need this file: the setup page (https://blackbox5.nrc-gbg.se/setup.php) writes config.php.
// To configure by hand instead: copy this to config.php (same folder, never inside the web folder) and fill it in.
// Generate secret_key with:  php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
return [
    // The public address of the site (used in e-mail links).
    'site_url' => 'https://blackbox5.nrc-gbg.se',

    // URL path of the site: '' when it is the root of its own domain (https://blackbox5.nrc-gbg.se).
    'base_path' => '',

    // Redirect/refuse plain HTTP. Keep true in production.
    'require_https' => true,

    // MariaDB connection (one.com control panel -> PHP & database settings).
    'db' => [
        'dsn' => 'mysql:host=DBHOST;port=3306;dbname=DBNAME;charset=utf8mb4',
        'user' => 'DBUSER',
        'password' => 'DBPASSWORD',
    ],

    // 32 random bytes, base64. Encrypts the admins' 2FA secrets. Do not change or lose it after setup.
    'secret_key' => 'CHANGE-ME-base64-32-bytes',

    // Set to true only if the site is behind a proxy that sets X-Forwarded-For / X-Forwarded-Proto.
    'trust_proxy' => false,

    // Show error details (never in production).
    'debug' => false,

    // E-mail (account confirmation, password reset). one.com: create a mailbox such as no-reply@your-domain,
    // then use host send.one.com, port 465, encryption ssl and that mailbox's address and password.
    // transport: 'smtp', 'mail' (PHP mail()) or 'log' (writes .eml files to log_dir; testing only).
    'mail' => [
        'transport' => 'smtp',
        'host' => 'send.one.com',
        'port' => 465,
        'encryption' => 'ssl',
        'username' => 'no-reply@example.com',
        'password' => 'MAILBOX-PASSWORD',
        'from' => 'no-reply@example.com',
        'from_name' => 'BlackBox',
    ],

    // Sessions and the error log (outside the web folder).
    'session_path' => __DIR__ . '/sessions',
    'log_file' => __DIR__ . '/logs/error.log',
];
