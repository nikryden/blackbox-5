<?php
/**
 * The web game. The JavaScript (assets/js/app.js) builds every page; the JSON below tells it who is signed in.
 * A <script type="application/json"> is data, not code, so the strict CSP (script-src 'self') still holds.
 * @var string $base @var array<string, mixed> $boot @var string|null $endedBecause
 */
use function BlackBox\Server\asset;
use function BlackBox\Server\e;
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BlackBox</title>
    <meta name="description" content="Black Box: find the hidden atoms by firing rays into the box. Play in the browser, with online leaderboards.">
    <link rel="stylesheet" href="<?= e(asset($base, 'app.css')) ?>">
    <link rel="icon" href="<?= e($base) ?>/assets/favicon.svg" type="image/svg+xml">
    <link rel="modulepreload" href="<?= e(asset($base, 'js/core/layout.js')) ?>">
    <script id="bb-boot" type="application/json"><?= json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <script type="module" src="<?= e(asset($base, 'js/app.js')) ?>"></script>
</head>
<body>
<div class="account-bar" id="account"></div>
<?php if ($endedBecause): ?><div class="page"><div class="notice info"><?= e($endedBecause) ?></div></div><?php endif; ?>
<main id="app">
    <noscript>
        <div class="page narrow">
            <h1 class="brand-title">BLACKBOX</h1>
            <p>The game runs in your browser and needs JavaScript. Turn it on to play.</p>
        </div>
    </noscript>
</main>
</body>
</html>
