<?php
declare(strict_types=1);

namespace BlackBox\Server\Account;

use BlackBox\Server\Db;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Session;
use BlackBox\Server\Settings;
use function BlackBox\Server\now;

/**
 * Who is signed in on the game web. Stages: 'password' (2FA code next) and 'full'.
 * A session ends when the user's session_epoch changes (new password, "sign out everywhere"),
 * or when the account is paused, banned or removed.
 */
final class WebAuth
{
    /** @var array<string, mixed>|null */
    private ?array $user = null;
    private bool $resolved = false;
    private ?string $endedBecause = null;

    public function __construct(
        private readonly Db $db,
        private readonly Users $users,
        private readonly Session $session,
        private readonly Settings $settings,
    ) {
    }

    public function session(): Session
    {
        return $this->session;
    }

    /**
     * The fully signed-in user, or null. Does not create a session for anonymous visitors.
     * @return array<string, mixed>|null
     */
    public function current(Request $request): ?array
    {
        if ($this->resolved) {
            return $this->user;
        }
        $this->resolved = true;
        if (!$this->session->resume($request) || $this->session->get('stage') !== 'full') {
            return null;
        }
        $user = $this->users->find((string)$this->session->get('user_id', ''));
        if ($user === null || (int)$user['session_epoch'] !== (int)$this->session->get('user_epoch', -1)) {
            $this->end($user === null ? 'Your account no longer exists.' : 'You were signed out because your password was changed.');
            return null;
        }
        $reason = $this->users->blockedReason($user);
        if ($reason !== null) {
            $this->end(Users::blockedMessage($reason, $user));
            return null;
        }
        return $this->user = $user;
    }

    /** Why the session just ended (shown once), if it did. */
    public function endedBecause(): ?string
    {
        return $this->endedBecause;
    }

    /** True when the admin requires 2FA and this user has not set it up (they may only do that now). @param array<string, mixed> $user */
    public function needs2faSetup(array $user): bool
    {
        return !$user['totp_secret'] && $this->settings->bool(Settings::REQUIRE_USER_2FA);
    }

    /** Password was right; the 2FA code comes next. @param array<string, mixed> $user */
    public function startTwoFactor(Request $request, array $user): void
    {
        $this->session->start($request);
        $this->session->regenerate();
        $this->session->set('stage', 'password');
        $this->session->set('pending_user', (string)$user['id']);
        $this->session->set('pending_since', time());
    }

    /** @return array<string, mixed>|null the user who passed the password step in the last 10 minutes */
    public function pending(Request $request): ?array
    {
        if (!$this->session->resume($request) || $this->session->get('stage') !== 'password'
            || time() - (int)$this->session->get('pending_since', 0) > 600) {
            return null;
        }
        return $this->users->find((string)$this->session->get('pending_user', ''));
    }

    /** @param array<string, mixed> $user */
    public function signIn(Request $request, array $user): void
    {
        $this->session->start($request);
        $this->session->regenerate();
        $this->session->remove('pending_user');
        $this->session->remove('pending_since');
        $this->session->set('stage', 'full');
        $this->session->set('user_id', (string)$user['id']);
        $this->session->set('user_epoch', (int)$user['session_epoch']);
        $this->db->run('UPDATE users SET last_login_at = ?, last_login_ip = ? WHERE id = ?', [now(), $request->ip, $user['id']]);
        $this->user = $user;
        $this->resolved = true;
    }

    /** After a password change in this session: keep this session, all others end. @param array<string, mixed> $user */
    public function keepAfterEpochChange(array $user): void
    {
        $fresh = $this->users->find((string)$user['id']);
        if ($fresh !== null) {
            $this->session->regenerate();
            $this->session->set('user_epoch', (int)$fresh['session_epoch']);
            $this->user = $fresh;
        }
    }

    public function signOut(): void
    {
        $this->session->destroy();
        $this->user = null;
    }

    private function end(string $why): void
    {
        $this->endedBecause = $why;
        $this->session->destroy();
        $this->user = null;
    }
}
