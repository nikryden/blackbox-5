<?php
/** @var string $base @var string $csrf @var list<array> $apps @var string $status */
use function BlackBox\Server\{e, actionButton, shortDate};

$filters = ['' => 'All', 'pending' => 'Waiting', 'approved' => 'Approved', 'revoked' => 'Revoked', 'rejected' => 'Rejected'];
?>
<h1>Apps</h1>
<p class="muted">Every installed copy of BlackBox registers with its own key. It can use the API only after you approve it.</p>
<nav class="segment">
    <?php foreach ($filters as $value => $label): ?>
        <a href="<?= e($base) ?>/admin/apps<?= $value !== '' ? '?status=' . e($value) : '' ?>" class="<?= $status === $value ? 'on' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($apps === []): ?><p class="muted">No apps.</p><?php endif; ?>
<?php foreach ($apps as $app): ?>
    <article class="card app status-<?= e($app['status']) ?>">
        <header>
            <h3><?= e($app['name']) ?> <span class="tag <?= e($app['status']) ?>"><?= e($app['status']) ?></span></h3>
            <div class="actions">
                <?php if ($app['status'] !== 'approved' && $app['public_key'] !== ''): ?>
                    <?= actionButton($base, $csrf, "/admin/apps/{$app['id']}/approve", 'Approve', 'primary') ?>
                <?php endif; ?>
                <?php if ($app['status'] === 'pending'): ?>
                    <?= actionButton($base, $csrf, "/admin/apps/{$app['id']}/reject", 'Reject', '', 'Reject this app?') ?>
                <?php endif; ?>
                <?php if ($app['status'] === 'approved'): ?>
                    <?= actionButton($base, $csrf, "/admin/apps/{$app['id']}/revoke", 'Revoke access', 'danger', 'Revoke this app? It will no longer be able to use the API.') ?>
                <?php endif; ?>
                <?= actionButton($base, $csrf, "/admin/apps/{$app['id']}/new-key", 'Allow new key', '', 'Allow this app to register a new key? It must then be approved again.') ?>
                <?= actionButton($base, $csrf, "/admin/apps/{$app['id']}/delete", 'Delete', 'danger', 'Delete this app with all its players and scores? This can\'t be undone.') ?>
            </div>
        </header>
        <dl class="facts">
            <dt>App ID</dt><dd><code><?= e($app['id']) ?></code></dd>
            <dt>Key</dt><dd><?= $app['key_fingerprint'] !== '' ? '<code title="SHA-256 fingerprint">' . e(substr((string)$app['key_fingerprint'], 0, 16)) . '…</code>' : '<em>none: waiting for a new key</em>' ?></dd>
            <dt>Machine</dt><dd><?= e($app['machine'] ?: '–') ?> · version <?= e($app['app_version'] ?: '–') ?></dd>
            <dt>Registered</dt><dd><?= e(shortDate($app['created_at'])) ?> from <?= e($app['registered_ip']) ?></dd>
            <dt>Decision</dt><dd><?= $app['decided_at'] ? e(shortDate($app['decided_at']) . ' by ' . $app['decided_by']) : '–' ?></dd>
            <dt>Last seen</dt><dd><?= e(shortDate($app['last_seen_at'])) ?></dd>
            <dt>Usage</dt><dd><?= (int)$app['players'] ?> players · <?= (int)$app['scores'] ?> plays</dd>
        </dl>
        <form method="post" class="notes" action="<?= e($base) ?>/admin/apps/<?= e($app['id']) ?>/notes">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="_return" value="/admin/apps<?= $status !== '' ? '?status=' . e($status) : '' ?>">
            <input name="notes" value="<?= e($app['notes']) ?>" placeholder="Notes (e.g. whose computer this is)" maxlength="500" aria-label="Notes">
            <button type="submit">Save</button>
        </form>
    </article>
<?php endforeach; ?>
