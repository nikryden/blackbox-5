<?php
/** @var string $base @var list<array> $entries @var int $page @var int $pages */
use function BlackBox\Server\{e, shortDate};
?>
<h1>Audit log</h1>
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
    </tbody>
</table>
<?php require __DIR__ . '/_pager.php'; ?>
