<?php
declare(strict_types=1);

// Class loader for BlackBox\Server\* (used by bootstrap.php and by the setup page).
spl_autoload_register(static function (string $class): void {
    $prefix = 'BlackBox\\Server\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require_once __DIR__ . '/src/functions.php';
