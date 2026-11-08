<?php
/** @var string $base @var string $csrf @var list<array> $admins @var array $me */
use function BlackBox\Server\{e, actionButton, shortDate};
?>
<h1>Admins</h1>
<table>
    <thead><tr><th>Username</th><th>Status</th><th>2FA</th><th>Created</th><th>Last sign-in</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($admins as $a): ?>
        <tr>
            <td><?= e($a['username']) ?><?= (int)$a['id'] === (int)$me['id'] ? ' <span class="muted">(you)</span>' : '' ?></td>
            <td><?= (int)$a['is_active'] ? 'Active' : '<span class="muted">Disabled</span>' ?><?= (int)$a['must_change_password'] ? ' · must change password' : '' ?></td>
            <td><?= (int)$a['has_2fa'] ? 'On' : '<span class="muted">Not set up</span>' ?></td>
            <td><?= e(shortDate($a['created_at'])) ?></td>
            <td><?= e(shortDate($a['last_login_at'])) ?></td>
            <td class="actions">
                <?php if ((int)$a['id'] !== (int)$me['id']): ?>
                    <?= (int)$a['is_active']
                        ? actionButton($base, $csrf, "/admin/admins/{$a['id']}/disable", 'Disable', 'danger', "Disable {$a['username']}?")
                        : actionButton($base, $csrf, "/admin/admins/{$a['id']}/enable", 'Enable') ?>
                    <?= actionButton($base, $csrf, "/admin/admins/{$a['id']}/reset-2fa", 'Reset 2FA', '', "Reset 2FA for {$a['username']}? They must set it up again at their next sign-in.") ?>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<section class="card narrow">
    <h2>Add an admin</h2>
    <p class="muted small">They get a one-time password, and must choose their own password and set up 2FA when they first sign in.</p>
    <form method="post" class="form" action="<?= e($base) ?>/admin/admins">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <label>Username <input name="username" required pattern="[A-Za-z0-9._-]{3,40}" autocomplete="off"></label>
        <button type="submit" class="primary">Add admin</button>
    </form>
</section>
