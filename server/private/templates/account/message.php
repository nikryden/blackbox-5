<?php
/** @var string $base @var string $title @var list<string> $paragraphs @var string $next */
use function BlackBox\Server\e;
$links = [
    'login' => ['/login', 'Sign in'],
    'resend' => ['/verify/resend', 'Send a new link'],
    'forgot' => ['/forgot', 'Ask for a new link'],
    'account' => ['/account', 'Back to your account'],
    'home' => ['/play', 'Back to the game'],
    'closed' => ['/play', 'Play without an account'],
];
[$href, $label] = $links[$next] ?? $links['home'];
?>
<div class="auth">
    <h1 class="brand-title"><a href="<?= e($base) ?>/">BLACKBOX</a></h1>
    <div class="card">
        <h2 class="section-title"><?= e($title) ?></h2>
        <?php foreach ($paragraphs as $p): ?><p><?= e($p) ?></p><?php endforeach; ?>
        <a class="btn accent block" href="<?= e($base . $href) ?>"><?= e($label) ?></a>
    </div>
    <?php if ($next !== 'home' && $next !== 'closed'): ?>
        <p class="below"><a class="btn link" href="<?= e($base) ?>/play">‹ Back to the game</a></p>
    <?php endif; ?>
</div>
