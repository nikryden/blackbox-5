<?php
/** One top-10 list (admin game page). @var list<array<string, mixed>> $rows @var string $order */
use function BlackBox\Server\{e, duration};
?>
<ol class="top <?= $order === 'time' ? 'by-time' : 'by-points' ?>">
    <?php foreach ($rows as $row): ?>
        <li class="rank-<?= (int)$row['rank'] ?>">
            <span class="badge"><?= (int)$row['rank'] ?></span>
            <span class="name"><?= e($row['playerName']) ?></span>
            <span class="pts"><?= (int)$row['score'] ?> pts</span>
            <span class="time"><?= e(duration((int)$row['gameTimeMs'])) ?></span>
        </li>
    <?php endforeach; ?>
</ol>
