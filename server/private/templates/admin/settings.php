<?php
/**
 * @var string $base @var string $csrf @var bool $accounts @var bool $registrationOpen @var bool $requireApproval @var bool $require2fa
 * @var int $without2fa @var int $pendingApps @var string $siteUrl @var array $mail @var bool $mailPasswordSaved
 * @var array{host:string,port:string,name:string,user:string} $db @var array{current:int,latest:int,pending:array} $schema
 * @var string $dbServer @var array|null $dbTest @var array|null $dbForm @var string|null $manualConfig
 */
use function BlackBox\Server\e;
$hidden = '<input type="hidden" name="_csrf" value="' . e($csrf) . '">';
$check = static fn(string $name, bool $on) => '<input type="hidden" name="' . e($name) . '" value="0"><input type="checkbox" name="' . e($name) . '" value="1"' . ($on ? ' checked' : '') . '>';
$form = $dbForm ?? $db;
?>
<h1>Settings</h1>

<?php if (!$accounts): ?>
    <div class="flash error">The database is not up to date: user accounts and these settings need migration <?= (int)$schema['latest'] ?>.
        Apply it under <a href="#database">Database</a>.</div>
<?php else: ?>
<section class="card">
    <h2>Accounts and access</h2>
    <form method="post" class="form" action="<?= e($base) ?>/admin/settings/site">
        <?= $hidden ?>
        <label class="check"><?= $check('registration_open', $registrationOpen) ?> Anyone can create an account</label>
        <p class="small muted">Off: the Register page says registration is closed. Existing accounts keep working.</p>

        <label class="check"><?= $check('require_user_2fa', $require2fa) ?> Require two-factor authentication for all users</label>
        <p class="small muted">
            Users without 2FA must turn it on at their next sign-in before they can play online, and the app can't sign them in
            until they have. <strong><?= $without2fa ?></strong> users don't have 2FA now
            (<a href="<?= e($base) ?>/admin/users?status=no2fa">see who</a>).
        </p>

        <label class="check"><?= $check('require_app_approval', $requireApproval) ?> Approve each computer before it can use the API (the old way)</label>
        <p class="small muted">
            Off (normal): a signed-in user is enough; new computers are approved automatically.
            On: new computers wait on the <a href="<?= e($base) ?>/admin/apps">Apps</a> page (<?= $pendingApps ?> waiting), and approved
            computers may also upload for players without an account.
        </p>

        <label>Site address (used in e-mail links)
            <input name="site_url" value="<?= e($siteUrl) ?>" placeholder="https://blackbox5.nrc-gbg.se"></label>
        <button type="submit" class="primary">Save</button>
    </form>
</section>

<section class="card" id="mail">
    <h2>E-mail</h2>
    <p class="muted small">Used for account confirmation and password reset. one.com: server <code>send.one.com</code>, port 465, SSL,
        and the address and password of a mailbox on your domain (e.g. no-reply@…).</p>
    <form method="post" class="form" action="<?= e($base) ?>/admin/settings/mail" autocomplete="off">
        <?= $hidden ?>
        <div class="row">
            <label>Send with
                <select name="transport">
                    <option value="smtp" <?= ($mail['transport'] ?? 'smtp') === 'smtp' ? 'selected' : '' ?>>SMTP server</option>
                    <option value="mail" <?= ($mail['transport'] ?? '') === 'mail' ? 'selected' : '' ?>>PHP mail()</option>
                </select></label>
            <label>Server<input name="host" value="<?= e($mail['host'] ?? '') ?>" placeholder="send.one.com"></label>
            <label>Port<input name="port" value="<?= e((string)($mail['port'] ?? '465')) ?>" inputmode="numeric" size="6"></label>
            <label>Encryption
                <select name="encryption">
                    <?php foreach (['ssl' => 'SSL (465)', 'tls' => 'STARTTLS (587)', 'none' => 'None'] as $v => $l): ?>
                        <option value="<?= e($v) ?>" <?= ($mail['encryption'] ?? 'ssl') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select></label>
        </div>
        <div class="row">
            <label>Username<input name="username" value="<?= e($mail['username'] ?? '') ?>"></label>
            <label>Password<input type="password" name="password" placeholder="<?= $mailPasswordSaved ? '(saved, leave empty to keep)' : '' ?>" autocomplete="new-password"></label>
            <?php if ($mailPasswordSaved): ?><label class="check"><input type="checkbox" name="clear_password" value="1"> Forget the saved password</label><?php endif; ?>
        </div>
        <div class="row">
            <label>Sender address<input type="email" name="from" value="<?= e($mail['from'] ?? '') ?>" placeholder="no-reply@nrc-gbg.se"></label>
            <label>Sender name<input name="from_name" value="<?= e($mail['from_name'] ?? 'BlackBox') ?>"></label>
        </div>
        <button type="submit" class="primary">Save e-mail settings</button>
    </form>
    <form method="post" class="toolbar" action="<?= e($base) ?>/admin/settings/mail-test">
        <?= $hidden ?>
        <input type="email" name="to" required placeholder="Send a test e-mail to…" aria-label="Test address">
        <button type="submit">Send test e-mail</button>
    </form>
