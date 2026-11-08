<?php
/**
 * @var string $base @var string $csrf @var list<array> $entries @var array<string,string> $filters @var list<string> $actions
 * @var int $total @var int $all @var string|null $oldest @var int $page @var int $pages @var string $exportQuery
 */
use function BlackBox\Server\{e, shortDate};
$q = $exportQuery !== '' ? $exportQuery . '&' : '';
?>
<h1>Audit log</h1>
<form class="toolbar" method="get">
    <label class="small muted">From <input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
    <label class="small muted">To <input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
    <input name="actor" value="<?= e($filters['actor']) ?>" placeholder="Who" aria-label="Who" size="12">
    <select name="action" aria-label="Action">
        <option value="">All actions</option>
        <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $filters['action'] === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
    </select>
    <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search target, details, IP" aria-label="Search">
    <button type="submit">Filter</button>
    <?php if ($exportQuery !== ''): ?><a href="<?= e($base) ?>/admin/audit">Clear</a><?php endif; ?>
</form>
<div class="toolbar">
    <span class="muted"><?= $total ?> of <?= $all ?> entries<?= $oldest ? ', oldest ' . e(shortDate($oldest)) : '' ?></span>
    <a class="button" href="<?= e($base) ?>/admin/audit/export?<?= e($q) ?>format=csv">Export CSV</a>
    <a class="button" href="<?= e($base) ?>/admin/audit/export?<?= e($q) ?>format=json">Export JSON</a>
    <span class="muted small">Exports what the filter shows.</span>
</div>
<table>
    <thead><tr><th>When (UTC)</th><th>Who</th><th>Action</th><th>Target</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($entries as $entry): ?>
        <tr>
            <td><?= e(shortDate($entry['at'])) ?></td>
            <td><?= e($entry['actor']) ?></td>
            <td><code><?= e($entry['action']) ?></code></td>
            <td class="small"><?= e($entry['target']) ?></td>
            <td class="small"><?= e($entry['details']) ?></td>
            <td class="small"><?= e($entry['ip']) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if ($entries === []): ?><tr><td colspan="6" class="muted">No entries match.</td></tr><?php endif; ?>
    </tbody>
</table>
<?php require __DIR__ . '/_pager.php'; ?>

<section class="card">
    <h2>Remove old entries</h2>
    <p class="muted">Removes every entry older than the date (before 00:00 UTC that day). You see how many first,
        and can download them before they are removed.</p>
    <form method="post" class="toolbar" action="<?= e($base) ?>/admin/audit/purge">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <label>Older than <input type="date" name="before" required max="<?= e(gmdate('Y-m-d')) ?>"></label>
        <button type="submit" class="danger">Remove all entries older than this date…</button>
    </form>
</section>
