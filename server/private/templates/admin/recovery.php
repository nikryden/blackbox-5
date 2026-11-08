<?php
/** @var string $base @var list<string> $codes */
use function BlackBox\Server\e;
?>
<h1>Recovery codes</h1>
<p>Save these codes somewhere safe (a password manager, or printed). Each one lets you sign in <strong>once</strong>
    if you lose your phone. They are shown only now.</p>
<ul class="codes">
    <?php foreach ($codes as $code): ?><li><code><?= e($code) ?></code></li><?php endforeach; ?>
</ul>
<p><a class="button primary" href="<?= e($base) ?>/admin">I have saved them</a></p>
