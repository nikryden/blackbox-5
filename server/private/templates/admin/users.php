<?php
/** @var string $base @var list<array> $users @var string $search @var string $status @var int $page @var int $pages @var int $total */
use function BlackBox\Server\{e, shortDate};
$filters = ['' => 'All', 'active' => 'Active', 'paused' => 'Paused', 'banned' => 'Banned', 'unverified' => 'Not confirmed', 'no2fa' => 'Without 2FA'];
?>
<h1>Users</h1>
<form class="toolbar" method="get">
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search username or e-mail" aria-label="Search">
    <select name="status" aria-label="Show">
        <?php foreach ($filters as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit">Search</button>
    <span class="muted"><?= $total ?> users</span>
</form>
<table>
    <thead><tr><th>Username</th><th>E-mail</th><th>Status</th><th>2FA</th><th class="num">Plays</th><th class="num">Games made</th><th>Created</th><th>Last sign-in</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
        <tr>
            <td><a href="<?= e($base) ?>/admin/users/<?= e($u['id']) ?>"><strong><?= e($u['username']) ?></strong></a></td>
            <td><?= e($u['email']) ?><?php if ($u['email_verified_at'] === null): ?> <span class="tag pending">not confirmed</span><?php endif; ?></td>
            <td><span class="tag <?= e($u['status']) ?>"><?= e($u['status']) ?></span>
                <?php if ($u['status'] === 'paused' && $u['paused_until']): ?><span class="small muted">until <?= e(shortDate($u['paused_until'])) ?></span><?php endif; ?></td>
            <td><?= $u['totp_secret'] ? 'On' : '<span class="muted">Off</span>' ?></td>
            <td class="num"><?= (int)$u['plays'] ?></td>
            <td class="num"><?= (int)$u['games'] ?></td>
            <td><?= e(shortDate($u['created_at'])) ?></td>
            <td><?= e(shortDate($u['last_login_at'])) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if ($users === []): ?><tr><td colspan="8" class="muted">No users match.</td></tr><?php endif; ?>
    </tbody>
</table>
<?php require __DIR__ . '/_pager.php'; ?>
