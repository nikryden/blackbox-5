<?php
/** @var string $base @var string $csrf @var string|null $error */
use function BlackBox\Server\e;
?>
<h1>Two-factor authentication</h1>
<p class="muted">Enter the 6-digit code from your authenticator app.</p>
<?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form" action="<?= e($base) ?>/admin/login/verify">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <label>Code <input name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus maxlength="12" class="otp"></label>
    <button type="submit" class="primary">Sign in</button>
</form>
<p class="muted small">Lost your phone? Enter one of your recovery codes instead (e.g. <code>abcde-fghij</code>).</p>
