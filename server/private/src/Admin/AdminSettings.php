<?php
declare(strict_types=1);

namespace BlackBox\Server\Admin;

use BlackBox\Server\Config;
use BlackBox\Server\Db;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Mail\MailException;
use BlackBox\Server\Mail\Mailer;
use BlackBox\Server\Security\Audit;
use BlackBox\Server\Security\TwoFactor;
use BlackBox\Server\Settings;
use BlackBox\Server\Setup\ConfigWriter;
use BlackBox\Server\Setup\Migrator;
use PDO;
use function BlackBox\Server\now;

/**
 * Admin: site settings (registration, computer approval, forced 2FA, site address), e-mail, and the database:
 * schema migrations and switching to another database.
 */
final class AdminSettings
{
    public function __construct(
        private readonly Admin $admin,
        private readonly Db $db,
        private readonly Config $config,
        private readonly Settings $settings,
        private readonly Audit $audit,
        private readonly string $privateDir,
    ) {
    }

    public function routes(Router $r): void
    {
        $r->get('/admin/settings', fn(Request $q) => $this->show($q));
        $r->post('/admin/settings/{action}', fn(Request $q, array $a) => $this->action($q, $a['action']));
    }

    /** @param array<string, mixed> $extra */
    private function show(Request $request, array $extra = []): Response
    {
        $this->admin->requireAdmin($request);
        $migrator = new Migrator($this->db->pdo(), $this->privateDir . '/sql');
        $accounts = $this->settings->accountsAvailable();
        $mail = $accounts ? $this->settings->mail((array)$this->config->get('mail', []), $this->admin->crypto()) : (array)$this->config->get('mail', []);
        unset($mail['password']);
        return $this->admin->page('admin/settings', $extra + [
            'title' => 'Settings',
            'accounts' => $accounts,
            'registrationOpen' => $this->settings->bool(Settings::REGISTRATION_OPEN),
            'requireApproval' => $this->settings->bool(Settings::REQUIRE_APP_APPROVAL),
            'require2fa' => $this->settings->bool(Settings::REQUIRE_USER_2FA),
            'without2fa' => $accounts ? (int)$this->db->value("SELECT COUNT(*) FROM users WHERE totp_secret IS NULL AND status <> 'banned'") : 0,
            'pendingApps' => (int)$this->db->value("SELECT COUNT(*) FROM apps WHERE status = 'pending'"),
            'siteUrl' => ($accounts ? $this->settings->get(Settings::SITE_URL) : '') ?: $this->config->siteUrl(),
            'mail' => $mail,
            'mailPasswordSaved' => $accounts && $this->settings->get('mail_password') !== '',
            'db' => self::parseDsn((string)($this->config->get('db')['dsn'] ?? '')) + ['user' => (string)($this->config->get('db')['user'] ?? '')],
            'schema' => ['current' => $migrator->current(), 'latest' => $migrator->latest(), 'pending' => $migrator->pending()],
            'dbServer' => (string)$this->db->value('SELECT VERSION()'),
            'dbTest' => null,
            'dbForm' => null,
            'manualConfig' => null,
        ]);
    }

