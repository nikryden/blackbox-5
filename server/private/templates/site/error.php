<?php
/** @var string $base @var string $title @var string $detail @var int $status */
use function BlackBox\Server\e;
?>
<h1><?= e($title) ?></h1>
<?php if ($detail !== ''): ?><p class="muted"><?= e($detail) ?></p><?php endif; ?>
<p><a href="<?= e($base) ?>/">Go to the leaderboards</a></p>
