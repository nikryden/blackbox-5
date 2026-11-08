<?php
/** Error pages of the site (same look as the game). @var string $base @var string $content @var string $title */
use function BlackBox\Server\asset;
use function BlackBox\Server\e;
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'BlackBox') ?> · BlackBox</title>
    <link rel="stylesheet" href="<?= e(asset($base, 'app.css')) ?>">
    <link rel="icon" href="<?= e($base) ?>/assets/favicon.svg" type="image/svg+xml">
</head>
<body>
<main class="page narrow">
    <h1 class="brand-title"><a class="text" href="<?= e($base) ?>/">BLACKBOX</a></h1>
    <section class="card mt16"><?= $content ?></section>
</main>
</body>
</html>
