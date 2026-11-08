<?php
/** @var string $base @var string $csrf @var array<string,mixed> $user @var array<string,mixed>|null $stats
 * @var list<array<string,mixed>> $devices @var int $codesLeft @var bool $twoFactorRequired */
use function BlackBox\Server\{e, duration, shortDate};
// Every form here asks for the password. The (visually hidden) username field is for the browser's password
// manager: without it, the browser fills the saved username into the first text field (e.g. the new e-mail).
$hidden = '<input type="hidden" name="_csrf" value="' . e($csrf) . '">'
    . '<input type="text" class="visually-hidden" name="username" autocomplete="username" value="' . e($user['username']) . '" tabindex="-1" aria-hidden="true" readonly>';
$stat = static fn(string $label, mixed $value) => '<div><span class="field-label">' . e($label) . '</span><div class="stat-value">' . e($value ?? '–') . '</div></div>';
?>
<div class="page-head">
    <a class="btn link back-link" href="<?= e($base) ?>/play">‹ Menu</a>
</div>
<div class="page-head">
    <h1 class="page-title">Account</h1>
</div>

<div class="cols">
    <div>
        <section class="card">
            <h2 class="section-title">Profile</h2>
            <div class="grid2">
                <div><span class="field-label">Username</span><strong><?= e($user['username']) ?></strong></div>
                <div><span class="field-label">Member since</span><?= e(substr((string)$user['created_at'], 0, 10)) ?></div>
                <div><span class="field-label">E-mail</span><?= e($user['email']) ?></div>
                <div><span class="field-label">Last sign-in</span><?= e(shortDate($user['last_login_at'])) ?> UTC</div>
            </div>
            <p class="muted small">Your username is shown on the leaderboards. It can't be changed.</p>
        </section>

        <section class="card">
            <h2 class="section-title">Change password</h2>
            <form method="post" action="<?= e($base) ?>/account/password">
                <?= $hidden ?>
                <label class="field"><span class="field-label">Current password</span>
                    <input class="input" type="password" name="current" required autocomplete="current-password"></label>
                <label class="field"><span class="field-label">New password (at least 12 characters)</span>
                    <input class="input" type="password" name="password" required minlength="12" maxlength="200" autocomplete="new-password"></label>
                <label class="field"><span class="field-label">New password again</span>
                    <input class="input" type="password" name="password2" required minlength="12" maxlength="200" autocomplete="new-password"></label>
                <button type="submit" class="btn accent">Change password</button>
                <span class="hint">Other browsers and the app are signed out.</span>
            </form>
        </section>

        <section class="card">
            <h2 class="section-title">Change e-mail</h2>
            <form method="post" action="<?= e($base) ?>/account/email">
                <?= $hidden ?>
                <p class="muted small">Now: <?= e($user['email']) ?></p>
                <label class="field"><span class="field-label">New e-mail address</span>
                    <input class="input" type="email" name="email" required maxlength="254" autocomplete="off" placeholder="new@example.com"></label>
                <label class="field"><span class="field-label">Current password</span>
                    <input class="input" type="password" name="current" required autocomplete="current-password"></label>
                <button type="submit" class="btn">Send confirmation link</button>
            </form>
        </section>
    </div>

    <div>
        <section class="card">
            <h2 class="section-title">Two-factor authentication</h2>
            <?php if ($user['totp_secret']): ?>
                <p><span class="success-text">● On.</span> Signing in asks for a code from your authenticator app.
                    <span class="muted"><?= (int)$codesLeft ?> recovery codes left.</span></p>
                <form method="post" action="<?= e($base) ?>/account/recovery-codes" class="row">
                    <?= $hidden ?>
                    <input class="input grow" type="password" name="current" required placeholder="Current password" autocomplete="current-password" aria-label="Current password">
                    <button type="submit" class="btn">New recovery codes</button>
                </form>
                <?php if (!$twoFactorRequired): ?>
                    <details class="danger-zone">
                        <summary>Turn off</summary>
                        <form method="post" action="<?= e($base) ?>/account/2fa-disable" data-confirm="Turn off two-factor authentication?">
                            <?= $hidden ?>
                            <label class="field"><span class="field-label">Current password</span>
                                <input class="input" type="password" name="current" required autocomplete="current-password"></label>
                            <label class="field"><span class="field-label">Code from the app</span>
                                <input class="input" name="code" required maxlength="12" inputmode="numeric" autocomplete="one-time-code"></label>
                            <button type="submit" class="btn danger">Turn off two-factor authentication</button>
                        </form>
                    </details>
                <?php else: ?>
                    <p class="muted small">Required on this site.</p>
                <?php endif; ?>
            <?php else: ?>
                <p class="muted">Protect your account with a code from an authenticator app on your phone.</p>
                <a class="btn accent" href="<?= e($base) ?>/account/2fa">Turn on</a>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2 class="section-title">Signed-in apps</h2>
            <?php if ($devices === []): ?>
                <p class="muted">The BlackBox app is not signed in anywhere. In the app: Settings → Online → Sign in.</p>
            <?php else: ?>
                <ul class="list-plain">
                    <?php foreach ($devices as $d): ?>
                        <li>
                            <div class="grow">
                                <strong><?= e($d['name'] !== '' ? $d['name'] : ($d['machine'] ?: 'BlackBox app')) ?></strong>
                                <div class="muted small">Signed in <?= e(shortDate($d['created_at'])) ?> · last used <?= e(shortDate($d['last_used_at'])) ?></div>
                            </div>
                            <form method="post" action="<?= e($base) ?>/account/device-signout">
                                <?= $hidden ?><input type="hidden" name="device" value="<?= (int)$d['id'] ?>">
                                <button type="submit" class="btn small">Sign out</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <form method="post" action="<?= e($base) ?>/account/signout-everywhere" data-confirm="Sign out from every other browser and app?">
                <?= $hidden ?><button type="submit" class="btn link">Sign out everywhere else</button>
            </form>
        </section>

        <?php if ($stats): ?>
        <section class="card">
            <h2 class="section-title">Your statistics</h2>
            <div class="stats">
                <?= $stat('Plays', $stats['plays']) ?>
                <?= $stat('Solved', $stats['solved']) ?>
                <?= $stat('Solve rate', $stats['solveRate'] !== null ? $stats['solveRate'] . ' %' : null) ?>
                <?= $stat('Best score', $stats['bestScore']) ?>
                <?= $stat('Average score', $stats['avgScore']) ?>
                <?= $stat('Best time', $stats['bestTimeMs'] !== null ? duration($stats['bestTimeMs']) : null) ?>
                <?= $stat('First places', $stats['leads']) ?>
                <?= $stat('Games created', $stats['gamesCreated']) ?>
            </div>
        </section>
        <?php endif; ?>

        <section class="card">
            <details class="danger-zone">
                <summary>Remove account</summary>
                <p class="muted small">Removes your account and all your scores. Games you created stay, without your name. This can't be undone.</p>
                <form method="post" action="<?= e($base) ?>/account/delete" data-confirm="Remove your account and all your scores for good?">
                    <?= $hidden ?>
                    <label class="field"><span class="field-label">Type your username</span>
                        <input class="input" name="confirm" required autocomplete="off"></label>
                    <label class="field"><span class="field-label">Current password</span>
                        <input class="input" type="password" name="current" required autocomplete="current-password"></label>
                    <?php if ($user['totp_secret']): ?>
                        <label class="field"><span class="field-label">Code from the app</span>
                            <input class="input" name="code" required maxlength="12" inputmode="numeric" autocomplete="one-time-code"></label>
                    <?php endif; ?>
                    <button type="submit" class="btn danger">Remove my account</button>
                </form>
            </details>
        </section>
    </div>
</div>