</section>
<?php endif; ?>

<section class="card" id="database">
    <h2>Database</h2>
    <dl class="facts">
        <dt>Connected to</dt><dd><code><?= e($db['name']) ?></code> on <code><?= e($db['host']) ?>:<?= e($db['port']) ?></code> as <code><?= e($db['user']) ?></code></dd>
        <dt>Server</dt><dd><?= e($dbServer) ?></dd>
        <dt>Schema version</dt><dd><?= (int)$schema['current'] ?> (this code needs <?= (int)$schema['latest'] ?>)</dd>
    </dl>
    <?php if ($schema['pending'] !== []): ?>
        <div class="flash info">Not applied yet: <?= e(implode(', ', $schema['pending'])) ?>. Make a backup first (phpMyAdmin → Export).</div>
        <form method="post" action="<?= e($base) ?>/admin/settings/migrate" data-confirm="Update the database now?">
            <?= $hidden ?><button type="submit" class="primary">Apply migrations</button>
        </form>
    <?php else: ?>
        <p class="muted small">The database is up to date.</p>
    <?php endif; ?>

    <h3>Use another database</h3>
    <p class="muted small">Test first. Switching creates the tables in an empty database (or applies missing migrations) and copies your
        admin account into it if it has none with your username. The data is <strong>not</strong> copied: export and import it with phpMyAdmin if you want to keep it.</p>
    <?php if ($manualConfig !== null): ?>
        <div class="flash error">The new database is ready, but <code>config.php</code> could not be saved by the server.
            Replace its contents with the text below (SFTP), then reload.</div>
        <textarea class="config" readonly rows="18"><?= e($manualConfig) ?></textarea>
    <?php endif; ?>
    <?php if ($dbTest !== null): ?>
        <?php if ($dbTest['message'] ?? null): ?>
            <div class="flash error"><?= e($dbTest['message']) ?></div>
        <?php elseif ($dbTest['ok']): ?>
            <div class="flash success">Connected: <?= e($dbTest['version']) ?>.
                <?php if ($dbTest['same']): ?>This is the database in use now.
                <?php elseif ($dbTest['schema'] === 0): ?>The database is empty; switching creates the tables.
                <?php else: ?>BlackBox schema version <?= (int)$dbTest['schema'] ?><?= $dbTest['schema'] < $dbTest['latest'] ? ' (will be updated to ' . (int)$dbTest['latest'] . ')' : '' ?>, <?= (int)$dbTest['admins'] ?> admins.<?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    <form method="post" class="form" action="<?= e($base) ?>/admin/settings/database" autocomplete="off">
        <?= $hidden ?>
        <div class="row">
            <label>Server<input name="db_host" value="<?= e($form['host']) ?>" required></label>
            <label>Port<input name="db_port" value="<?= e($form['port']) ?>" inputmode="numeric" size="6"></label>
            <label>Database name<input name="db_name" value="<?= e($form['name']) ?>" required></label>
        </div>
        <div class="row">
            <label>User<input name="db_user" value="<?= e($form['user']) ?>" required></label>
            <label>Password<input type="password" name="db_password" autocomplete="new-password"></label>
        </div>
        <button type="submit" name="do" value="test">Test connection</button>
        <?php if ($dbTest !== null && $dbTest['ok'] && !($dbTest['same'] ?? false) && !($dbTest['message'] ?? null)): ?>
            <h3>Switch to this database</h3>
            <div class="row">
                <label>Your admin password<input type="password" name="admin_password" autocomplete="current-password"></label>
                <label>Your 2FA code<input name="admin_code" inputmode="numeric" maxlength="12" autocomplete="one-time-code"></label>
            </div>
            <p class="small muted">Type the database password again above too.</p>
            <button type="submit" name="do" value="save" class="danger">Switch database</button>
        <?php endif; ?>
    </form>
</section>
