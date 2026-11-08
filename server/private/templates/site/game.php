<?php
/** @var string $base @var array<string, mixed> $game @var list<array<string, mixed>> $byPoints @var list<array<string, mixed>> $byTime */
use function BlackBox\Server\{e, displayCode, plural, shortDate};
?>
<p><a href="<?= e($base) ?>/">‹ All leaderboards</a></p>
<h1><?= e($game['name']) ?></h1>
<p class="muted">
    <?= e(plural((int)$game['atoms'], 'atom')) ?> · <?= e($game['type']) ?> · by <?= e($game['creator_name'] ?? '–') ?>
    · added <?= e(shortDate($game['created_at'])) ?> · <?= e(plural((int)$game['plays'], 'play')) ?>
</p>
<p>Game code: <code class="code"><?= e(displayCode((string)$game['code'])) ?></code>
    <span class="muted small">— enter it in BlackBox under "Play a code".</span></p>

<div class="cards two">
    <article class="card">
        <h2>Top 10 by points</h2>
        <?php if ($byPoints === []): ?><p class="muted">Not solved yet.</p><?php endif; ?>
        <?php $rows = $byPoints; $order = 'points'; require __DIR__ . '/_top.php'; ?>
    </article>
    <article class="card">
        <h2>Top 10 by time</h2>
        <?php if ($byTime === []): ?><p class="muted">Not solved yet.</p><?php endif; ?>
        <?php $rows = $byTime; $order = 'time'; require __DIR__ . '/_top.php'; ?>
    </article>
</div>
