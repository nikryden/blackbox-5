<?php
// Admin tests: users (statistics, pause, ban, remove), linking old players, settings (site, e-mail, database)
// and the audit log (filters, export, removing old entries). Runs after the user API tests.
declare(strict_types=1);

namespace BlackBox\Server\Tests;

use BlackBox\Server\Db;
use BlackBox\Server\Security\Totp;

function runAdminTests(string $base, Db $db, Browser $admin, string $adminPassword, string $secret): void
{
    echo "\nAdmin tests against $base\n";
    $mailUrl = getenv('MAILPIT_URL') ?: '';
    if ($mailUrl === '') {
        echo "  skip  (set MAILPIT_URL to run the admin tests)\n";
        return;
    }
    $mail = new Mailbox(rtrim($mailUrl, '/'));
    $carolId = (string)$db->value("SELECT id FROM users WHERE username = 'carol'");

    test('users list with filters, and a user page with statistics', function () use ($admin, $carolId, $db) {
        [$status, $page] = $admin->get('/admin/users');
        same(200, $status);
        check(str_contains($page, 'carol') && str_contains($page, 'dave'), 'users listed');
        [, $page] = $admin->get('/admin/users?status=no2fa');
        check(str_contains($page, 'carol') && !str_contains($page, '>dave<'), 'dave has 2FA');
        [$status, $page] = $admin->get("/admin/users/$carolId");
        same(200, $status);
        check(str_contains($page, 'Plays per month'), 'chart');
        check(str_contains($page, 'class="bar-solved"'), 'bars');
        check(str_contains($page, 'Kitchen PC') || str_contains($page, 'Signed-in apps'), 'devices section');
        same(404, $admin->get('/admin/users/not-a-guid')[0]);
    });

    test('pause with a date and reason, end it, ban and lift the ban', function () use ($admin, $carolId, $db) {
        $until = gmdate('Y-m-d', time() + 3 * 86400);
        [$status] = $admin->post("/admin/users/$carolId/pause", ['until' => $until, 'reason' => 'Please slow down'], csrfFrom: "/admin/users/$carolId");
        same(303, $status);
        $user = $db->one('SELECT * FROM users WHERE id = ?', [$carolId]);
        same('paused', $user['status']);
        same("$until 23:59:59.000", $user['paused_until']);
        same('Please slow down', $user['status_reason']);
        [, $page] = $admin->post("/admin/users/$carolId/pause", ['until' => '2001-01-01'], csrfFrom: "/admin/users/$carolId");
        $admin->post("/admin/users/$carolId/activate", [], csrfFrom: "/admin/users/$carolId");
        same('active', $db->value('SELECT status FROM users WHERE id = ?', [$carolId]));
        $admin->post("/admin/users/$carolId/ban", ['reason' => 'Cheating'], csrfFrom: "/admin/users/$carolId");
        same('banned', $db->value('SELECT status FROM users WHERE id = ?', [$carolId]));
        $admin->post("/admin/users/$carolId/activate", [], csrfFrom: "/admin/users/$carolId");
        same('active', $db->value('SELECT status FROM users WHERE id = ?', [$carolId]));
        check((int)$db->value("SELECT COUNT(*) FROM audit_log WHERE target = ? AND action IN ('user.pause', 'user.ban', 'user.activate')", [$carolId]) === 4, 'audited');
    });

    test('an old app player can be linked to an account', function () use ($admin, $db, $carolId) {
        $old = $db->one("SELECT p.* FROM players p WHERE p.user_id IS NULL AND EXISTS (SELECT 1 FROM scores s WHERE s.player_id = p.id) LIMIT 1");
        check($old !== null, 'an old player with scores exists');
        $scores = (int)$db->value('SELECT COUNT(*) FROM scores WHERE player_id = ?', [$old['id']]);
        $carolPlayer = (string)$db->value('SELECT id FROM players WHERE user_id = ?', [$carolId]);
        $before = (int)$db->value('SELECT COUNT(*) FROM scores WHERE player_id = ?', [$carolPlayer]);
        [, $page] = $admin->post("/admin/players/{$old['id']}/link", ['username' => 'nobody-here'], csrfFrom: '/admin/players');
        same(1, (int)$db->value('SELECT COUNT(*) FROM players WHERE id = ?', [$old['id']]), 'unknown user: nothing changes');
        $admin->post("/admin/players/{$old['id']}/link", ['username' => 'carol'], csrfFrom: '/admin/players');
        same(0, (int)$db->value('SELECT COUNT(*) FROM players WHERE id = ?', [$old['id']]), 'old player removed');
        same($before + $scores, (int)$db->value('SELECT COUNT(*) FROM scores WHERE player_id = ?', [$carolPlayer]), 'scores moved');
        [$status] = $admin->post("/admin/players/$carolPlayer/rename", ['name' => 'Hacked'], csrfFrom: '/admin/players');
        same('carol', $db->value('SELECT name FROM players WHERE id = ?', [$carolPlayer]), 'account players keep the username');
    });

    test('settings: switches are saved and audited', function () use ($admin, $db) {
        [$status, $page] = $admin->get('/admin/settings');
        same(200, $status);
        check(str_contains($page, 'The database is up to date'), 'schema current');
        $admin->post('/admin/settings/site', ['registration_open' => '0', 'require_user_2fa' => '1', 'require_app_approval' => '0', 'site_url' => 'http://localhost:8088'], csrfFrom: '/admin/settings');
        same('0', $db->value("SELECT value FROM settings WHERE name = 'registration_open'"));
        same('1', $db->value("SELECT value FROM settings WHERE name = 'require_user_2fa'"));
        $admin->post('/admin/settings/site', ['registration_open' => '1', 'require_user_2fa' => '0', 'require_app_approval' => '0', 'site_url' => 'http://localhost:8088'], csrfFrom: '/admin/settings');
        same('1', $db->value("SELECT value FROM settings WHERE name = 'registration_open'"));
        $admin->post('/admin/settings/site', ['registration_open' => '0', 'site_url' => 'javascript:alert(1)'], csrfFrom: '/admin/settings');
        same('1', $db->value("SELECT value FROM settings WHERE name = 'registration_open'"), 'a bad address saves nothing');
        same(2, (int)$db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'settings.site'"), 'audited');
        [$status] = $admin->post('/admin/settings/migrate', [], csrfFrom: '/admin/settings');
        same(303, $status);
    });

    test('settings: e-mail is saved (password encrypted) and a test e-mail arrives', function () use ($admin, $db, $mail) {
        $admin->post('/admin/settings/mail', [
            'transport' => 'smtp', 'host' => 'mail', 'port' => '1025', 'encryption' => 'none',
            'username' => '', 'password' => 'secret-mail-pass', 'from' => 'admin-test@blackbox.test', 'from_name' => 'BlackBox test',
        ], csrfFrom: '/admin/settings');
        $stored = (string)$db->value("SELECT value FROM settings WHERE name = 'mail_password'");
        check(str_starts_with($stored, 'v1:') && !str_contains($stored, 'secret-mail-pass'), 'encrypted');
        [, $page] = $admin->get('/admin/settings');
        check(!str_contains($page, 'secret-mail-pass'), 'never shown');
        $admin->post('/admin/settings/mail', [
            'transport' => 'smtp', 'host' => 'mail', 'port' => '1025', 'encryption' => 'none',
            'username' => '', 'password' => '', 'clear_password' => '1', 'from' => 'admin-test@blackbox.test', 'from_name' => 'BlackBox test',
        ], csrfFrom: '/admin/settings');
        $admin->post('/admin/settings/mail-test', ['to' => 'someone@example.com'], csrfFrom: '/admin/settings');
        same('BlackBox test e-mail', $mail->latest('someone@example.com')['subject'] ?? null);
    });

    test('settings: test another database, refuse a wrong 2FA code, then switch', function () use ($admin, $db, $adminPassword, $secret) {
        $root = new Db(['dsn' => 'mysql:host=db;charset=utf8mb4', 'user' => 'root', 'password' => 'root-dev']);
        $root->run('DROP DATABASE IF EXISTS bb_switch_test');
        $root->run('CREATE DATABASE bb_switch_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        // The test's db user needs rights on the new database; use root here.
        $fields = ['db_host' => 'db', 'db_port' => '3306', 'db_name' => 'bb_switch_test', 'db_user' => 'root', 'db_password' => 'wrong'];
        [, $page] = $admin->post('/admin/settings/database', $fields + ['do' => 'test'], csrfFrom: '/admin/settings');
        check(str_contains($page, 'Could not connect') && !str_contains($page, 'using password'), 'bad password, no password detail');
        $fields['db_password'] = 'root-dev';
        [, $page] = $admin->post('/admin/settings/database', $fields + ['do' => 'test'], csrfFrom: '/admin/settings');
        check(str_contains($page, 'The database is empty'), 'empty database found');
        [, $page] = $admin->post('/admin/settings/database', $fields + ['do' => 'save', 'admin_password' => $adminPassword, 'admin_code' => '000000'], csrfFrom: '/admin/settings');
        check(str_contains($page, 'Nothing was changed'), 'wrong code refused');
        $db->run("UPDATE admins SET totp_last_step = 0 WHERE username = 'nik'");
        [, $page] = $admin->post('/admin/settings/database', $fields + ['do' => 'save', 'admin_password' => $adminPassword, 'admin_code' => Totp::code($secret, intdiv(time(), 30))], csrfFrom: '/admin/settings');
        // The dev config is read-only, so the server shows the new config.php to paste instead.
        check(str_contains($page, 'could not be saved'), 'manual config shown');
        check(str_contains($page, 'dbname=bb_switch_test'), 'with the new database');
        $latest = 1 + count(glob(dirname(__DIR__) . '/sql/migrations/*.sql'));
        same($latest, (int)$root->value("SELECT MAX(version) FROM bb_switch_test.schema_version"), 'tables created and migrated');
        same(1, (int)$root->value("SELECT COUNT(*) FROM bb_switch_test.admins WHERE username = 'nik'"), 'admin copied');
        $root->run('DROP DATABASE bb_switch_test');
    });

    test('audit log: filters, CSV and JSON export, and removing old entries', function () use ($admin, $db, $adminPassword) {
        $db->run("INSERT INTO audit_log (at, actor, action, target, details, ip) VALUES
            ('2020-01-01 10:00:00', 'old', 'old.thing', 't', '=HYPERLINK(\"x\")', '1.2.3.4'),
            ('2020-02-01 10:00:00', 'old', 'old.thing', 't', 'Åsa', '1.2.3.4')");
        [, $page] = $admin->get('/admin/audit?action=old.thing');
        check(str_contains($page, '2 of'), 'filtered count');
        [$status, $csv, $headers] = $admin->get('/admin/audit/export?action=old.thing&format=csv');
        same(200, $status);
        check(str_starts_with($headers['content-type'] ?? '', 'text/csv'), 'csv type');
        check(str_contains($headers['content-disposition'] ?? '', 'attachment'), 'download');
        check(str_starts_with($csv, "\xEF\xBB\xBFid,at_utc,actor"), 'BOM and header');
        check(str_contains($csv, "'=HYPERLINK"), 'formula neutralised');
        check(str_contains($csv, 'Åsa'), 'UTF-8');
        [, $json] = http('GET', $admin->base . '/admin/audit/export?action=old.thing&format=json', [], '', $admin->jar);
        same(2, count($json), 'json rows');
        same('Åsa', $json[1]['details'] ?? null);

        [, $page] = $admin->post('/admin/audit/purge', ['before' => '2021-01-01'], csrfFrom: '/admin/audit');
        check(str_contains($page, '<strong>2</strong> entries'), 'confirm shows the count');
        $admin->post('/admin/audit/purge', ['before' => '2021-01-01', 'step' => 'remove', 'password' => 'wrong'], csrfFrom: '/admin/audit');
        same(2, (int)$db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'old.thing'"), 'wrong password: kept');
        $admin->post('/admin/audit/purge', ['before' => '2021-01-01', 'step' => 'remove', 'password' => $adminPassword], csrfFrom: '/admin/audit');
        same(0, (int)$db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'old.thing'"), 'removed');
        same('2 entries removed', $db->value("SELECT details FROM audit_log WHERE action = 'audit.purge' ORDER BY id DESC LIMIT 1"), 'the removal is logged');
        check((int)$db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'audit.export'") >= 2, 'exports are logged');
    });

    test('remove a user from the admin', function () use ($admin, $db) {
        $dave = (string)$db->value("SELECT id FROM users WHERE username = 'dave'");
        $admin->post("/admin/users/$dave/delete", ['confirm' => 'wrong'], csrfFrom: "/admin/users/$dave");
        check($db->value('SELECT id FROM users WHERE id = ?', [$dave]) !== null, 'needs the username');
        [$status, , $headers] = $admin->post("/admin/users/$dave/delete", ['confirm' => 'Dave'], csrfFrom: "/admin/users/$dave");
        same(303, $status);
        same(null, $db->value('SELECT id FROM users WHERE id = ?', [$dave]));
        check((int)$db->value("SELECT COUNT(*) FROM games WHERE name = 'Web game' AND created_by IS NULL") === 1, 'their game stays without creator');
    });
}
