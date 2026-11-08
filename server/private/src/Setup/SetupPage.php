<?php
declare(strict_types=1);

namespace BlackBox\Server\Setup;

use PDO;
use function BlackBox\Server\e;
use function BlackBox\Server\now;

/**
 * The first-time setup page (public/setup.php). It asks for the database and the first admin, creates the
 * tables, writes config.php and then offers to delete itself. Once config.php exists it never runs again.
 */
final class SetupPage
{
    private const COOKIE = 'bb_setup';

    private string $base;
    private bool $https;

    public function __construct(private readonly string $privateDir, private readonly string $setupFile)
    {
        $this->base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $this->https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    public function run(): void
    {
        header('Content-Security-Policy: default-src \'self\'; style-src \'self\'; img-src \'self\' data:; form-action \'self\'; frame-ancestors \'none\'; base-uri \'none\'');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');

        // Passwords are typed here: only over HTTPS (except on this computer, for testing).
        if (!$this->https && !$this->isLocal()) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
                header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
                return;
            }
            $this->page('HTTPS required', '<p>Open this page with <code>https://</code>.</p>');
            return;
        }

        $action = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string)($_POST['action'] ?? '') : '';
        if ($action === 'remove') {
            $this->remove();
            return;
        }
        if ($this->isConfigured()) {
            $this->alreadyDone();
            return;
        }
        if ($action === 'install') {
            $this->install();
            return;
        }
        $this->form([], $this->defaults());
    }

    // ----- steps -----

    private function install(): void
    {
        if (!$this->checkToken()) {
            $this->form(['form' => 'The form expired. Please try again.'], $this->defaults());
            return;
        }
        $in = [
            'db_host' => trim((string)($_POST['db_host'] ?? '')),
            'db_port' => trim((string)($_POST['db_port'] ?? '3306')),
            'db_name' => trim((string)($_POST['db_name'] ?? '')),
            'db_user' => trim((string)($_POST['db_user'] ?? '')),
            'admin_user' => trim((string)($_POST['admin_user'] ?? '')),
        ];
        $dbPassword = (string)($_POST['db_password'] ?? '');
        $password = (string)($_POST['admin_password'] ?? '');

        $errors = [];
        if (!preg_match('/^[A-Za-z0-9.-]{1,253}$/', $in['db_host'])) {
            $errors['db_host'] = 'Enter the database server name, e.g. xxxxx.mysql.service.one.com.';
        }
        if (!preg_match('/^\d{1,5}$/', $in['db_port']) || (int)$in['db_port'] < 1 || (int)$in['db_port'] > 65535) {
            $errors['db_port'] = 'A port number, normally 3306.';
        }
        if (!preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $in['db_name'])) {
            $errors['db_name'] = 'Enter the database name.';
        }
        if ($in['db_user'] === '' || strlen($in['db_user']) > 80) {
            $errors['db_user'] = 'Enter the database user.';
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $in['admin_user'])) {
            $errors['admin_user'] = 'Use 3-40 letters, digits, dot, dash or underscore.';
        }
        if (strlen($password) < 12 || strlen($password) > 200) {
            $errors['admin_password'] = 'Use at least 12 characters.';
        } elseif ($password !== (string)($_POST['admin_password2'] ?? '')) {
            $errors['admin_password2'] = 'The passwords are not the same.';
        }
        if ($errors !== []) {
            $this->form($errors, $in);
            return;
        }

        // 1. Connect.
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $in['db_host'], (int)$in['db_port'], $in['db_name']);
        try {
            $pdo = new PDO($dsn, $in['db_user'], $dbPassword, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 8,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (\PDOException $e) {
            $this->form(['db' => 'Could not connect to the database: ' . $this->cleanMessage($e->getMessage())], $in);
            return;
        }

        // 2. Check the server and that this database is not in use by another BlackBox.
        $version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        if (!$this->versionOk($version)) {
            $this->form(['db' => "The database server is $version. BlackBox needs MariaDB 10.6+ or MySQL 8+."], $in);
            return;
        }
        try {
            $existing = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'admins'")->fetchColumn();
            if ($existing > 0 && (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0) {
                $this->form(['db' => 'This database already has a BlackBox installation with an admin. Use an empty database, or restore its config.php instead.'], $in);
                return;
            }

            // 3. Tables.
            foreach ($this->schemaStatements() as $sql) {
                $pdo->exec($sql);
            }

            // 4. First admin.
            $pdo->exec("SET time_zone = '+00:00'");
            $hash = password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT);
            $pdo->prepare('INSERT INTO admins (username, password_hash, created_at) VALUES (?, ?, ?)')->execute([$in['admin_user'], $hash, now()]);
            $pdo->prepare('INSERT INTO audit_log (at, actor, action, target, details, ip) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([now(), $in['admin_user'], 'setup', $in['admin_user'], "Installed on {$version}", (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
        } catch (\PDOException $e) {
            $this->form(['db' => 'Creating the tables failed: ' . $this->cleanMessage($e->getMessage()) . ' (the database user needs permission to create tables).'], $in);
            return;
        }

        // 5. config.php (last: once it exists, this page is locked).
        $config = $this->configText([
            'base_path' => $this->base,
            'require_https' => $this->https,
            'db' => ['dsn' => $dsn, 'user' => $in['db_user'], 'password' => $dbPassword],
            'secret_key' => base64_encode(random_bytes(32)),
            'trust_proxy' => false,
            'debug' => false,
            'session_path' => $this->privateDir . DIRECTORY_SEPARATOR . 'sessions',
            'log_file' => $this->privateDir . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'error.log',
        ]);
        $written = $this->writeConfig($config);
        $this->done($in['admin_user'], $written ? null : $config);
    }

    private function remove(): void
    {
        if (!$this->isConfigured()) {
            $this->page('Not yet', '<p>Finish the setup first.</p><p><a class="button" href="' . e($this->base) . '/setup.php">Back to setup</a></p>');
            return;
        }
        // Only the public page is deleted; the code in the private folder can't be reached from the web.
        $removed = @unlink($this->setupFile);
        if ($removed) {
            $this->page('Setup page removed', '<p class="flash success">The setup page has been deleted from the server.</p>'
                . '<p><a class="button primary" href="' . e($this->base) . '/admin">Go to the admin sign-in</a></p>');
        } else {
            $this->page('Remove it by hand', '<p class="flash error">The server did not allow the setup page to delete itself.</p>'
                . '<p>Delete <code>setup.php</code> from the web folder with your file manager or SFTP.</p>');
        }
    }

    // ----- pages -----

    /** @param array<string, string> $errors @param array<string, string> $in */
    private function form(array $errors, array $in): void
    {
        $token = bin2hex(random_bytes(16));
        setcookie(self::COOKIE, $token, ['path' => $this->base . '/setup.php', 'httponly' => true, 'secure' => $this->https, 'samesite' => 'Strict']);
        $err = fn(string $field) => isset($errors[$field]) ? '<span class="err">' . e($errors[$field]) . '</span>' : '';
        $field = fn(string $label, string $name, string $type = 'text', string $extra = '') =>
            '<label>' . e($label) . '<input type="' . $type . '" name="' . $name . '" value="'
            . ($type === 'password' ? '' : e($in[$name] ?? '')) . '" ' . $extra . '>' . $err($name) . '</label>';

        $php = PHP_VERSION;
        $checks = [
            ['PHP ' . $php, PHP_VERSION_ID >= 80300],
            ['PDO MySQL driver', extension_loaded('pdo_mysql')],
            ['OpenSSL', extension_loaded('openssl')],
            ['mbstring', extension_loaded('mbstring')],
            ['Private folder can be written (for config.php)', is_writable($this->privateDir)],
        ];
        $checkHtml = '';
        foreach ($checks as [$label, $ok]) {
            $checkHtml .= '<li class="' . ($ok ? 'ok' : 'bad') . '">' . ($ok ? '✓ ' : '✗ ') . e($label) . '</li>';
        }

        $html = '<p class="muted">Fill this in once. It creates the database tables, saves the settings in <code>config.php</code>'
            . ' (outside the web folder) and creates your admin account.</p>'
            . '<ul class="checks">' . $checkHtml . '</ul>'
            . (isset($errors['db']) ? '<div class="flash error">' . e($errors['db']) . '</div>' : '')
            . (isset($errors['form']) ? '<div class="flash error">' . e($errors['form']) . '</div>' : '')
            . '<form method="post" class="form" autocomplete="off">'
            . '<input type="hidden" name="action" value="install"><input type="hidden" name="token" value="' . e($token) . '">'
            . '<h2>Database</h2><p class="muted small">From the one.com control panel: PHP &amp; database settings → MySQL/MariaDB.</p>'
            . $field('Server', 'db_host', 'text', 'required placeholder="xxxxx.mysql.service.one.com"')
            . $field('Port', 'db_port', 'text', 'required inputmode="numeric"')
            . $field('Database name', 'db_name', 'text', 'required')
            . $field('User', 'db_user', 'text', 'required')
            . $field('Password', 'db_password', 'password', 'autocomplete="off"')
            . '<h2>Your admin account</h2>'
            . $field('Username', 'admin_user', 'text', 'required autocomplete="username"')
            . $field('Password (at least 12 characters)', 'admin_password', 'password', 'required minlength="12" autocomplete="new-password"')
            . $field('Password again', 'admin_password2', 'password', 'required minlength="12" autocomplete="new-password"')
            . '<button type="submit" class="primary">Set up the database</button>'
            . '</form>';
        $this->page('Set up BlackBox', $html);
    }

    private function done(string $admin, ?string $manualConfig): void
    {
        $html = '<div class="flash success">The database tables and your admin account <strong>' . e($admin) . '</strong> are ready.</div>';
        if ($manualConfig !== null) {
            $html .= '<div class="flash error">The settings file could not be saved automatically. Save the text below as '
                . '<code>config.php</code> in <code>' . e($this->privateDir) . '</code> (SFTP), then reload this page.</div>'
                . '<textarea class="config" readonly rows="16">' . e($manualConfig) . '</textarea>';
            $this->page('Almost done', $html);
            return;
        }
        $html .= '<h2>1. Remove the setup page</h2>'
            . '<p>For security, delete this setup page now. It is not needed any more.</p>'
            . $this->removeButton()
            . '<h2>2. Sign in and turn on two-factor authentication</h2>'
            . '<p>At your first sign-in you scan a QR code with an authenticator app (Microsoft Authenticator, Google Authenticator, …).</p>'
            . '<p><a href="' . e($this->base) . '/admin">Admin sign-in</a></p>';
        $this->page('Setup complete', $html);
    }

    private function alreadyDone(): void
    {
        $this->page('Already set up', '<p>BlackBox is already set up on this server, so this page does nothing any more.</p>'
            . '<p><strong>Remove it now</strong> for security:</p>' . $this->removeButton()
            . '<p><a href="' . e($this->base) . '/admin">Admin sign-in</a></p>');
    }

    private function removeButton(): string
    {
        return '<form method="post"><input type="hidden" name="action" value="remove">'
            . '<button type="submit" class="primary">Remove the setup page</button></form>';
    }

    private function page(string $title, string $body): void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . e($title) . ' · BlackBox</title>'
            . '<link rel="stylesheet" href="' . e($this->base) . '/assets/site.css">'
            . '<link rel="icon" href="' . e($this->base) . '/assets/favicon.svg" type="image/svg+xml">'
            . '</head><body class="bare"><main class="auth card setup">'
            . '<div class="brand">BLACKBOX <span class="muted">setup</span></div>'
            . '<h1>' . e($title) . '</h1>' . $body . '</main></body></html>';
    }

    // ----- helpers -----

    private function configPath(): string
    {
        return getenv('BLACKBOX_CONFIG') ?: $this->privateDir . DIRECTORY_SEPARATOR . 'config.php';
    }

    private function isConfigured(): bool
    {
        return is_file($this->configPath());
    }

    private function isLocal(): bool
    {
        return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    }

    /** @return array<string, string> */
    private function defaults(): array
    {
        return ['db_port' => '3306'];
    }

    /** The form token must match the cookie set with the form (stops other sites from posting it). */
    private function checkToken(): bool
    {
        $cookie = (string)($_COOKIE[self::COOKIE] ?? '');
        $posted = (string)($_POST['token'] ?? '');
        return $cookie !== '' && hash_equals($cookie, $posted);
    }

    private function versionOk(string $version): bool
    {
        if (!preg_match('/^(\d+)\.(\d+)/', $version, $m)) {
            return false;
        }
        $major = (int)$m[1];
        $minor = (int)$m[2];
        return stripos($version, 'mariadb') !== false
            ? ($major > 10 || ($major === 10 && $minor >= 6))
            : $major >= 8;
    }

    /** @return list<string> */
    private function schemaStatements(): array
    {
        $sql = (string)file_get_contents($this->privateDir . '/sql/schema.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
        return array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', $sql) ?: []), fn($s) => $s !== ''));
    }

    /** @param array<string, mixed> $values */
    private function configText(array $values): string
    {
        return "<?php\n// BlackBox settings, written by the setup page on " . gmdate('Y-m-d H:i') . " UTC.\n"
            . "// Keep this file private. secret_key protects the admins' 2FA secrets: don't change or lose it.\n"
            . 'return ' . var_export($values, true) . ";\n";
    }

    private function writeConfig(string $text): bool
    {
        $path = $this->configPath();
        $temp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temp, $text, LOCK_EX) === false) {
            return false;
        }
        @chmod($temp, 0600);
        if (!@rename($temp, $path)) {
            @unlink($temp);
            return false;
        }
        return true;
    }

    /** Database error messages without passwords. */
    private function cleanMessage(string $message): string
    {
        return preg_replace('/\(using password: \w+\)/', '', $message) ?? $message;
    }
}
