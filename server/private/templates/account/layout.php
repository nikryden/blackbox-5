<?php
/** Account pages: same look as the game (app.css).
 * @var string $base @var string $content @var string $title @var string $csrf @var array{string,string}|null $flash
 * @var array<string,mixed>|null $user */
use function BlackBox\Server\asset;
use function BlackBox\Server\e;
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($title ?? 'Account') ?> · BlackBox</title>
    <link rel="stylesheet" href="<?= e(asset($base, 'app.css')) ?>">
    <link rel="icon" href="<?= e($base) ?>/assets/favicon.svg" type="image/svg+xml">
    <script src="<?= e(asset($base, 'qrcode.min.js')) ?>" defer></script>
    <script src="<?= e(asset($base, 'account.js')) ?>" defer></script>
</head>
<body>
<?php if ($user): ?>
    <div class="account-bar">
        <span class="dot" aria-hidden="true"></span><span class="who"><?= e($user['username']) ?></span>
        <a class="btn link small" href="<?= e($base) ?>/account">Account</a>
        <form method="post" action="<?= e($base) ?>/logout">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <button type="submit" class="btn link small">Sign out</button>
        </form>
    </div>
<?php endif; ?>
<main class="page">
    <?php if ($flash): ?>
        <div class="notice <?= e($flash[0] === 'success' ? '' : $flash[0]) ?>" role="status"><?= e($flash[1]) ?></div>
    <?php endif; ?>
    <?= $content ?>
</main>
</body>
</html>
