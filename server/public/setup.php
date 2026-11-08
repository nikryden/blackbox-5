<?php
// First-time setup: database connection, tables and the first admin.
// It refuses to run once config.php exists, and offers to delete itself when setup is done.
declare(strict_types=1);

$candidates = [
    getenv('BLACKBOX_PRIVATE') ?: '',
    __DIR__ . '/../../httpd.private/blackbox',
    __DIR__ . '/../httpd.private/blackbox',
    __DIR__ . '/../private',
];
foreach ($candidates as $dir) {
    if ($dir !== '' && is_file($dir . '/autoload.php') && is_file($dir . '/src/Setup/SetupPage.php')) {
        require $dir . '/autoload.php';
        (new BlackBox\Server\Setup\SetupPage(realpath($dir), __FILE__))->run();
        return;
    }
}

http_response_code(500);
header('Content-Type: text/plain; charset=utf-8');
echo "Setup can't find the private files. Upload server/private to httpd.private/blackbox (next to httpd.www).";
