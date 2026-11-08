<?php
// Front controller. All code and the config live outside the web root (see DEPLOY.md);
// this file only finds them and hands over the request.
declare(strict_types=1);

const BLACKBOX_PUBLIC = __DIR__;

$candidates = [
    getenv('BLACKBOX_PRIVATE') ?: '',
    __DIR__ . '/../../httpd.private/blackbox', // one.com: httpd.www/<site folder> -> httpd.private/blackbox
    __DIR__ . '/../httpd.private/blackbox',    // one.com: site in httpd.www itself
    __DIR__ . '/../private',                   // repository layout (local development)
];
foreach ($candidates as $dir) {
    if ($dir === '' || !is_file($dir . '/bootstrap.php')) {
        continue;
    }
    // Not configured yet: send the visitor to the first-time setup page.
    $config = getenv('BLACKBOX_CONFIG') ?: $dir . '/config.php';
    if (!is_file($config)) {
        if (is_file(__DIR__ . '/setup.php')) {
            $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
            // ../.htaccess serves public/ at the root: the address has no /public in it.
            $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
            if ($base !== '' && !str_starts_with($path . '/', $base . '/')) {
                $base = rtrim(dirname($base), '/');
            }
            header('Location: ' . $base . '/setup.php', true, 302);
            return;
        }
        break;
    }
    $app = require $dir . '/bootstrap.php';
    $app->run();
    return;
}

http_response_code(503);
header('Content-Type: text/plain; charset=utf-8');
echo 'BlackBox is not configured on this server yet.';
