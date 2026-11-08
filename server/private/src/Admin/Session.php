<?php
declare(strict_types=1);

namespace BlackBox\Server\Admin;

use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Security\Crypto;

/** The admin session: hardened PHP session cookie scoped to /admin, CSRF token, flash messages, timeouts. */
final class Session
{
    public const IDLE_SECONDS = 1800;      // 30 minutes without activity
    public const ABSOLUTE_SECONDS = 43200; // 12 hours

    private bool $started = false;

    public function __construct(private readonly string $cookiePath, private readonly string $savePath)
    {
    }

    public function start(Request $request): void
    {
        if ($this->started) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_cache_limiter(''); // pages set their own Cache-Control: no-store
        ini_set('session.gc_maxlifetime', (string)self::ABSOLUTE_SECONDS);
        if ($this->savePath !== '' && (is_dir($this->savePath) || @mkdir($this->savePath, 0700, true)) && is_writable($this->savePath)) {
            session_save_path($this->savePath);
        }
        session_name($request->https ? '__Host-bbadmin' : 'bbadmin');
        session_set_cookie_params([
            'lifetime' => 0,
            // __Host- cookies must use path "/"; otherwise keep the cookie to the admin pages.
            'path' => $request->https ? '/' : $this->cookiePath,
            'secure' => $request->https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        $this->started = true;

        $now = time();
        $created = (int)($_SESSION['created'] ?? 0);
        $last = (int)($_SESSION['last'] ?? 0);
        if ($created !== 0 && ($now - $last > self::IDLE_SECONDS || $now - $created > self::ABSOLUTE_SECONDS)) {
            $this->destroy();
            session_start();
            $_SESSION['flash'] = ['info', 'You were signed out after a period of inactivity.'];
        }
        $_SESSION['created'] ??= $now;
        $_SESSION['last'] = $now;
        $_SESSION['csrf'] ??= Crypto::token();
    }

    /** New session id (call after every change of login state). */
    public function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['created'] = time();
        $_SESSION['csrf'] = Crypto::token();
    }

    public function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 3600] + array_intersect_key($params, array_flip(['path', 'secure', 'httponly', 'samesite'])));
            session_destroy();
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function csrf(): string
    {
        return (string)($_SESSION['csrf'] ?? '');
    }

    public function checkCsrf(Request $request): void
    {
        $token = $request->formString('_csrf');
        if ($token === '' || !hash_equals($this->csrf(), $token)) {
            throw new HttpError(400, 'Form expired', 'Reload the page and try again.');
        }
    }

    public function flash(string $type, string $message): void
    {
        $_SESSION['flash'] = [$type, $message];
    }

    /** @return array{string, string}|null */
    public function takeFlash(): ?array
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $flash;
    }
}
