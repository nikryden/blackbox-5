<?php
/** @var string $base @var list<array> $games @var string $search @var string $type @var int $page @var int $pages @var int $total */
use function BlackBox\Server\{e, displayCode, normTitle, shortDate};
?>
<h1>Games</h1>
<form class="toolbar" method="get">
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search name, code or creator" aria-label="Search">
    <select name="type" aria-label="Type">
        <option value="">All types</option>
        <option value="Created" <?= $type === 'Created' ? 'selected' : '' ?>>Created</option>
        <option value="Random" <?= $type === 'Random' ? 'selected' : '' ?>>Random</option>
        <option value="Puzzle" <?= $type === 'Puzzle' ? 'selected' : '' ?>>Puzzle</option>
    </select>
    <button type="submit">Search</button>
    <span class="muted"><?= $total ?> games</span>
    <a href="<?= e($base) ?>/admin/games/norms">Norms ›</a>
</form>
<table>
    <thead><tr><th>Name</th><th>Code</th><th>Type</th><th class="num">Board</th><th class="num">Atoms</th><th class="num">Norm</th><th>Created by</th><th class="num">Plays</th><th class="num">Best</th><th>Added</th></tr></thead>
    <tbody>
    <?php foreach ($games as $g): ?>
        <tr>
            <td><a href="<?= e($base) ?>/admin/games/<?= e($g['code']) ?>"><?= e($g['name']) ?></a></td>
            <td><code><?= e(displayCode((string)$g['code'])) ?></code></td>
            <td><?= e($g['type']) ?></td>
            <td class="num"><?= (int)$g['size'] ?>×<?= (int)$g['size'] ?></td>
            <td class="num"><?= (int)$g['atoms'] ?></td>
            <td class="num" title="<?= e(normTitle($g)) ?>"><?= $g['norm'] === null ? ($g['fair'] !== null && (int)$g['fair'] === 0 ? 'unfair' : '–') : (int)$g['norm'] ?></td>
            <td><?= e($g['creator_name'] ?? '–') ?></td>
            <td class="num"><?= (int)$g['plays'] ?></td>
            <td class="num"><?= $g['best_score'] === null ? '–' : (int)$g['best_score'] ?></td>
            <td><?= e(shortDate($g['created_at'])) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php require __DIR__ . '/_pager.php'; ?>
