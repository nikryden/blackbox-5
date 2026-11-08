<?php
/** Layout for sign-in pages. @var string $base @var string $content @var string $title @var array|null $flash */
use function BlackBox\Server\asset;
use function BlackBox\Server\e;
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · BlackBox admin</title>
    <link rel="stylesheet" href="<?= e(asset($base, 'site.css')) ?>">
    <link rel="icon" href="<?= e($base) ?>/assets/favicon.svg" type="image/svg+xml">
    <script src="<?= e(asset($base, 'qrcode.min.js')) ?>" defer></script>
    <script src="<?= e(asset($base, 'admin.js')) ?>" defer></script>
</head>
<body class="bare">
<main class="auth card">
    <div class="brand">BLACKBOX <span class="muted">admin</span></div>
    <?php if ($flash): ?><div class="flash <?= e($flash[0]) ?>"><?= e($flash[1]) ?></div><?php endif; ?>
    <?php if (!empty($setupLeft)): ?>
        <div class="flash error">The setup page is still on the server. Sign in to remove it, or delete <code>setup.php</code> with SFTP.</div>
    <?php endif; ?>
    <?= $content ?>
</main>
</body>
</html>
