<?php
/** @var string $base @var string $csrf @var array $game @var string $order @var list<array> $top @var list<array> $scores */
use function BlackBox\Server\{e, actionButton, displayCode, duration, shortDate};
?>
<p><a href="<?= e($base) ?>/admin/games">‹ Games</a></p>
<h1><?= e($game['name']) ?></h1>
<p class="muted">
    <code><?= e(displayCode((string)$game['code'])) ?></code> · <?= (int)$game['atoms'] ?> atoms · <?= e($game['type']) ?>
    · by <?= e($game['creator_name'] ?? '–') ?> (<?= e($game['app_name'] ?? '–') ?>) · added <?= e(shortDate($game['created_at'])) ?>
</p>

<div class="row">
    <form method="post" class="inline rename" action="<?= e($base) ?>/admin/games/<?= e($game['code']) ?>/rename">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input name="name" value="<?= e($game['name']) ?>" maxlength="60" required aria-label="Game name">
        <button type="submit">Rename</button>
    </form>
    <?= actionButton($base, $csrf, "/admin/games/{$game['code']}/delete", 'Delete game', 'danger', 'Delete this game and all its scores?') ?>
    <a href="<?= e($base) ?>/game/<?= e($game['code']) ?>" target="_blank" rel="noopener">Public page ↗</a>
</div>

<section class="card">
    <header class="split">
        <h2>Top 10</h2>
        <nav class="segment">
            <a href="?order=points" class="<?= $order === 'points' ? 'on' : '' ?>">Points</a>
            <a href="?order=time" class="<?= $order === 'time' ? 'on' : '' ?>">Time</a>
        </nav>
    </header>
    <?php if ($top === []): ?><p class="muted">Not solved yet.</p><?php endif; ?>
    <?php $rows = $top; require dirname(__DIR__) . '/site/_top.php'; ?>
</section>

<section class="card">
    <h2>All plays (latest 200)</h2>
    <table>
        <thead><tr><th>Added (UTC)</th><th>Player</th><th>Result</th><th class="num">Points</th><th class="num">Time</th><th>Mode</th><th>Rays</th><th>Guesses</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($scores as $s): ?>
            <tr>
                <td><?= e(shortDate($s['added_at'])) ?></td>
                <td><?= e($s['player_name']) ?></td>
                <td class="outcome <?= e(strtolower($s['outcome'])) ?>"><?= e($s['outcome']) ?></td>
                <td class="num"><?= (int)$s['score'] ?></td>
                <td class="num"><?= e(duration((int)$s['game_time_ms'])) ?></td>
                <td><?= $s['time_limit_s'] === null ? 'Untimed' : intdiv((int)$s['time_limit_s'], 60) . ' min' ?></td>
                <td class="small"><?= e($s['rays']) ?></td>
                <td class="small"><?= e($s['guesses']) ?></td>
                <td><?= actionButton($base, $csrf, "/admin/scores/{$s['id']}/delete", 'Delete', 'danger small', 'Delete this score?') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
