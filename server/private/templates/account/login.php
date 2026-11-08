<?php
/** @var string $base @var string $csrf @var string|null $error @var string|null $blocked @var string $login @var string $next
 * @var string|null $endedBecause */
use function BlackBox\Server\e;
?>
<div class="auth">
    <h1 class="brand-title"><a href="<?= e($base) ?>/">BLACKBOX</a></h1>
    <p class="lead muted">Sign in to put your scores and games online.</p>
    <?php if ($endedBecause): ?><div class="notice info"><?= e($endedBecause) ?></div><?php endif; ?>
    <div class="card">
        <h2 class="section-title">Sign in</h2>
        <?php if ($error): ?>
            <div class="notice <?= $blocked ? 'warning' : 'error' ?>" role="alert">
                <?= e($error) ?>
                <?php if ($blocked === 'unverified'): ?> <a href="<?= e($base) ?>/verify/resend">Send a new link</a><?php endif; ?>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= e($base) ?>/login">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <label class="field"><span class="field-label">Username or e-mail</span>
                <input class="input" name="login" value="<?= e($login) ?>" required autocomplete="username" autocapitalize="off" spellcheck="false" autofocus>
            </label>
            <label class="field"><span class="field-label">Password</span>
                <input class="input" type="password" name="password" required autocomplete="current-password">
            </label>
            <button type="submit" class="btn accent big block">Sign in</button>
        </form>
        <p class="below small"><a href="<?= e($base) ?>/forgot">Forgot your password?</a></p>
    </div>
    <p class="below muted">New here? <a href="<?= e($base) ?>/register">Create an account</a></p>
    <p class="below"><a class="btn link" href="<?= e($base) ?>/play">‹ Play without signing in</a></p>
</div>
