<?php
declare(strict_types=1);

namespace BlackBox\Server\Account;

use BlackBox\Server\Db;
use BlackBox\Server\Security\Crypto;
use function BlackBox\Server\now;

/**
 * User accounts: lookup, rules for usernames and status, one-time e-mail tokens and statistics.
 * Shared by the account pages, the API and the admin.
 */
final class Users
{
    public const USERNAME_MIN = 3;
    public const USERNAME_MAX = 20;
    private const RESERVED = ['admin', 'administrator', 'root', 'system', 'blackbox', 'support', 'moderator', 'mod',
        'staff', 'guest', 'anonymous', 'null', 'undefined', 'me', 'you', 'nobody', 'server', 'api'];

    /** How long e-mail links work. */
    public const TOKEN_TTL = [
        'verify_email' => 172800,  // 48 hours
        'reset_password' => 3600,  // 1 hour
        'change_email' => 86400,   // 24 hours
    ];

    public function __construct(private readonly Db $db)
    {
    }

    // ----- lookup -----

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return $this->db->one(self::SELECT . ' WHERE u.id = ?', [$id]);
    }

    /** By username or e-mail address (both ignore case). @return array<string, mixed>|null */
    public function byLogin(string $login): ?array
    {
        $login = trim($login);
        if ($login === '') {
            return null;
        }
        $column = str_contains($login, '@') ? 'u.email' : 'u.username';
        return $this->db->one(self::SELECT . " WHERE $column = ?", [$login]);
    }

    /** @return array<string, mixed>|null */
    public function byPlayer(string $playerId): ?array
    {
        return $this->db->one(self::SELECT . ' WHERE p.id = ?', [$playerId]);
    }

    private const SELECT = 'SELECT u.*, p.id AS player_id FROM users u LEFT JOIN players p ON p.user_id = u.id';

    // ----- rules -----

    /** @return string|null an error message, or null when the username can be used */
    public function checkUsername(string $username, ?string $exceptUserId = null): ?string
    {
        if (strlen($username) < self::USERNAME_MIN || strlen($username) > self::USERNAME_MAX
            || !preg_match('/^[A-Za-z0-9_.-]+$/', $username)) {
            return sprintf('Use %d-%d letters (a-z), digits, dot, dash or underscore.', self::USERNAME_MIN, self::USERNAME_MAX);
        }
        if (!preg_match('/[A-Za-z0-9]/', $username) || preg_match('/^[._-]|[._-]$/', $username)) {
            return 'Start and end with a letter or a digit.';
        }
        if (in_array(strtolower($username), self::RESERVED, true)) {
            return 'That username is reserved.';
        }
        $taken = $this->db->value('SELECT id FROM users WHERE username = ?', [$username]);
        if ($taken !== null && $taken !== $exceptUserId) {
            return 'That username is taken.';
        }
        return null;
    }

    public static function validEmail(string $email): bool
    {
        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Why this user may not play online right now, or null when all is well.
     * A pause that has ended is lifted here.
     * @param array<string, mixed> $user
     * @return 'unverified'|'paused'|'banned'|null
     */
    public function blockedReason(array &$user): ?string
    {
        if ($user['status'] === 'banned') {
            return 'banned';
        }
        if ($user['status'] === 'paused') {
            if ($user['paused_until'] !== null && strtotime((string)$user['paused_until'] . ' UTC') <= time()) {
                $this->db->run("UPDATE users SET status = 'active', paused_until = NULL, status_reason = '', status_changed_at = ?, status_changed_by = 'expired' WHERE id = ? AND status = 'paused'", [now(), $user['id']]);
                $user['status'] = 'active';
                $user['paused_until'] = null;
            } else {
                return 'paused';
            }
        }
        if ($user['email_verified_at'] === null) {
            return 'unverified';
        }
        return null;
    }

    /** A sentence for the user about why they are blocked. @param array<string, mixed> $user */
    public static function blockedMessage(string $reason, array $user): string
    {
        $why = trim((string)($user['status_reason'] ?? ''));
        return match ($reason) {
            'banned' => 'This account has been banned.' . ($why !== '' ? " Reason: $why" : ''),
            'paused' => 'This account is paused'
                . ($user['paused_until'] ? ' until ' . substr((string)$user['paused_until'], 0, 16) . ' UTC' : '') . '.'
                . ($why !== '' ? " Reason: $why" : ''),
            default => 'Confirm your e-mail address first. We sent you a link when you registered.',
        };
    }

    // ----- create and remove -----

    /**
     * Creates the user and their player row (the player's name is the username).
     * @return array<string, mixed> the new user
     */
    public function create(string $username, string $email, string $password, string $ip): array
    {
        $id = self::guid();
        $playerId = self::guid();
        $this->db->transaction(function () use ($id, $playerId, $username, $email, $password, $ip): void {
            $this->db->run(
                'INSERT INTO users (id, username, email, password_hash, created_at, created_ip) VALUES (?, ?, ?, ?, ?, ?)',
                [$id, $username, $email, self::hash($password), now(), $ip],
            );
            $this->db->run(
                'INSERT INTO players (id, app_id, user_id, name, created_at, updated_at) VALUES (?, NULL, ?, ?, ?, ?)',
                [$playerId, $id, $username, now(), now()],
            );
        });
        return $this->find($id) ?? throw new \RuntimeException('User was not created.');
    }

    /** Removes the user, their player and scores, devices and tokens. Their games stay, without a creator. */
    public function delete(string $id): void
    {
        $this->db->transaction(function () use ($id): void {
            // games.created_by is SET NULL, scores cascade from players, everything else cascades from users.
            $this->db->run('DELETE FROM players WHERE user_id = ?', [$id]);
            $this->db->run('DELETE FROM users WHERE id = ?', [$id]);
        });
    }

    public function setPassword(string $id, string $password): void
    {
        // A new password signs out every web session (session_epoch) and every app.
        $this->db->run('UPDATE users SET password_hash = ?, session_epoch = session_epoch + 1 WHERE id = ?', [self::hash($password), $id]);
        $this->revokeDevices($id);
    }

    public function revokeDevices(string $userId, ?int $deviceId = null): int
    {
        $sql = 'UPDATE user_devices SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL';
        $params = [now(), $userId];
        if ($deviceId !== null) {
            $sql .= ' AND id = ?';
            $params[] = $deviceId;
        }
        return $this->db->run($sql, $params)->rowCount();
    }

    /** @return list<array<string, mixed>> */
    public function devices(string $userId): array
    {
        return $this->db->all(
            'SELECT d.id, d.name, d.created_at, d.last_used_at, d.last_ip, a.machine, a.name AS app_name
             FROM user_devices d LEFT JOIN apps a ON a.id = d.app_id
             WHERE d.user_id = ? AND d.revoked_at IS NULL ORDER BY COALESCE(d.last_used_at, d.created_at) DESC',
            [$userId],
        );
    }

    // ----- e-mail tokens -----

    /** Makes a one-time link token (older unused ones for the same purpose stop working). */
    public function issueToken(string $userId, string $purpose, ?string $newEmail = null): string
    {
        $token = Crypto::token(32);
        $this->db->run('UPDATE user_tokens SET used_at = ? WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [now(), $userId, $purpose]);
        $this->db->run(
            'INSERT INTO user_tokens (user_id, purpose, token_hash, new_email, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $purpose, hash('sha256', $token), $newEmail, now(), gmdate('Y-m-d H:i:s', time() + self::TOKEN_TTL[$purpose])],
        );
        return $token;
    }

    /**
     * Looks up a token without using it (e.g. to show the reset form).
     * @return array<string, mixed>|null the token row, or null when unknown, used or expired
     */
    public function peekToken(string $token, string $purpose): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{20,100}$/', $token)) {
            return null;
        }
        return $this->db->one(
            'SELECT * FROM user_tokens WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()',
            [hash('sha256', $token), $purpose],
        );
    }

    /** Uses a token once. @return array<string, mixed>|null the token row */
    public function useToken(string $token, string $purpose): ?array
    {
        $row = $this->peekToken($token, $purpose);
        if ($row === null) {
            return null;
        }
        $used = $this->db->run('UPDATE user_tokens SET used_at = ? WHERE id = ? AND used_at IS NULL', [now(), $row['id']])->rowCount();
        return $used === 1 ? $row : null;
    }

    // ----- statistics (account page and admin) -----

    /** @return array<string, mixed> */
    public function stats(string $playerId): array
    {
        $row = $this->db->one(
            "SELECT COUNT(*) AS plays,
                    SUM(outcome = 'Solved') AS solved, SUM(outcome = 'Failed') AS failed,
                    SUM(outcome = 'TimedOut') AS timed_out, SUM(outcome = 'GaveUp') AS gave_up,
                    AVG(CASE WHEN outcome = 'Solved' THEN score END) AS avg_score,
                    MIN(CASE WHEN outcome = 'Solved' THEN score END) AS best_score,
                    AVG(CASE WHEN outcome = 'Solved' THEN game_time_ms END) AS avg_time_ms,
                    MIN(CASE WHEN outcome = 'Solved' THEN game_time_ms END) AS best_time_ms,
                    COUNT(DISTINCT game_code) AS games_played,
                    SUM(source = 'web') AS web_plays, SUM(source = 'app') AS app_plays,
                    MIN(added_at) AS first_play, MAX(added_at) AS last_play
             FROM scores WHERE player_id = ?",
            [$playerId],
        ) ?? [];
        $plays = (int)($row['plays'] ?? 0);
        $solved = (int)($row['solved'] ?? 0);
        // Games where this player holds first place by points (lowest score, then fastest, then earliest).
        $leads = (int)$this->db->value(
            "SELECT COUNT(*) FROM (
                SELECT s.game_code, s.player_id,
                       ROW_NUMBER() OVER (PARTITION BY s.game_code ORDER BY s.score, s.game_time_ms, s.added_at) AS rn
                FROM scores s WHERE s.outcome = 'Solved'
                  AND s.game_code IN (SELECT game_code FROM scores WHERE player_id = ? AND outcome = 'Solved')
             ) ranked WHERE rn = 1 AND player_id = ?",
            [$playerId, $playerId],
        );
        return [
            'plays' => $plays,
            'solved' => $solved,
            'failed' => (int)($row['failed'] ?? 0),
            'timedOut' => (int)($row['timed_out'] ?? 0),
            'gaveUp' => (int)($row['gave_up'] ?? 0),
            'solveRate' => $plays > 0 ? round(100 * $solved / $plays) : null,
            'avgScore' => $row['avg_score'] !== null ? round((float)$row['avg_score'], 1) : null,
            'bestScore' => $row['best_score'] !== null ? (int)$row['best_score'] : null,
            'avgTimeMs' => $row['avg_time_ms'] !== null ? (int)$row['avg_time_ms'] : null,
            'bestTimeMs' => $row['best_time_ms'] !== null ? (int)$row['best_time_ms'] : null,
            'gamesPlayed' => (int)($row['games_played'] ?? 0),
            'webPlays' => (int)($row['web_plays'] ?? 0),
            'appPlays' => (int)($row['app_plays'] ?? 0),
            'firstPlay' => $row['first_play'] ?? null,
            'lastPlay' => $row['last_play'] ?? null,
            'leads' => $leads,
            'gamesCreated' => (int)$this->db->value('SELECT COUNT(*) FROM games WHERE created_by = ?', [$playerId]),
        ];
    }

    // ----- helpers -----

    public static function hash(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT);
    }

    public static function guid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