    private function action(Request $request, string $action): Response
    {
        $admin = $this->admin->requireAdmin($request, post: true);
        $session = $this->admin->session();
        $by = (string)$admin['username'];
        if ($action !== 'migrate' && $action !== 'database' && !$this->settings->accountsAvailable()) {
            $session->flash('error', 'Apply the database migrations first.');
            return $this->admin->redirect('/admin/settings#database');
        }

        switch ($action) {
            case 'site':
                // Check everything before saving anything.
                $url = rtrim(trim($request->formString('site_url')), '/');
                if ($url !== '' && !preg_match('#^https?://[A-Za-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~/-]*)?$#', $url)) {
                    $session->flash('error', 'The site address must look like https://blackbox5.nrc-gbg.se. Nothing was saved.');
                    return $this->admin->redirect('/admin/settings');
                }
                $changes = [];
                foreach ([Settings::REGISTRATION_OPEN, Settings::REQUIRE_APP_APPROVAL, Settings::REQUIRE_USER_2FA] as $name) {
                    $new = $request->formString($name) === '1';
                    if ($new !== $this->settings->bool($name)) {
                        $this->settings->set($name, $new, $by);
                        $changes[] = "$name=" . ($new ? 'on' : 'off');
                    }
                }
                if ($url !== '' && $url !== $this->settings->get(Settings::SITE_URL) && $url !== $this->config->siteUrl()) {
                    $this->settings->set(Settings::SITE_URL, $url, $by);
                    $changes[] = "site_url=$url";
                }
                if ($changes !== []) {
                    $this->audit->log($by, 'settings.site', '', implode(', ', $changes), $request->ip);
                }
                $session->flash('success', $changes === [] ? 'Nothing changed.' : 'Settings saved.');
                return $this->admin->redirect('/admin/settings');

            case 'mail':
                $values = [
                    'transport' => in_array($request->formString('transport'), ['smtp', 'mail'], true) ? $request->formString('transport') : 'smtp',
                    'host' => trim($request->formString('host')),
                    'port' => (string)max(0, min(65535, (int)$request->formString('port'))),
                    'encryption' => in_array($request->formString('encryption'), ['ssl', 'tls', 'none'], true) ? $request->formString('encryption') : 'ssl',
                    'username' => trim($request->formString('username')),
                    'from' => trim($request->formString('from')),
                    'from_name' => trim($request->formString('from_name')),
                ];
                if ($values['from'] !== '' && filter_var($values['from'], FILTER_VALIDATE_EMAIL) === false) {
                    $session->flash('error', 'The sender address is not a valid e-mail address.');
                    return $this->admin->redirect('/admin/settings#mail');
                }
                if ($values['host'] !== '' && !preg_match('/^[A-Za-z0-9.-]{1,253}$/', $values['host'])) {
                    $session->flash('error', 'The mail server name is not valid.');
                    return $this->admin->redirect('/admin/settings#mail');
                }
                foreach ($values as $key => $value) {
                    $this->settings->set('mail_' . $key, mb_substr($value, 0, 200), $by);
                }
                $password = $request->formString('password');
                if ($password !== '') {
                    $this->settings->set('mail_password', $this->admin->crypto()->encrypt($password), $by);
                } elseif ($request->formString('clear_password') === '1') {
                    $this->settings->set('mail_password', '', $by);
                }
                $this->audit->log($by, 'settings.mail', '', "{$values['transport']} {$values['host']}:{$values['port']} from {$values['from']}", $request->ip);
                $session->flash('success', 'E-mail settings saved. Send a test e-mail to check them.');
                return $this->admin->redirect('/admin/settings#mail');

            case 'mail-test':
                $to = trim($request->formString('to'));
                $mailer = new Mailer($this->settings->mail((array)$this->config->get('mail', []), $this->admin->crypto()));
                try {
                    $mailer->send($to, 'BlackBox test e-mail', "This is a test e-mail from the BlackBox admin ($by).\n",
                        '<p>This is a test e-mail from the BlackBox admin (' . htmlspecialchars($by) . ').</p>');
                    $session->flash('success', "Test e-mail sent to $to.");
                } catch (MailException $e) {
                    $session->flash('error', 'Sending failed: ' . $e->getMessage());
                }
                $this->audit->log($by, 'settings.mail_test', $to, '', $request->ip);
                return $this->admin->redirect('/admin/settings#mail');

            case 'migrate':
                $applied = (new Migrator($this->db->pdo(), $this->privateDir . '/sql'))->migrate();
                $this->audit->log($by, 'settings.migrate', '', $applied === [] ? 'nothing to do' : 'applied ' . implode(', ', $applied), $request->ip);
                $session->flash('success', $applied === [] ? 'The database is up to date.' : 'Applied migration ' . implode(', ', $applied) . '.');
                return $this->admin->redirect('/admin/settings#database');

            case 'database':
                return $this->database($request, $admin);

            default:
                throw HttpError::notFound();
        }
    }

