<?php
declare(strict_types=1);

namespace BlackBox\Server;

if (PHP_VERSION_ID < 80300) {
    http_response_code(500);
    exit('BlackBox needs PHP 8.3 or newer (8.5 recommended).');
}

require_once __DIR__ . '/autoload.php';

// BLACKBOX_CONFIG overrides where config.php is (used by tests).
return new App(Config::load(getenv('BLACKBOX_CONFIG') ?: __DIR__ . '/config.php'), __DIR__);
