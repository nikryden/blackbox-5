<?php
declare(strict_types=1);

namespace BlackBox\Server;

/** HTML-escapes text for templates. */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** Current UTC time as a DATETIME(3) string. */
function now(): string
{
    return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
}

/** A DATETIME value from the database as ISO 8601 (UTC), or null. */
function iso(?string $dbTime): ?string
{
    if ($dbTime === null || $dbTime === '') {
        return null;
    }
    $t = new \DateTimeImmutable($dbTime, new \DateTimeZone('UTC'));
    return $t->format('Y-m-d\TH:i:s.v\Z');
}

/** Milliseconds as m:ss (or h:mm:ss). */
function duration(int $ms): string
{
    $s = intdiv($ms, 1000);
    return $s >= 3600
        ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60)
        : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
}

/** A DATETIME value as a short local-looking date for pages (shown in UTC). */
function shortDate(?string $dbTime): string
{
    return $dbTime ? substr($dbTime, 0, 16) : '–';
}

/**
 * A small POST form with one button (admin actions). $confirm asks before submitting (see admin.js).
 * @param array<string, string> $fields extra hidden fields
 */
function actionButton(string $base, string $csrf, string $path, string $label, string $class = '', ?string $confirm = null, array $fields = []): string
{
    $return = (string)($_SERVER['REQUEST_URI'] ?? '');
    $return = str_starts_with($return, $base) ? substr($return, strlen($base)) : '';
    $html = '<form method="post" class="inline" action="' . e($base . $path) . '"'
        . ($confirm !== null ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . '<input type="hidden" name="_csrf" value="' . e($csrf) . '">'
        . '<input type="hidden" name="_return" value="' . e($return) . '">';
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
    return $html . '<button type="submit" class="' . e($class) . '">' . e($label) . '</button></form>';
}

/** "1 atom", "3 atoms". */
function plural(int $count, string $word): string
{
    return $count === 1 ? "1 $word" : "$count {$word}s";
}

/** "XXXXXXXXXXXXX" -> "XXXX-XXXX-XXXXX". */
function displayCode(string $code): string
{
    return strlen($code) === 13 ? substr($code, 0, 4) . '-' . substr($code, 4, 4) . '-' . substr($code, 8) : $code;
}
