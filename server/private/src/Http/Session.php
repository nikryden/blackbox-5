<?php
declare(strict_types=1);

namespace BlackBox\Server\Http;

use BlackBox\Server\Security\Crypto;

/**
 * A hardened PHP session (admin web or user web): own cookie name, CSRF token, flash messages, timeouts.
 * Only one session is started per request.
 */
final class Session
{
    private bool $started = false;

    /**
     * @param string $name cookie name; over HTTPS it gets the __Host- prefix (path "/")
     * @param int $idleSeconds signed out after this long without activity
     * @param int $absoluteSeconds signed out this long after sign-in
     * @param int $cookieLifetime 0 = until the browser closes
     */
    public function __construct(
        private readonly string $name,
        private readonly string $cookiePath,
        private readonly string $savePath,
        private readonly int $idleSeconds = 1800,
        private readonly int $absoluteSeconds = 43200,
        private readonly int $cookieLifetime = 0,
    ) {
    }

    /** The admin web: 30 minutes idle, 12 hours at most, cookie limited to /admin over plain HTTP. */
    public static function admin(string $basePath, string $savePath): self
    {
        return new self('bbadmin', $basePath . '/admin', $savePath);
    }

    /** The game web: stays signed in for 14 days of inactivity, 30 days at most. */
    public static function user(string $basePath, string $savePath): self
    {
        return new self('bbuser', $basePath === '' ? '/' : $basePath, $savePath, 14 * 86400, 30 * 86400, 30 * 86400);
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    /** Starts the session only if the browser already has its cookie (no cookie for anonymous visitors). */
    public function resume(Request $request): bool
    {
        if (!$this->started && isset($_COOKIE[$this->cookieName($request)])) {
            $this->start($request);
        }
        return $this->started;
    }

    private function cookieName(Request $request): string
    {
        return $request->https ? '__Host-' . $this->name : $this->name;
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
        ini_set('session.gc_maxlifetime', (string)$this->absoluteSeconds);
        if ($this->savePath !== '' && (is_dir($this->savePath) || @mkdir($this->savePath, 0700, true)) && is_writable($this->savePath)) {
            session_save_path($this->savePath);
        }
        session_name($this->cookieName($request));
        session_set_cookie_params([
            'lifetime' => $this->cookieLifetime,
            // __Host- cookies must use path "/"; otherwise keep the cookie to its own pages.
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
        if ($created !== 0 && ($now - $last > $this->idleSeconds || $now - $created > $this->absoluteSeconds)) {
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

    /** Forms send the token as _csrf; the web game's fetch() calls send it in the X-CSRF-Token header. */
    public function checkCsrf(Request $request): void
    {
        $token = $request->formString('_csrf');
        if ($token === '') {
            $token = $request->header('X-CSRF-Token');
        }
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
