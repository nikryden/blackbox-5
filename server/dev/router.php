<?php
// Router for PHP's built-in web server, standing in for Apache + .htaccess when Docker is not available:
//   php -S 127.0.0.1:8088 server/dev/router.php
// Like https://blackbox5.nrc-gbg.se: the site is the root of its own domain.
// BLACKBOX_PUBLIC / BLACKBOX_CONFIG can point to another web folder / config (used by the setup tests).
declare(strict_types=1);

$public = getenv('BLACKBOX_PUBLIC') ?: dirname(__DIR__) . '/public';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

putenv('BLACKBOX_PRIVATE=' . dirname(__DIR__) . '/private');
if (!getenv('BLACKBOX_CONFIG')) {
    putenv('BLACKBOX_CONFIG=' . __DIR__ . '/config.local.php');
}

if ($path === '/setup.php') {
    if (!is_file($public . '/setup.php')) {
        http_response_code(404);
        echo 'Not found';
        return true;
    }
    $_SERVER['SCRIPT_NAME'] = '/setup.php';
    require $public . '/setup.php';
    return true;
}

// Versioned addresses of styles and scripts, like .htaccess: /assets/v<n>/x is /assets/x.
$path = preg_replace('#^/assets/v[0-9]+/#', '/assets/', $path);
$file = realpath($public . $path);
$assets = realpath($public . '/assets');
if ($file !== false && $assets !== false && is_file($file) && str_starts_with($file, $assets)) {
    $types = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png'];
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    return true;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require $public . '/index.php';
return true;
