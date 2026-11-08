<?php
/** Confirm removing old audit entries. @var string $base @var string $csrf @var string $before @var int $count @var string $exportQuery */
use function BlackBox\Server\e;
?>
<p><a href="<?= e($base) ?>/admin/audit">‹ Audit log</a></p>
<h1>Remove old entries</h1>
<section class="card narrow">
    <?php if ($count === 0): ?>
        <p>There are no entries older than <strong><?= e($before) ?></strong>. Nothing to remove.</p>
        <p><a class="button" href="<?= e($base) ?>/admin/audit">Back</a></p>
    <?php else: ?>
        <p><strong><?= $count ?></strong> entries are older than <strong><?= e($before) ?></strong> and will be removed for good.
            The removal itself is written to the log.</p>
        <p>
            <a class="button" href="<?= e($base) ?>/admin/audit/export?<?= e($exportQuery) ?>&amp;format=csv">Download them first (CSV)</a>
            <a class="button" href="<?= e($base) ?>/admin/audit/export?<?= e($exportQuery) ?>&amp;format=json">JSON</a>
        </p>
        <form method="post" class="form" action="<?= e($base) ?>/admin/audit/purge">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="before" value="<?= e($before) ?>">
            <input type="hidden" name="step" value="remove">
            <label>Your password<input type="password" name="password" required autocomplete="current-password"></label>
            <button type="submit" class="danger">Remove <?= $count ?> entries</button>
            <a href="<?= e($base) ?>/admin/audit">Cancel</a>
        </form>
    <?php endif; ?>
</section>
