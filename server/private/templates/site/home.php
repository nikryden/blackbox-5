<?php
/**
 * @var string $base @var string $order @var string $search @var int $page @var int $pages @var int $total
 * @var list<array<string, mixed>> $games @var list<array<string, mixed>> $standings
 */
use function BlackBox\Server\{e, displayCode, plural};

$link = fn(array $changes) => $base . '/?' . http_build_query(array_filter(
    array_merge(['q' => $search, 'order' => $order === 'time' ? 'time' : null, 'page' => $page > 1 ? $page : null], $changes),
    fn($v) => $v !== null && $v !== '',
));
?>
<h1>Leaderboards</h1>
<p class="muted"><?= e(plural($total, 'game')) ?> with results</p>

<div class="layout">
    <aside class="card">
        <h2>Players</h2>
        <p class="muted small">Ranked by games they lead, then games solved.</p>
        <?php if ($standings === []): ?>
            <p class="muted">Nobody has solved a game yet.</p>
        <?php else: ?>
            <table class="standings">
                <thead><tr><th></th><th>Player</th><th title="Games where this player is first">Leads</th><th>Solved</th><th>Plays</th></tr></thead>
                <tbody>
                <?php foreach ($standings as $s): ?>
                    <tr class="rank-<?= (int)$s['rank'] ?>">
                        <td><span class="badge"><?= (int)$s['rank'] ?></span></td>
                        <td><?= e($s['playerName']) ?></td>
                        <td class="num strong"><?= (int)$s['firstPlaces'] ?></td>
                        <td class="num"><?= (int)$s['gamesSolved'] ?></td>
                        <td class="num muted"><?= (int)$s['plays'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </aside>

    <section>
        <form class="toolbar" method="get" action="<?= e($base) ?>/">
            <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search game, code or player" aria-label="Search">
            <?php if ($order === 'time'): ?><input type="hidden" name="order" value="time"><?php endif; ?>
            <button type="submit">Search</button>
            <nav class="segment" aria-label="Sort">
                <a href="<?= e($link(['order' => null, 'page' => null])) ?>" class="<?= $order === 'points' ? 'on' : '' ?>">Points</a>
                <a href="<?= e($link(['order' => 'time', 'page' => null])) ?>" class="<?= $order === 'time' ? 'on' : '' ?>">Time</a>
            </nav>
        </form>

        <?php if ($games === []): ?>
            <p class="muted">No games match.</p>
        <?php endif; ?>
        <div class="cards">
            <?php foreach ($games as $game): ?>
                <article class="card">
                    <h3><a href="<?= e($base) ?>/game/<?= e($game['code']) ?>"><?= e($game['name']) ?></a></h3>
                    <p class="muted small"><?= e(plural((int)$game['atoms'], 'atom')) ?> · <?= e($game['type']) ?> · <?= e(plural((int)$game['plays'], 'play')) ?> · <code><?= e(displayCode((string)$game['code'])) ?></code></p>
                    <?php $rows = $game['top']; require __DIR__ . '/_top.php'; ?>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="pager">
                <?php if ($page > 1): ?><a href="<?= e($link(['page' => $page - 1])) ?>">‹ Newer</a><?php endif; ?>
                <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?><a href="<?= e($link(['page' => $page + 1])) ?>">Older ›</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