    /**
     * Test a database connection, or switch to it. Switching needs the admin's password and 2FA code; the
     * target gets the tables (or the missing migrations), and this admin account if it has no such admin.
     * @param array<string, mixed> $admin
     */
    private function database(Request $request, array $admin): Response
    {
        $form = [
            'host' => trim($request->formString('db_host')),
            'port' => trim($request->formString('db_port')) ?: '3306',
            'name' => trim($request->formString('db_name')),
            'user' => trim($request->formString('db_user')),
        ];
        $password = $request->formString('db_password');
        $error = match (true) {
            !preg_match('/^[A-Za-z0-9.-]{1,253}$/', $form['host']) => 'Enter the database server name.',
            !preg_match('/^\d{1,5}$/', $form['port']) => 'The port is a number, normally 3306.',
            !preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $form['name']) => 'Enter the database name.',
            $form['user'] === '' || strlen($form['user']) > 80 => 'Enter the database user.',
            default => null,
        };
        $test = ['ok' => false, 'message' => $error];
        $pdo = null;
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $form['host'], (int)$form['port'], $form['name']);
        if ($error === null) {
            try {
                $pdo = new PDO($dsn, $form['user'], $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
                $version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
                $migrator = new Migrator($pdo, $this->privateDir . '/sql');
                $current = $migrator->current();
                $admins = $current > 0 ? (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() : 0;
                $test = [
                    'ok' => Migrator::serverVersionOk($version),
                    'message' => Migrator::serverVersionOk($version) ? null : "The server is $version. BlackBox needs MariaDB 10.6+ or MySQL 8+.",
                    'version' => $version,
                    'schema' => $current,
                    'latest' => $migrator->latest(),
                    'admins' => $admins,
                    'same' => $form['host'] === (self::parseDsn((string)$this->config->get('db')['dsn'])['host'] ?? '')
                        && $form['name'] === (self::parseDsn((string)$this->config->get('db')['dsn'])['name'] ?? ''),
                ];
            } catch (\PDOException $e) {
                $test = ['ok' => false, 'message' => 'Could not connect: ' . (preg_replace('/\(using password: \w+\)/', '', $e->getMessage()) ?? '')];
            }
        }

        if ($request->formString('do') !== 'save' || !$test['ok']) {
            return $this->show($request, ['dbTest' => $test, 'dbForm' => $form]);
        }

        // Switching: prove it is really the admin (password + 2FA), like for any change that could lock others out.
        $twoFactor = new TwoFactor($this->db, $this->admin->crypto(), 'admins');
        if (!password_verify($request->formString('admin_password'), (string)$admin['password_hash'])
            || $twoFactor->verify($admin, $request->formString('admin_code')) === null) {
            return $this->show($request, ['dbTest' => ['ok' => false, 'message' => 'Your password or 2FA code is wrong. Nothing was changed.'] + $test, 'dbForm' => $form]);
        }

        $by = (string)$admin['username'];
        (new Migrator($pdo, $this->privateDir . '/sql'))->migrate();
        $pdo->exec("SET time_zone = '+00:00'");
        $statement = $pdo->prepare('SELECT id FROM admins WHERE username = ?');
        $statement->execute([$by]);
        $newAdminId = $statement->fetchColumn();
        if ($newAdminId === false) {
            $pdo->prepare('INSERT INTO admins (username, password_hash, totp_secret, totp_last_step, recovery_codes, is_active, must_change_password, created_at)
                           VALUES (?, ?, ?, ?, ?, 1, 0, ?)')
                ->execute([$by, $admin['password_hash'], $admin['totp_secret'], $admin['totp_last_step'], $admin['recovery_codes'], now()]);
            $newAdminId = $pdo->lastInsertId();
        }
        $old = self::parseDsn((string)$this->config->get('db')['dsn']);
        $details = "{$old['host']}/{$old['name']} -> {$form['host']}/{$form['name']}";
        $this->audit->log($by, 'settings.database', $form['name'], $details, $request->ip);
        $pdo->prepare('INSERT INTO audit_log (at, actor, action, target, details, ip) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([now(), $by, 'settings.database', $form['name'], $details, $request->ip]);

        $values = $this->config->all();
        $values['db'] = ['dsn' => $dsn, 'user' => $form['user'], 'password' => $password];
        $text = ConfigWriter::text($values, "the admin ($by)");
        if (!ConfigWriter::write(ConfigWriter::path($this->privateDir), $text)) {
            return $this->show($request, ['dbTest' => $test, 'dbForm' => $form, 'manualConfig' => $text]);
        }
        // The next request uses the new database, where this admin may have another id.
        $this->admin->session()->set('admin_id', (int)$newAdminId);
        $this->admin->session()->flash('success', "Switched to the database {$form['name']} on {$form['host']}.");
        return $this->admin->redirect('/admin/settings#database');
    }

    /** @return array{host: string, port: string, name: string} */
    public static function parseDsn(string $dsn): array
    {
        $parts = ['host' => '', 'port' => '3306', 'name' => ''];
        foreach (explode(';', (string)preg_replace('/^mysql:/', '', $dsn)) as $pair) {
            [$key, $value] = array_map('trim', explode('=', $pair, 2)) + [1 => ''];
            match ($key) {
                'host' => $parts['host'] = $value,
                'port' => $parts['port'] = $value,
                'dbname' => $parts['name'] = $value,
                default => null,
            };
        }
        return $parts;
    }
}
