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
    <thead><tr><th>Name</th><th>App / account</th><th class="num">Plays</th><th class="num">Games made</th><th>Created</th><th>Rename / link</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($players as $p): ?>
        <tr>
            <td><?= e($p['name']) ?><br><code class="small muted"><?= e($p['id']) ?></code></td>
            <td>
                <?php if ($p['user_id']): ?>
                    <a href="<?= e($base) ?>/admin/users/<?= e($p['user_id']) ?>">Account <?= e($p['username']) ?></a>
                <?php elseif ($p['app_name'] !== null): ?>
                    <?= e($p['app_name']) ?> <span class="tag <?= e($p['app_status']) ?>"><?= e($p['app_status']) ?></span>
                <?php endif; ?>
            </td>
            <td class="num"><?= (int)$p['plays'] ?></td>
            <td class="num"><?= (int)$p['games'] ?></td>
            <td><?= e(shortDate($p['created_at'])) ?></td>
            <?php if ($p['user_id']): ?>
            <td class="muted small">Named after the account</td><td></td>
            <?php else: ?>
            <td>
                <form method="post" class="inline rename" action="<?= e($base) ?>/admin/players/<?= e($p['id']) ?>/rename">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="_return" value="/admin/players?q=<?= e(rawurlencode($search)) ?>&amp;page=<?= $page ?>">
                    <input name="name" value="<?= e($p['name']) ?>" maxlength="40" required aria-label="New name">
                    <button type="submit">Save</button>
                </form>
                <form method="post" class="inline rename" action="<?= e($base) ?>/admin/players/<?= e($p['id']) ?>/link"
                      data-confirm="Move all scores and games of <?= e($p['name']) ?> to this account? The old player is removed.">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="_return" value="/admin/players?q=<?= e(rawurlencode($search)) ?>&amp;page=<?= $page ?>">
                    <input name="username" maxlength="20" required placeholder="Account username" aria-label="Link to account">
                    <button type="submit">Link</button>
                </form>
            </td>
            <td><?= actionButton($base, $csrf, "/admin/players/{$p['id']}/delete", 'Delete', 'danger', "Delete {$p['name']} and all their scores?") ?></td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php require __DIR__ . '/_pager.php'; ?>
