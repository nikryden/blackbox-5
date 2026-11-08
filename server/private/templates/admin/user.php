<?php
/**
 * One user: facts, statistics, plays per month, recent plays and games, apps, IPs, events and the actions.
 * @var string $base @var string $csrf @var array $user @var array $stats @var array<string, array{plays:int, solved:int}> $byMonth
 * @var list<array> $scores @var list<array> $games @var list<array> $devices @var list<array> $ips @var list<array> $events @var int $codesLeft
 */
use function BlackBox\Server\{e, actionButton, duration, shortDate, displayCode};
$id = $user['id'];
$hidden = '<input type="hidden" name="_csrf" value="' . e($csrf) . '"><input type="hidden" name="_return" value="/admin/users/' . e($id) . '">';
$stat = static fn(string $label, mixed $value) => '<span class="stat"><b>' . e($value ?? '–') . '</b> ' . e($label) . '</span>';
$max = max(1, ...array_column($byMonth, 'plays'));
?>
<p><a href="<?= e($base) ?>/admin/users">‹ Users</a></p>
<h1><?= e($user['username']) ?> <span class="tag <?= e($user['status']) ?>"><?= e($user['status']) ?></span></h1>
<?php if ($user['status'] !== 'active'): ?>
    <div class="flash <?= $user['status'] === 'banned' ? 'error' : 'info' ?>">
        <?= $user['status'] === 'banned' ? 'Banned' : 'Paused' . ($user['paused_until'] ? ' until ' . e(shortDate($user['paused_until'])) . ' UTC' : ' until further notice') ?>
        by <?= e($user['status_changed_by'] ?? '?') ?> on <?= e(shortDate($user['status_changed_at'])) ?>.
        <?php if ($user['status_reason'] !== ''): ?>Reason: <?= e($user['status_reason']) ?><?php endif; ?>
    </div>
<?php endif; ?>

<div class="split">
    <section class="card">
        <h2>Account</h2>
        <dl class="facts">
            <dt>E-mail</dt><dd><?= e($user['email']) ?> <?= $user['email_verified_at'] ? '<span class="tag approved">confirmed</span>' : '<span class="tag pending">not confirmed</span>' ?></dd>
            <dt>Two-factor</dt><dd><?= $user['totp_secret'] ? 'On (' . (int)$codesLeft . ' recovery codes left)' : 'Off' ?></dd>
            <dt>Created</dt><dd><?= e(shortDate($user['created_at'])) ?> UTC from <?= e($user['created_ip']) ?></dd>
            <dt>Last sign-in</dt><dd><?= e(shortDate($user['last_login_at'])) ?> UTC from <?= e($user['last_login_ip']) ?></dd>
            <dt>User ID</dt><dd><code class="small"><?= e($id) ?></code></dd>
            <dt>Player ID</dt><dd><code class="small"><?= e($user['player_id']) ?></code></dd>
        </dl>
    </section>

    <section class="card">
        <h2>Actions</h2>
        <?php if ($user['status'] === 'active'): ?>
            <form method="post" class="form" action="<?= e($base) ?>/admin/users/<?= e($id) ?>/pause">
                <?= $hidden ?>
                <label>Pause until (empty = until further notice)<input type="date" name="until"></label>
                <label>Reason (shown to the user)<input name="reason" maxlength="300"></label>
                <button type="submit">Pause</button>
            </form>
            <form method="post" class="form" action="<?= e($base) ?>/admin/users/<?= e($id) ?>/ban" data-confirm="Ban <?= e($user['username']) ?>?">
                <?= $hidden ?>
                <label>Reason (shown to the user)<input name="reason" maxlength="300"></label>
                <button type="submit" class="danger">Ban</button>
            </form>
        <?php else: ?>
            <?= actionButton($base, $csrf, "/admin/users/$id/activate", $user['status'] === 'banned' ? 'Lift ban' : 'End pause', 'primary') ?>
        <?php endif; ?>
        <p class="actions">
            <?php if (!$user['email_verified_at']): ?>
                <?= actionButton($base, $csrf, "/admin/users/$id/resend", 'Send new confirmation link') ?>
                <?= actionButton($base, $csrf, "/admin/users/$id/verify", 'Mark e-mail confirmed', '', 'Mark the e-mail address as confirmed without a link?') ?>
            <?php endif; ?>
            <?php if ($user['totp_secret']): ?>
                <?= actionButton($base, $csrf, "/admin/users/$id/reset-2fa", 'Turn off 2FA', '', 'Turn off two-factor authentication for this user (e.g. lost phone and recovery codes)?') ?>
            <?php endif; ?>
            <?= actionButton($base, $csrf, "/admin/users/$id/signout", 'Sign out everywhere', '', 'Sign this user out of every browser and app?') ?>
        </p>
        <details>
            <summary class="danger-text">Remove user</summary>
            <form method="post" class="form" action="<?= e($base) ?>/admin/users/<?= e($id) ?>/delete"
                  data-confirm="Remove <?= e($user['username']) ?> and all their scores for good?">
                <?= $hidden ?>
                <p class="small muted">Removes the account and all its scores. Games they created stay, without a creator.</p>
                <label>Type the username to confirm<input name="confirm" required autocomplete="off"></label>
                <button type="submit" class="danger">Remove user</button>
            </form>
        </details>
    </section>
