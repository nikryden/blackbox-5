<?php
declare(strict_types=1);

namespace BlackBox\Server;

/** HTML-escapes text for templates. */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/**
 * Address of a stylesheet or script in public/assets, with a version that changes whenever a file there changes:
 * asset('/base', 'js/app.js') -> /base/assets/v1731071337/js/app.js. .htaccess serves /assets/v<n>/x as /assets/x.
 * A new upload is then a new address, so no browser or cache keeps an old app.css with new JavaScript.
 * The scripts' own imports are relative, so they get the same version.
 */
function asset(string $base, string $path): string
{
    static $version = null;
    if ($version === null) {
        $version = 0;
        $dir = defined('BLACKBOX_PUBLIC') ? BLACKBOX_PUBLIC . '/assets' : (getenv('BLACKBOX_PUBLIC') ?: '') . '/assets';
        if (is_dir($dir)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (preg_match('/\.(css|js)$/i', $file->getFilename()) === 1) {
                    $version = max($version, $file->getMTime());
                }
            }
        }
    }
    return $base . ($version > 0 ? "/assets/v$version/" : '/assets/') . $path;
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

/**
 * A game's norm in words for the admin: where it came from, M, the difficulty and whether the layout is fair.
 * @param array<string, mixed> $game a games row
 */
function normTitle(array $game): string
{
    $fair = match ($game['fair'] === null ? null : (int)$game['fair']) {
        1 => 'fair', 0 => 'not fair (more than one layout fits all rays)', default => 'fairness not known',
    };
    if ($game['norm_version'] === null && $game['norm_source'] !== 'manual') {
        $fair = 'not checked by the solver yet';
    }
    $parts = [$game['norm'] === null ? 'No norm' : "Norm {$game['norm']} (" . ($game['norm_source'] ?? '?') . ')', $fair];
    if ($game['norm_rays'] !== null) {
        $parts[] = "M {$game['norm_rays']}";
    }
    if ($game['difficulty'] !== null) {
        $parts[] = "difficulty {$game['difficulty']} of 4";
    }
    if ($game['norm_version'] !== null) {
        $parts[] = "solver {$game['norm_version']}";
    }
    return implode(' · ', $parts);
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

/** "XXXXXXXXXXXXX" -> "XXXX-XXXX-XXXXX"; a sized code (14+) -> "A8-K3M9-7TQ2-ZX4P-Q", like layout.js formatCode. */
function displayCode(string $code): string
{
    if (strlen($code) === 13) {
        return substr($code, 0, 4) . '-' . substr($code, 4, 4) . '-' . substr($code, 8);
    }
    return strlen($code) > 13 ? substr($code, 0, 2) . '-' . implode('-', str_split(substr($code, 2), 4)) : $code;
}
