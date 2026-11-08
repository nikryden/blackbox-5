<?php
/** @var string $base @var string $csrf @var list<array> $players @var string $search @var int $page @var int $pages @var int $total */
use function BlackBox\Server\{e, actionButton, shortDate};
?>
<h1>Players</h1>
<form class="toolbar" method="get">
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search name" aria-label="Search">
    <button type="submit">Search</button>
    <span class="muted"><?= $total ?> players</span>
</form>
<table>
    <thead><tr><th>Name</th><th>App</th><th class="num">Plays</th><th class="num">Games made</th><th>Created</th><th>Rename</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($players as $p): ?>
        <tr>
            <td><?= e($p['name']) ?><br><code class="small muted"><?= e($p['id']) ?></code></td>
            <td><?= e($p['app_name']) ?> <span class="tag <?= e($p['app_status']) ?>"><?= e($p['app_status']) ?></span></td>
            <td class="num"><?= (int)$p['plays'] ?></td>
            <td class="num"><?= (int)$p['games'] ?></td>
            <td><?= e(shortDate($p['created_at'])) ?></td>
            <td>
                <form method="post" class="inline rename" action="<?= e($base) ?>/admin/players/<?= e($p['id']) ?>/rename">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="_return" value="/admin/players?q=<?= e(rawurlencode($search)) ?>&amp;page=<?= $page ?>">
                    <input name="name" value="<?= e($p['name']) ?>" maxlength="40" required aria-label="New name">
                    <button type="submit">Save</button>
                </form>
            </td>
            <td><?= actionButton($base, $csrf, "/admin/players/{$p['id']}/delete", 'Delete', 'danger', "Delete {$p['name']} and all their scores?") ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php require __DIR__ . '/_pager.php'; ?>
