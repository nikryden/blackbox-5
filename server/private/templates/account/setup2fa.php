<?php
/** @var string $base @var string $csrf @var string $secret @var string $uri @var string|null $error @var bool $forced */
use function BlackBox\Server\e;
?>
<div class="auth">
    <h1 class="brand-title"><a href="<?= e($base) ?>/">BLACKBOX</a></h1>
    <div class="card">
        <h2 class="section-title">Turn on two-factor authentication</h2>
        <?php if ($forced): ?>
            <div class="notice info">This site requires two-factor authentication. Set it up to continue.</div>
        <?php endif; ?>
        <ol class="muted">
            <li>Open an authenticator app on your phone (Microsoft Authenticator, Google Authenticator, 1Password, …).</li>
            <li>Scan this QR code, or type the key by hand.</li>
            <li>Enter the 6-digit code the app shows.</li>
        </ol>
        <div class="qr" id="qr" data-uri="<?= e($uri) ?>"></div>
        <code class="secret"><?= e($secret) ?></code>
        <?php if ($error): ?><div class="notice error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= e($base) ?>/account/2fa">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <label class="field"><span class="field-label">Code</span>
                <input class="input otp" name="code" required maxlength="6" inputmode="numeric" autocomplete="one-time-code" autofocus>
            </label>
            <button type="submit" class="btn accent big block">Turn on</button>
        </form>
    </div>
    <?php if (!$forced): ?>
        <p class="below"><a class="btn link" href="<?= e($base) ?>/account">‹ Back to your account</a></p>
    <?php endif; ?>
</div>
