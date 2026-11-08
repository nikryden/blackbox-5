<?php
/** @var string $base @var string $csrf @var string|null $error @var string $next */
use function BlackBox\Server\e;
?>
<div class="auth">
    <h1 class="brand-title"><a href="<?= e($base) ?>/">BLACKBOX</a></h1>
    <div class="card">
        <h2 class="section-title">Two-factor authentication</h2>
        <p class="muted">Enter the 6-digit code from your authenticator app. Lost your phone? Use one of your recovery codes.</p>
        <?php if ($error): ?><div class="notice error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= e($base) ?>/login/verify">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <label class="field"><span class="field-label">Code</span>
                <input class="input otp" name="code" required maxlength="12" inputmode="numeric" autocomplete="one-time-code" autofocus>
            </label>
            <button type="submit" class="btn accent big block">Continue</button>
        </form>
    </div>
    <p class="below"><a class="btn link" href="<?= e($base) ?>/login">‹ Back</a></p>
</div>
