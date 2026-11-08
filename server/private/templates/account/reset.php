<?php
/** @var string $base @var string $csrf @var string $token @var string|null $error */
use function BlackBox\Server\e;
?>
<div class="auth">
    <h1 class="brand-title"><a href="<?= e($base) ?>/">BLACKBOX</a></h1>
    <div class="card">
        <h2 class="section-title">Choose a new password</h2>
        <?php if ($error): ?><div class="notice error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= e($base) ?>/reset">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <label class="field"><span class="field-label">New password</span>
                <input class="input" type="password" name="password" required minlength="12" maxlength="200" autocomplete="new-password" autofocus>
                <span class="hint">At least 12 characters.</span>
            </label>
            <label class="field"><span class="field-label">New password again</span>
                <input class="input" type="password" name="password2" required minlength="12" maxlength="200" autocomplete="new-password">
            </label>
            <button type="submit" class="btn accent big block">Save password</button>
        </form>
    </div>
</div>
