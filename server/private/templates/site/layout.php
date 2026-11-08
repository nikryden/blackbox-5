<?php
/** @var string $base @var string $content @var string $title */
use function BlackBox\Server\e;
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'BlackBox') ?> · BlackBox</title>
    <link rel="stylesheet" href="<?= e($base) ?>/assets/site.css">
    <link rel="icon" href="<?= e($base) ?>/assets/favicon.svg" type="image/svg+xml">
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e($base) ?>/">BLACKBOX</a>
    <span class="muted">Leaderboards</span>
</header>
<main class="page">
    <?= $content ?>
</main>
<footer class="footer muted">BlackBox · scores are checked by the server</footer>
</body>
</html>
