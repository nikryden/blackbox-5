<?php
declare(strict_types=1);

namespace BlackBox\Server\Security;

/** Input checks shared by the API and the admin pages. Each returns an error message or null. */
final class Validate
{
    public static function isGuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    public static function guid(mixed $value): ?string
    {
        return self::isGuid($value) ? strtolower($value) : null;
    }

    /** A display name: trimmed, 1..$max characters, no control or invisible formatting characters. */
    public static function name(mixed $value, int $max): string|false
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return false;
        }
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        if ($value === '' || mb_strlen($value) > $max || preg_match('/[\p{C}]/u', $value)) {
            return false;
        }
        return $value;
    }

    /** Short free text (machine name, version): printable, max length, may be empty. */
    public static function text(mixed $value, int $max): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return '';
        }
        $value = trim(preg_replace('/[\p{C}]/u', '', $value) ?? '');
        return mb_substr($value, 0, $max);
    }

    /** ISO 8601 date-time -> DATETIME(3) in UTC, or null. */
    public static function dateTime(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 40) {
            return null;
        }
        try {
            $t = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
        return $t->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    public static function password(string $password): ?string
    {
        if (strlen($password) < 12) {
            return 'Use at least 12 characters.';
        }
        if (strlen($password) > 200) {
            return 'Use at most 200 characters.';
        }
        return null;
    }
}
