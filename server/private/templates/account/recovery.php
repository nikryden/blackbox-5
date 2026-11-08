<?php
/** @var string $base @var list<string> $codes */
use function BlackBox\Server\e;
?>
<div class="auth">
    <h1 class="brand-title"><a href="<?= e($base) ?>/">BLACKBOX</a></h1>
    <div class="card">
        <h2 class="section-title">Your recovery codes</h2>
        <p>Save these codes somewhere safe, like a password manager. If you lose your phone, each code lets you
            sign in <strong>once</strong>. They are shown only now.</p>
        <ul class="codes">
            <?php foreach ($codes as $code): ?><li><?= e($code) ?></li><?php endforeach; ?>
        </ul>
        <a class="btn accent block" href="<?= e($base) ?>/account">I have saved them</a>
    </div>
</div>
