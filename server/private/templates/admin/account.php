<?php
/** @var string $base @var string $csrf @var array $me @var int $codesLeft */
use function BlackBox\Server\{e, actionButton};
?>
<h1>Account</h1>
<div class="cards two">
    <section class="card">
        <h2>Change password</h2>
        <form method="post" class="form" action="<?= e($base) ?>/admin/account/password">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
            <label>New password (at least 12 characters) <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
            <label>New password again <input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>
            <button type="submit" class="primary">Change password</button>
        </form>
    </section>
    <section class="card">
        <h2>Two-factor authentication</h2>
        <p>2FA is <strong>on</strong>. You have <strong><?= $codesLeft ?></strong> unused recovery codes.</p>
        <p><?= actionButton($base, $csrf, '/admin/account/recovery-codes', 'Make new recovery codes', '', 'Your old recovery codes will stop working. Continue?') ?></p>
        <p class="muted small">New phone? Reset your 2FA below; you will set it up again when you sign in.</p>
        <p><?= actionButton($base, $csrf, "/admin/admins/{$me['id']}/reset-2fa", 'Reset my 2FA and sign out', 'danger', 'Reset your 2FA? You will be signed out and must set it up again.') ?></p>
    </section>
</div>
