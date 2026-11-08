<?php
/**
 * Layout for signed-in admin pages.
 * @var string $base @var string $content @var string $title @var array|null $flash @var array $me @var string $csrf @var int $pendingCount
 */
use function BlackBox\Server\asset;
use function BlackBox\Server\e;

$nav = ['' => 'Dashboard', '/users' => 'Users', '/apps' => 'Apps', '/players' => 'Players', '/games' => 'Games', '/admins' => 'Admins', '/audit' => 'Audit log', '/settings' => 'Settings'];
$current = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/');
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · BlackBox admin</title>
    <link rel="stylesheet" href="<?= e(asset($base, 'site.css')) ?>">
    <link rel="icon" href="<?= e($base) ?>/assets/favicon.svg" type="image/svg+xml">
    <script src="<?= e(asset($base, 'admin.js')) ?>" defer></script>
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e($base) ?>/admin">BLACKBOX <span class="muted">admin</span></a>
    <nav class="mainnav">
        <?php foreach ($nav as $path => $label): ?>
            <?php $href = $base . '/admin' . $path; $on = $path === '' ? $current === $base . '/admin' : str_starts_with($current, $href); ?>
            <a href="<?= e($href) ?>" class="<?= $on ? 'on' : '' ?>"><?= e($label) ?><?php if ($path === '/apps' && $pendingCount > 0): ?> <span class="pill"><?= $pendingCount ?></span><?php endif; ?></a>
        <?php endforeach; ?>
        <a href="<?= e($base) ?>/" target="_blank" rel="noopener">Public site ↗</a>
    </nav>
    <div class="me">
        <a href="<?= e($base) ?>/admin/account"><?= e($me['username'] ?? '') ?></a>
        <form method="post" action="<?= e($base) ?>/admin/logout">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <button class="link" type="submit">Sign out</button>
        </form>
    </div>
</header>
<main class="page">
    <?php if ($flash): ?><div class="flash <?= e($flash[0]) ?>"><?= e($flash[1]) ?></div><?php endif; ?>
    <?php if (!empty($privateExposed)): ?>
        <div class="flash error">
            <strong>The private folder can be reached from the web.</strong> Upload <code>private/.htaccess</code>
            (it blocks all access), or move the folder outside the web folder (one.com: <code>httpd.private</code>).
        </div>
    <?php endif; ?>
    <?php if (!empty($setupLeft)): ?>
        <div class="flash error banner">
            <span><strong>The setup page is still on the server.</strong> Remove it for security.</span>
            <?= \BlackBox\Server\actionButton($base, $csrf, '/admin/remove-setup', 'Remove setup page', 'primary') ?>
        </div>
    <?php endif; ?>
    <?= $content ?>
</main>
</body>
</html>
