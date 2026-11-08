<?php
/** @var string $base @var string $title @var string $detail @var int $status */
use function BlackBox\Server\e;
?>
<h2 class="section-title"><?= e($title) ?></h2>
<?php if ($detail !== ''): ?><p class="muted"><?= e($detail) ?></p><?php endif; ?>
<p><a class="btn accent" href="<?= e($base) ?>/play">Back to the game</a></p>