</div>

<section class="card">
    <h2>Statistics</h2>
    <div class="stats">
        <?= $stat('plays', $stats['plays']) ?>
        <?= $stat('solved', $stats['solved']) ?>
        <?= $stat('failed', $stats['failed']) ?>
        <?= $stat('timed out', $stats['timedOut']) ?>
        <?= $stat('gave up', $stats['gaveUp']) ?>
        <?= $stat('solve rate', $stats['solveRate'] !== null ? $stats['solveRate'] . ' %' : null) ?>
    </div>
    <div class="stats">
        <?= $stat('best score', $stats['bestScore']) ?>
        <?= $stat('average score', $stats['avgScore']) ?>
        <?= $stat('best time', $stats['bestTimeMs'] !== null ? duration($stats['bestTimeMs']) : null) ?>
        <?= $stat('average time', $stats['avgTimeMs'] !== null ? duration($stats['avgTimeMs']) : null) ?>
        <?= $stat('first places', $stats['leads']) ?>
        <?= $stat('games played', $stats['gamesPlayed']) ?>
        <?= $stat('games created', $stats['gamesCreated']) ?>
    </div>
    <p class="muted small">
        <?= (int)$stats['webPlays'] ?> plays on the web, <?= (int)$stats['appPlays'] ?> in the app.
        First play <?= e(shortDate($stats['firstPlay'])) ?>, last <?= e(shortDate($stats['lastPlay'])) ?>.
    </p>
    <h3>Plays per month</h3>
    <svg class="bars" viewBox="0 0 600 150" role="img" aria-label="Plays per month, last 12 months">
        <?php $i = 0; foreach ($byMonth as $month => $m): $h = (int)round(110 * $m['plays'] / $max); $hs = (int)round(110 * $m['solved'] / $max); $x = 10 + $i * 49; ?>
            <rect class="bar-all" x="<?= $x ?>" y="<?= 120 - $h ?>" width="36" height="<?= $h ?>" rx="3"><title><?= e($month) ?>: <?= $m['plays'] ?> plays, <?= $m['solved'] ?> solved</title></rect>
            <rect class="bar-solved" x="<?= $x ?>" y="<?= 120 - $hs ?>" width="36" height="<?= $hs ?>" rx="3"><title><?= e($month) ?>: <?= $m['solved'] ?> solved</title></rect>
            <?php if ($m['plays'] > 0): ?><text class="bar-value" x="<?= $x + 18 ?>" y="<?= 114 - $h ?>" text-anchor="middle"><?= $m['plays'] ?></text><?php endif; ?>
            <text class="bar-label" x="<?= $x + 18 ?>" y="138" text-anchor="middle"><?= e(substr($month, 5)) ?></text>
        <?php $i++; endforeach; ?>
    </svg>
    <p class="small muted"><span class="key key-all"></span> all plays <span class="key key-solved"></span> solved</p>
