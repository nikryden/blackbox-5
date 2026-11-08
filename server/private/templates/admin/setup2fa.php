<?php
/** @var string $base @var string $csrf @var string $secret @var string $uri @var string|null $error */
use function BlackBox\Server\e;
?>
<h1>Set up two-factor authentication</h1>
<ol class="steps">
    <li>Open an authenticator app on your phone (Microsoft Authenticator, Google Authenticator, 1Password, …).</li>
    <li>Scan this QR code, or enter the key by hand.</li>
</ol>
<div class="qr" id="qr" data-uri="<?= e($uri) ?>"></div>
<p class="center"><code class="secret"><?= e($secret) ?></code></p>
<?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form" action="<?= e($base) ?>/admin/setup-2fa">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <label>3. Enter the 6-digit code the app shows
        <input name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="6" class="otp" autofocus>
    </label>
    <button type="submit" class="primary">Turn on 2FA</button>
</form>
