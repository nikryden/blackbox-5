<?php
/** @var string $base @var string $csrf @var array $counts @var array|null $users @var list<array> $pendingApps @var list<array> $latestScores */
use function BlackBox\Server\{e, actionButton, duration, shortDate};
?>
<h1>Dashboard</h1>
<div class="stats">
    <a class="stat <?= $counts['pending'] > 0 ? 'attention' : '' ?>" href="<?= e($base) ?>/admin/apps?status=pending"><b><?= (int)$counts['pending'] ?></b> apps waiting</a>
    <a class="stat" href="<?= e($base) ?>/admin/apps?status=approved"><b><?= (int)$counts['approved'] ?></b> approved apps</a>
    <a class="stat" href="<?= e($base) ?>/admin/players"><b><?= (int)$counts['players'] ?></b> players</a>
    <a class="stat" href="<?= e($base) ?>/admin/games"><b><?= (int)$counts['games'] ?></b> games</a>
    <span class="stat"><b><?= (int)$counts['scores'] ?></b> plays (<?= (int)$counts['scores_today'] ?> today)</span>
</div>
<?php if ($users !== null): ?>
<div class="stats">
    <a class="stat" href="<?= e($base) ?>/admin/users"><b><?= $users['total'] ?></b> users (<?= $users['new_today'] ?> new today)</a>
    <a class="stat" href="<?= e($base) ?>/admin/users?status=unverified"><b><?= $users['unverified'] ?></b> not confirmed</a>
    <a class="stat <?= $users['paused'] > 0 ? 'attention' : '' ?>" href="<?= e($base) ?>/admin/users?status=paused"><b><?= $users['paused'] ?></b> paused</a>
    <a class="stat" href="<?= e($base) ?>/admin/users?status=banned"><b><?= $users['banned'] ?></b> banned</a>
    <a class="stat" href="<?= e($base) ?>/admin/users?status=no2fa"><b><?= $users['total'] - $users['with_2fa'] ?></b> without 2FA</a>
</div>
<?php else: ?>
<div class="flash info">The database needs an update for user accounts. <a href="<?= e($base) ?>/admin/settings#database">Settings → Apply migrations</a></div>
<?php endif; ?>

<section class="card">
    <h2>Apps waiting for approval</h2>
    <?php if ($pendingApps === []): ?>
        <p class="muted">None.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Name</th><th>Machine</th><th>Version</th><th>Registered</th><th>IP</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($pendingApps as $app): ?>
                <tr>
                    <td><?= e($app['name']) ?><br><code class="small muted"><?= e($app['id']) ?></code></td>
                    <td><?= e($app['machine']) ?></td>
                    <td><?= e($app['app_version']) ?></td>
                    <td><?= e(shortDate($app['created_at'])) ?></td>
                    <td><?= e($app['registered_ip']) ?></td>
                    <td class="actions">
                        <?= actionButton($base, $csrf, "/admin/apps/{$app['id']}/approve", 'Approve', 'primary') ?>
                        <?= actionButton($base, $csrf, "/admin/apps/{$app['id']}/reject", 'Reject', 'danger', 'Reject this app?') ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Latest plays</h2>
    <table>
        <thead><tr><th>When (UTC)</th><th>Game</th><th>Player</th><th>Result</th><th class="num">Points</th><th class="num">Time</th></tr></thead>
        <tbody>
        <?php foreach ($latestScores as $s): ?>
            <tr>
                <td><?= e(shortDate($s['added_at'])) ?></td>
                <td><a href="<?= e($base) ?>/admin/games/<?= e($s['game_code']) ?>"><?= e($s['game_name']) ?></a></td>
                <td><?= e($s['player_name']) ?></td>
                <td class="outcome <?= e(strtolower($s['outcome'])) ?>"><?= e($s['outcome']) ?></td>
                <td class="num"><?= (int)$s['score'] ?></td>
                <td class="num"><?= e(duration((int)$s['game_time_ms'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
