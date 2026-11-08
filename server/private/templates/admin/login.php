<?php
/** @var string $base @var string $csrf @var string|null $error @var string $username */
use function BlackBox\Server\e;
?>
<h1>Sign in</h1>
<?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form" action="<?= e($base) ?>/admin/login">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <label>Username <input name="username" value="<?= e($username) ?>" required autocomplete="username" autofocus></label>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <button type="submit" class="primary">Continue</button>
</form>
<p class="muted small">You will be asked for a code from your authenticator app next.</p>