</section>

<div class="split">
    <section class="card">
        <h2>Recent plays</h2>
        <?php if ($scores === []): ?><p class="muted">None yet.</p><?php else: ?>
        <table>
            <thead><tr><th>Game</th><th>Result</th><th class="num">Points</th><th class="num">Time</th><th>From</th><th>When</th></tr></thead>
            <tbody>
            <?php foreach ($scores as $s): ?>
                <tr>
                    <td><a href="<?= e($base) ?>/admin/games/<?= e($s['game_code']) ?>"><?= e($s['game_name']) ?></a></td>
                    <td class="outcome <?= e(strtolower($s['outcome'])) ?>"><?= e($s['outcome']) ?></td>
                    <td class="num"><?= (int)$s['score'] ?></td>
                    <td class="num"><?= e(duration((int)$s['game_time_ms'])) ?></td>
                    <td><?= e($s['source']) ?></td>
                    <td><?= e(shortDate($s['added_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>
    <section class="card">
        <h2>Games created</h2>
        <?php if ($games === []): ?><p class="muted">None.</p><?php else: ?>
        <table>
            <thead><tr><th>Name</th><th>Code</th><th class="num">Atoms</th><th class="num">Plays</th></tr></thead>
            <tbody>
            <?php foreach ($games as $g): ?>
                <tr>
                    <td><a href="<?= e($base) ?>/admin/games/<?= e($g['code']) ?>"><?= e($g['name']) ?></a></td>
                    <td><code><?= e(displayCode($g['code'])) ?></code></td>
                    <td class="num"><?= (int)$g['atoms'] ?></td>
                    <td class="num"><?= (int)$g['plays'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>
</div>

<div class="split">
    <section class="card">
        <h2>Signed-in apps</h2>
        <?php if ($devices === []): ?><p class="muted">None.</p><?php else: ?>
        <table>
            <thead><tr><th>Name</th><th>Signed in</th><th>Last used</th><th>IP</th></tr></thead>
            <tbody>
            <?php foreach ($devices as $d): ?>
                <tr><td><?= e($d['name'] ?: ($d['machine'] ?? '')) ?></td><td><?= e(shortDate($d['created_at'])) ?></td>
                    <td><?= e(shortDate($d['last_used_at'])) ?></td><td><?= e($d['last_ip']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        <h2>IP addresses</h2>
        <?php if ($ips === []): ?><p class="muted">None logged.</p><?php else: ?>
        <table>
            <thead><tr><th>IP</th><th class="num">Events</th><th>Last</th></tr></thead>
            <tbody>
            <?php foreach ($ips as $ip): ?>
                <tr><td><?= e($ip['ip']) ?></td><td class="num"><?= (int)$ip['times'] ?></td><td><?= e(shortDate($ip['last'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>
    <section class="card">
        <h2>Events</h2>
        <?php if ($events === []): ?><p class="muted">None.</p><?php else: ?>
        <table>
            <thead><tr><th>When (UTC)</th><th>Who</th><th>Action</th><th>Details</th></tr></thead>
            <tbody>
            <?php foreach ($events as $ev): ?>
                <tr><td><?= e(shortDate($ev['at'])) ?></td><td><?= e($ev['actor']) ?></td><td><code><?= e($ev['action']) ?></code></td>
                    <td class="small"><?= e($ev['details']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        <p><a href="<?= e($base) ?>/admin/audit?q=<?= e(rawurlencode($user['username'])) ?>">All events in the audit log ›</a></p>
    </section>
</div>
