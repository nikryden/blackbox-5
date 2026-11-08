<?php
/** @var string $base @var string $csrf @var array{username:string,email:string} $in @var array<string,string> $errors */
use function BlackBox\Server\e;
$err = static fn(string $f) => isset($errors[$f]) ? '<span class="field-error">' . e($errors[$f]) . '</span>' : '';
?>
<div class="auth">
    <h1 class="brand-title"><a href="<?= e($base) ?>/">BLACKBOX</a></h1>
    <p class="lead muted">Create an account to put your scores and games online, here and in the app.</p>
    <div class="card">
        <h2 class="section-title">Create account</h2>
        <?php if (isset($errors['form'])): ?><div class="notice error"><?= e($errors['form']) ?></div><?php endif; ?>
        <form method="post" action="<?= e($base) ?>/register" novalidate>
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <label class="field"><span class="field-label">Username</span>
                <input class="input" name="username" value="<?= e($in['username']) ?>" required minlength="3" maxlength="20"
                       pattern="[A-Za-z0-9_.\-]{3,20}" autocomplete="username" autocapitalize="off" spellcheck="false" autofocus>
                <span class="hint">Shown on the leaderboards. 3-20 letters, digits, dot, dash or underscore.</span>
                <?= $err('username') ?>
            </label>
            <label class="field"><span class="field-label">E-mail</span>
                <input class="input" type="email" name="email" value="<?= e($in['email']) ?>" required maxlength="254" autocomplete="email">
                <span class="hint">We send a link to confirm it. Never shown to others.</span>
                <?= $err('email') ?>
            </label>
            <label class="field"><span class="field-label">Password</span>
                <input class="input" type="password" name="password" required minlength="12" maxlength="200" autocomplete="new-password">
                <span class="hint">At least 12 characters.</span>
                <?= $err('password') ?>
            </label>
            <label class="field"><span class="field-label">Password again</span>
                <input class="input" type="password" name="password2" required minlength="12" maxlength="200" autocomplete="new-password">
                <?= $err('password2') ?>
            </label>
            <button type="submit" class="btn accent big block">Create account</button>
        </form>
    </div>
    <p class="below muted">Already have an account? <a href="<?= e($base) ?>/login">Sign in</a></p>
    <p class="below"><a class="btn link" href="<?= e($base) ?>/play">‹ Play without an account</a></p>
</div>
