<?php
declare(strict_types=1);

namespace BlackBox\Server\Setup;

/** Writes config.php atomically (temporary file + rename), readable only by the owner. */
final class ConfigWriter
{
    /** Where config.php is: BLACKBOX_CONFIG (tests, dev) or next to the private code. */
    public static function path(string $privateDir): string
    {
        return getenv('BLACKBOX_CONFIG') ?: $privateDir . DIRECTORY_SEPARATOR . 'config.php';
    }

    /** @param array<string, mixed> $values */
    public static function text(array $values, string $writtenBy): string
    {
        return "<?php\n// BlackBox settings, written by $writtenBy on " . gmdate('Y-m-d H:i') . " UTC.\n"
            . "// Keep this file private. secret_key protects the 2FA secrets: don't change or lose it.\n"
            . 'return ' . var_export($values, true) . ";\n";
    }

    /** @return bool false when the file could not be written (the caller shows the text instead) */
    public static function write(string $path, string $text): bool
    {
        $temp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temp, $text, LOCK_EX) === false) {
            return false;
        }
        @chmod($temp, 0600);
        if (!@rename($temp, $path)) {
            @unlink($temp);
            return false;
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
        return true;
    }
}
