<?php
declare(strict_types=1);

namespace BlackBox\Server\Admin;

use BlackBox\Server\Api\Api;
use BlackBox\Server\Config;
use BlackBox\Server\Db;
use BlackBox\Server\Game\Layout;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Http\Session;
use BlackBox\Server\Security\Audit;
use BlackBox\Server\Security\Crypto;
use BlackBox\Server\Security\RateLimiter;
use BlackBox\Server\Security\Totp;
use BlackBox\Server\Security\TwoFactor;
use BlackBox\Server\Security\Validate;
use BlackBox\Server\View;
use function BlackBox\Server\now;

/**
 * The admin web under /admin: password + TOTP login, app approval and keys, players, games,
 * leaderboards, other admins and the audit log.
 */
final class Admin
{
    private const ISSUER = 'BlackBox nrc-gbg.se';
    private const PAGE_SIZE = 50;

    private Session $session;

    public function session(): Session
    {
        return $this->session;
    }
    /** @var array<string, mixed>|null */
    private ?array $admin = null;

    public function __construct(
        private readonly Db $db,
        private readonly Config $config,
        private readonly RateLimiter $limits,
        private readonly Audit $audit,
        private readonly View $view,
    ) {
        $this->session = Session::admin($config->basePath(), (string)$config->get('session_path', dirname(__DIR__, 2) . '/sessions'));
    }

    public function routes(Router $r): void
    {
        $r->post('/admin/remove-setup', fn(Request $q) => $this->removeSetup($q));
        $r->get('/admin/login', fn(Request $q) => $this->login($q));
        $r->post('/admin/login', fn(Request $q) => $this->login($q));
        $r->get('/admin/login/verify', fn(Request $q) => $this->verify($q));
        $r->post('/admin/login/verify', fn(Request $q) => $this->verify($q));
        $r->get('/admin/setup-2fa', fn(Request $q) => $this->setup2fa($q));
        $r->post('/admin/setup-2fa', fn(Request $q) => $this->setup2fa($q));
        $r->get('/admin/recovery-codes', fn(Request $q) => $this->showRecoveryCodes($q));
        $r->post('/admin/logout', fn(Request $q) => $this->logout($q));

        $r->get('/admin', fn(Request $q) => $this->dashboard($q));
        $r->get('/admin/apps', fn(Request $q) => $this->apps($q));
        $r->post('/admin/apps/{id}/{action}', fn(Request $q, array $a) => $this->appAction($q, $a['id'], $a['action']));
        $r->get('/admin/players', fn(Request $q) => $this->players($q));
        $r->post('/admin/players/{id}/{action}', fn(Request $q, array $a) => $this->playerAction($q, $a['id'], $a['action']));
        $r->get('/admin/games', fn(Request $q) => $this->games($q));
        $r->get('/admin/games/{code}', fn(Request $q, array $a) => $this->game($q, $a['code']));
        $r->post('/admin/games/{code}/{action}', fn(Request $q, array $a) => $this->gameAction($q, $a['code'], $a['action']));
        $r->post('/admin/scores/{id}/delete', fn(Request $q, array $a) => $this->deleteScore($q, $a['id']));
        $r->get('/admin/admins', fn(Request $q) => $this->admins($q));
        $r->post('/admin/admins', fn(Request $q) => $this->createAdmin($q));
        $r->post('/admin/admins/{id}/{action}', fn(Request $q, array $a) => $this->adminAction($q, (int)$a['id'], $a['action']));
        $r->get('/admin/account', fn(Request $q) => $this->account($q));
        $r->post('/admin/account/{action}', fn(Request $q, array $a) => $this->accountAction($q, $a['action']));
    }

    // ===== sign in =====

    /** Deletes the first-time setup page (public/setup.php) if it is still on the server. */
    private function removeSetup(Request $request): Response
    {
        $admin = $this->requireAdmin($request, post: true);
        $file = self::setupFile();
        if ($file !== null && @unlink($file)) {
            $this->audit->log((string)$admin['username'], 'setup.removed', '', '', $request->ip);
            $this->session->flash('success', 'The setup page has been removed.');
        } else {
            $this->session->flash('error', 'The setup page could not be deleted. Delete setup.php from the web folder with SFTP.');
        }
        return $this->redirect('/admin');
    }

    /** True when the private folder is inside the web folder without the .htaccess that blocks it. */
    private static function privateFolderExposed(): bool
    {
        $private = realpath(dirname(__DIR__, 2));
        $docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if ($private === false || $docRoot === false || $docRoot === '') {
            return false;
        }
        $inside = str_starts_with(strtolower($private . DIRECTORY_SEPARATOR), strtolower(rtrim($docRoot, '\\/') . DIRECTORY_SEPARATOR));
        return $inside && !is_file($private . '/.htaccess');
    }

    /** The setup page, if it still exists. */
    private static function setupFile(): ?string
    {
        $file = defined('BLACKBOX_PUBLIC') ? BLACKBOX_PUBLIC . '/setup.php' : null;
        return $file !== null && is_file($file) ? $file : null;
    }

    private function login(Request $request): Response
    {
        $this->session->start($request);
        if ($this->session->get('stage') === 'full') {
            return $this->redirect('/admin');
        }
        $error = null;
        $username = '';
        if ($request->method === 'POST') {
            $this->session->checkCsrf($request);
            $username = trim($request->formString('username'));
            $password = $request->formString('password');
            $ipBucket = 'login:ip:' . $request->ip;
            $userBucket = 'login:user:' . strtolower($username);
            if (!$this->limits->hit($ipBucket, 30, 900) || $this->limits->count($userBucket, 900) >= 5) {
                $error = 'Too many attempts. Wait 15 minutes and try again.';
            } else {
                $admin = $this->db->one('SELECT * FROM admins WHERE username = ?', [$username]);
                // Always run a full hash check so unknown usernames take as long as known ones.
                $ok = password_verify($password, $admin['password_hash'] ?? $this->hash(Crypto::token()));
                if ($admin !== null && $ok && (int)$admin['is_active'] === 1) {
                    $this->limits->clear($userBucket);
                    if (password_needs_rehash($admin['password_hash'], $this->algorithm())) {
                        $this->db->run('UPDATE admins SET password_hash = ? WHERE id = ?', [$this->hash($password), $admin['id']]);
                    }
                    $this->session->regenerate();
                    $this->session->set('stage', 'password');
                    $this->session->set('pending_admin', (int)$admin['id']);
                    return $this->redirect($admin['totp_secret'] ? '/admin/login/verify' : '/admin/setup-2fa');
                }
                $this->limits->hit($userBucket, 5, 900);
                $this->audit->log($username, 'login.failed', '', 'Wrong username or password', $request->ip);
                $error = 'Wrong username or password.';
            }
        }
        return $this->page('admin/login', ['title' => 'Sign in', 'error' => $error, 'username' => $username], bare: true);
    }

    /** Second step: a code from the authenticator app, or a recovery code. */
    private function verify(Request $request): Response
    {
        $this->session->start($request);
        $admin = $this->pendingAdmin();
        if ($admin === null) {
            return $this->redirect('/admin/login');
        }
        if (!$admin['totp_secret']) {
            return $this->redirect('/admin/setup-2fa');
        }
        $error = null;
        if ($request->method === 'POST') {
            $this->session->checkCsrf($request);
            $bucket = 'totp:admin:' . $admin['id'];
            if (!$this->limits->hit($bucket, 6, 300)) {
                $error = 'Too many attempts. Wait 5 minutes and try again.';
            } else {
                $method = $this->twoFactor()->verify($admin, $request->formString('code'));
                if ($method === 'recovery code') {
                    $this->session->flash('info', 'You signed in with a recovery code. It can not be used again.');
                }
                if ($method !== null) {
                    return $this->completeLogin($request, $admin, $method);
                }
                $this->audit->log((string)$admin['username'], 'login.2fa_failed', '', '', $request->ip);
                $error = 'That code is not valid. Use the current 6-digit code from your authenticator app.';
            }
        }
        return $this->page('admin/verify', ['title' => 'Two-factor authentication', 'error' => $error], bare: true);
    }

    /** Sets up TOTP: shown after the first password login, or when an admin's 2FA was reset. */
    private function setup2fa(Request $request): Response
    {
        $this->session->start($request);
        $admin = $this->pendingAdmin();
        if ($admin === null) {
            return $this->redirect('/admin/login');
        }
        if ($admin['totp_secret']) {
            return $this->redirect('/admin/login/verify');
        }
        $secret = (string)($this->session->get('new_totp') ?? '');
        if ($secret === '') {
            $secret = Totp::newSecret();
            $this->session->set('new_totp', $secret);
        }
        $error = null;
        if ($request->method === 'POST') {
            $this->session->checkCsrf($request);
            $this->limits->enforce('totp-setup:admin:' . $admin['id'], 10, 300);
            $codes = $this->twoFactor()->enable($admin['id'], $secret, $request->formString('code'));
            if ($codes !== null) {
                $this->session->remove('new_totp');
                $this->audit->log((string)$admin['username'], 'admin.2fa_enabled', (string)$admin['username'], '', $request->ip);
                $this->completeLogin($request, $this->db->one('SELECT * FROM admins WHERE id = ?', [$admin['id']]), 'new 2FA');
                $this->session->set('show_codes', $codes); // shown once on the next page
                return $this->redirect('/admin/recovery-codes');
            }
            $error = 'That code is not valid. Check that the time on your phone is correct.';
        }
        return $this->page('admin/setup2fa', [
            'title' => 'Set up two-factor authentication',
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, (string)$admin['username'], self::ISSUER),
            'error' => $error,
        ], bare: true);
    }

    private function showRecoveryCodes(Request $request): Response
    {
        $this->requireAdmin($request);
        $codes = $this->session->get('show_codes');
        $this->session->remove('show_codes');
        if (!is_array($codes)) {
            return $this->redirect('/admin');
        }
        return $this->page('admin/recovery', ['title' => 'Recovery codes', 'codes' => $codes]);
    }

    private function logout(Request $request): Response
    {
        $this->session->start($request);
        $this->session->checkCsrf($request);
        $this->session->destroy();
        return $this->redirect('/admin/login');
    }

    // ===== pages =====

    private function dashboard(Request $request): Response
    {
        $this->requireAdmin($request);
        return $this->page('admin/dashboard', [
            'title' => 'Dashboard',
            'counts' => $this->db->one(
                "SELECT (SELECT COUNT(*) FROM apps WHERE status = 'pending') AS pending,
                        (SELECT COUNT(*) FROM apps WHERE status = 'approved') AS approved,
                        (SELECT COUNT(*) FROM players) AS players,
                        (SELECT COUNT(*) FROM games) AS games,
                        (SELECT COUNT(*) FROM scores) AS scores,
                        (SELECT COUNT(*) FROM scores WHERE added_at > UTC_TIMESTAMP() - INTERVAL 1 DAY) AS scores_today",
            ),
            'users' => $this->userCounts(),
            'pendingApps' => $this->db->all("SELECT * FROM apps WHERE status = 'pending' ORDER BY created_at LIMIT 20"),
            'latestScores' => $this->db->all(
                'SELECT s.*, p.name AS player_name, g.name AS game_name FROM scores s
                 JOIN players p ON p.id = s.player_id JOIN games g ON g.code = s.game_code
                 ORDER BY s.added_at DESC LIMIT 15',
            ),
        ]);
    }

    /** @return array<string, int>|null null before migration 2 */
    private function userCounts(): ?array
    {
        try {
            $row = $this->db->one(
                "SELECT COUNT(*) AS total,
                        SUM(created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY) AS new_today,
                        SUM(email_verified_at IS NULL) AS unverified,
                        SUM(status = 'paused') AS paused,
                        SUM(status = 'banned') AS banned,
                        SUM(totp_secret IS NOT NULL) AS with_2fa
                 FROM users",
            ) ?? [];
        } catch (\PDOException $e) {
            if ($e->getCode() === '42S02') {
                return null;
            }
            throw $e;
        }
        return array_map('intval', $row);
    }

    private function apps(Request $request): Response
    {
        $this->requireAdmin($request);
        $status = $request->queryString('status');
        $where = in_array($status, ['pending', 'approved', 'rejected', 'revoked'], true) ? 'WHERE a.status = ?' : '';
        $params = $where ? [$status] : [];
        $rows = $this->db->all(
            "SELECT a.*, (SELECT COUNT(*) FROM players p WHERE p.app_id = a.id) AS players,
                    (SELECT COUNT(*) FROM scores s WHERE s.app_id = a.id) AS scores
             FROM apps a $where ORDER BY FIELD(a.status, 'pending', 'approved', 'revoked', 'rejected'), a.created_at DESC LIMIT 500",
            $params,
        );
        return $this->page('admin/apps', ['title' => 'Apps', 'apps' => $rows, 'status' => $status]);
    }

    private function appAction(Request $request, string $id, string $action): Response
    {
        $admin = $this->requireAdmin($request, post: true);
        $app = $this->db->one('SELECT * FROM apps WHERE id = ?', [strtolower($id)]) ?? throw HttpError::notFound('App not found');
        $setStatus = function (string $status) use ($admin, $app): void {
            $this->db->run('UPDATE apps SET status = ?, decided_at = ?, decided_by = ? WHERE id = ?', [$status, now(), $admin['username'], $app['id']]);
        };
        switch ($action) {
            case 'approve':
                $setStatus('approved');
                $message = 'App approved. It can now use the API.';
                break;
            case 'reject':
                $setStatus('rejected');
                $message = 'App rejected.';
                break;
            case 'revoke':
                $setStatus('revoked');
                $message = 'Access revoked. The app can no longer use the API.';
                break;
            case 'new-key':
                $this->db->run("UPDATE apps SET public_key = '', key_fingerprint = '', status = 'pending', decided_at = NULL, decided_by = NULL WHERE id = ?", [$app['id']]);
                $message = 'The app may now register a new key. It must then be approved again.';
                break;
            case 'notes':
                $this->db->run('UPDATE apps SET notes = ? WHERE id = ?', [Validate::text($request->formString('notes'), 500), $app['id']]);
                $message = 'Notes saved.';
                break;
            case 'delete':
                $this->db->run('DELETE FROM apps WHERE id = ?', [$app['id']]);
                $message = 'App deleted, with its players and scores.';
                break;
            default:
                throw HttpError::notFound();
        }
        $this->audit->log((string)$admin['username'], "app.$action", (string)$app['id'], (string)$app['name'], $request->ip);
        $this->session->flash('success', $message);
        return $this->back($request, '/admin/apps');
    }

    private function players(Request $request): Response
    {
        $this->requireAdmin($request);
        $search = mb_substr($request->queryString('q'), 0, 40);
        $page = $request->queryInt('page', 1, 1, 10000);
        $where = '1 = 1';
        $params = [];
        if ($search !== '') {
            $where = 'p.name LIKE ?';
            $params[] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $total = (int)$this->db->value("SELECT COUNT(*) FROM players p WHERE $where", $params);
        $rows = $this->db->all(
            "SELECT p.*, a.name AS app_name, a.status AS app_status, u.username,
                    (SELECT COUNT(*) FROM scores s WHERE s.player_id = p.id) AS plays,
                    (SELECT COUNT(*) FROM games g WHERE g.created_by = p.id) AS games
             FROM players p LEFT JOIN apps a ON a.id = p.app_id LEFT JOIN users u ON u.id = p.user_id
             WHERE $where ORDER BY p.name LIMIT ? OFFSET ?",
            [...$params, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE],
        );
        return $this->page('admin/players', [
            'title' => 'Players', 'players' => $rows, 'search' => $search, 'page' => $page,
            'pages' => max(1, (int)ceil($total / self::PAGE_SIZE)), 'total' => $total,
        ]);
    }

    private function playerAction(Request $request, string $id, string $action): Response
    {
        $admin = $this->requireAdmin($request, post: true);
        $player = $this->db->one('SELECT * FROM players WHERE id = ?', [strtolower($id)]) ?? throw HttpError::notFound('Player not found');
        if ($player['user_id'] !== null && $action !== 'link') {
            // An account's player is named after the username and removed with the account (Users page).
            $this->session->flash('error', 'This player belongs to an account. Manage it on the Users page.');
            return $this->back($request, '/admin/players');
        }
        if ($action === 'link') {
            return $this->linkPlayer($request, $admin, $player);
        }
        if ($action === 'rename') {
            $name = Validate::name($request->formString('name'), 40);
            if ($name === false) {
                $this->session->flash('error', 'A name of 1-40 characters is required.');
                return $this->back($request, '/admin/players');
            }
            $this->db->run('UPDATE players SET name = ?, updated_at = ? WHERE id = ?', [$name, now(), $player['id']]);
            $this->session->flash('success', 'Player renamed.');
        } elseif ($action === 'delete') {
            $this->db->run('DELETE FROM players WHERE id = ?', [$player['id']]);
            $this->session->flash('success', 'Player and their scores deleted. Their games remain without a creator.');
        } else {
            throw HttpError::notFound();
        }
        $this->audit->log((string)$admin['username'], "player.$action", (string)$player['id'], (string)$player['name'], $request->ip);
        return $this->back($request, '/admin/players');
    }

    /**
     * Moves an old app player's scores and games to an account's player, then removes the old player.
     * @param array<string, mixed> $admin @param array<string, mixed> $player
     */
    private function linkPlayer(Request $request, array $admin, array $player): Response
    {
        if ($player['user_id'] !== null) {
            throw HttpError::notFound();
        }
        $target = $this->db->one(
            'SELECT p.id, u.username FROM users u JOIN players p ON p.user_id = u.id WHERE u.username = ?',
            [trim($request->formString('username'))],
        );
        if ($target === null) {
            $this->session->flash('error', 'No account with that username.');
            return $this->back($request, '/admin/players');
        }
        [$moved, $duplicates] = $this->db->transaction(function () use ($player, $target): array {
            // A play sent twice (same client id) exists only once afterwards.
            $moved = $this->db->run('UPDATE IGNORE scores SET player_id = ? WHERE player_id = ?', [$target['id'], $player['id']])->rowCount();
            $duplicates = $this->db->run('DELETE FROM scores WHERE player_id = ?', [$player['id']])->rowCount();
            $this->db->run('UPDATE games SET created_by = ? WHERE created_by = ?', [$target['id'], $player['id']]);
            $this->db->run('DELETE FROM players WHERE id = ?', [$player['id']]);
            return [$moved, $duplicates];
        });
        $this->audit->log((string)$admin['username'], 'player.link', (string)$player['id'],
            "{$player['name']} -> {$target['username']} ($moved scores" . ($duplicates ? ", $duplicates duplicates dropped" : '') . ')', $request->ip);
        $this->session->flash('success', "{$player['name']} is now part of {$target['username']}: $moved scores and their games moved.");
        return $this->back($request, '/admin/players');
    }

    private function games(Request $request): Response
    {
        $this->requireAdmin($request);
        $search = mb_substr($request->queryString('q'), 0, 60);
        $type = $request->queryString('type');
        $page = $request->queryInt('page', 1, 1, 10000);
        $where = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(g.name LIKE ? OR g.code LIKE ? OR p.name LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, '%' . addcslashes(strtoupper(str_replace('-', '', $search)), '%_\\') . '%', $like);
        }
        if (in_array($type, ['Random', 'Created', 'Puzzle'], true)) {
            $where[] = 'g.type = ?';
            $params[] = $type;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int)$this->db->value("SELECT COUNT(*) FROM games g LEFT JOIN players p ON p.id = g.created_by WHERE $whereSql", $params);
        $rows = $this->db->all(
            "SELECT g.*, p.name AS creator_name,
                    (SELECT COUNT(*) FROM scores s WHERE s.game_code = g.code) AS plays,
                    (SELECT MIN(score) FROM scores s WHERE s.game_code = g.code AND s.outcome = 'Solved') AS best_score
             FROM games g LEFT JOIN players p ON p.id = g.created_by WHERE $whereSql
             ORDER BY g.created_at DESC LIMIT ? OFFSET ?",
            [...$params, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE],
        );
        return $this->page('admin/games', [
            'title' => 'Games', 'games' => $rows, 'search' => $search, 'type' => $type, 'page' => $page,
            'pages' => max(1, (int)ceil($total / self::PAGE_SIZE)), 'total' => $total,
        ]);
    }

    private function game(Request $request, string $code): Response
    {
        $this->requireAdmin($request);
        $game = $this->findGame($code);
        $order = $request->queryString('order') === 'time' ? 'time' : 'points';
        return $this->page('admin/game', [
            'title' => (string)$game['name'],
            'game' => $game,
            'order' => $order,
            'top' => Api::topScores($this->db, (string)$game['code'], $order, 10),
            'scores' => $this->db->all(
                'SELECT s.*, p.name AS player_name FROM scores s JOIN players p ON p.id = s.player_id
                 WHERE s.game_code = ? ORDER BY s.added_at DESC LIMIT 200',
                [$game['code']],
            ),
        ]);
    }

    private function gameAction(Request $request, string $code, string $action): Response
    {
        $admin = $this->requireAdmin($request, post: true);
        $game = $this->findGame($code);
        if ($action === 'rename') {
            $name = Validate::name($request->formString('name'), 60);
            if ($name === false) {
                $this->session->flash('error', 'A name of 1-60 characters is required.');
                return $this->redirect('/admin/games/' . $game['code']);
            }
            $this->db->run('UPDATE games SET name = ?, updated_at = ? WHERE code = ?', [$name, now(), $game['code']]);
            $this->audit->log((string)$admin['username'], 'game.rename', (string)$game['code'], "{$game['name']} -> $name", $request->ip);
            $this->session->flash('success', 'Game renamed.');
            return $this->redirect('/admin/games/' . $game['code']);
        }
        if ($action === 'delete') {
            $this->db->run('DELETE FROM games WHERE code = ?', [$game['code']]);
            $this->audit->log((string)$admin['username'], 'game.delete', (string)$game['code'], (string)$game['name'], $request->ip);
            $this->session->flash('success', 'Game and its scores deleted.');
            return $this->redirect('/admin/games');
        }
        throw HttpError::notFound();
    }

    private function deleteScore(Request $request, string $id): Response
    {
        $admin = $this->requireAdmin($request, post: true);
        $score = $this->db->one('SELECT * FROM scores WHERE id = ?', [(int)$id]) ?? throw HttpError::notFound('Score not found');
        $this->db->run('DELETE FROM scores WHERE id = ?', [$score['id']]);
        $this->audit->log((string)$admin['username'], 'score.delete', (string)$score['id'], "{$score['game_code']} {$score['score']} pts", $request->ip);
        $this->session->flash('success', 'Score deleted.');
        return $this->redirect('/admin/games/' . $score['game_code']);
    }

    private function admins(Request $request): Response
    {
        $this->requireAdmin($request);
        return $this->page('admin/admins', [
            'title' => 'Admins',
            'admins' => $this->db->all('SELECT id, username, is_active, must_change_password, totp_secret IS NOT NULL AS has_2fa, created_at, last_login_at FROM admins ORDER BY username'),
            'newPassword' => $this->session->get('new_admin_password'),
        ]);
    }

    private function createAdmin(Request $request): Response
    {
        $admin = $this->requireAdmin($request, post: true);
        $username = trim($request->formString('username'));
        if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username)) {
            $this->session->flash('error', 'Use 3-40 letters, digits, dot, dash or underscore.');
            return $this->redirect('/admin/admins');
        }
        if ($this->db->value('SELECT COUNT(*) FROM admins WHERE username = ?', [$username]) > 0) {
            $this->session->flash('error', 'That username is taken.');
            return $this->redirect('/admin/admins');
        }
        $password = Crypto::token(15);
        $this->db->run('INSERT INTO admins (username, password_hash, must_change_password, created_at) VALUES (?, ?, 1, ?)', [$username, $this->hash($password), now()]);
        $this->audit->log((string)$admin['username'], 'admin.create', $username, '', $request->ip);
        $this->session->flash('success', "Admin $username created. Give them this one-time password; they must change it and set up 2FA when they sign in: $password");
        return $this->redirect('/admin/admins');
    }

    private function adminAction(Request $request, int $id, string $action): Response
    {
        $admin = $this->requireAdmin($request, post: true);
        $target = $this->db->one('SELECT * FROM admins WHERE id = ?', [$id]) ?? throw HttpError::notFound();
        if ($target['id'] === $admin['id'] && $action !== 'reset-2fa') {
            throw HttpError::forbidden('Use the Account page for your own account.');
        }
        match ($action) {
            'disable' => $this->db->run('UPDATE admins SET is_active = 0 WHERE id = ?', [$id]),
            'enable' => $this->db->run('UPDATE admins SET is_active = 1 WHERE id = ?', [$id]),
            'reset-2fa' => $this->db->run('UPDATE admins SET totp_secret = NULL, totp_last_step = 0, recovery_codes = NULL WHERE id = ?', [$id]),
            default => throw HttpError::notFound(),
        };
        $this->audit->log((string)$admin['username'], "admin.$action", (string)$target['username'], '', $request->ip);
        if ($target['id'] === $admin['id']) {
            $this->session->destroy();
            return $this->redirect('/admin/login');
        }
        $this->session->flash('success', 'Done.');
        return $this->redirect('/admin/admins');
    }

    private function account(Request $request): Response
    {
        $admin = $this->requireAdmin($request);
        $codesLeft = TwoFactor::codesLeft($admin);
        return $this->page('admin/account', ['title' => 'Account', 'me' => $admin, 'codesLeft' => $codesLeft]);
    }

    private function accountAction(Request $request, string $action): Response
    {
        $admin = $this->requireAdmin($request, post: true);
        if ($action === 'password') {
            $current = $request->formString('current');
            $new = $request->formString('password');
            if (!password_verify($current, (string)$admin['password_hash'])) {
                $this->session->flash('error', 'Your current password is wrong.');
            } elseif ($error = Validate::password($new)) {
                $this->session->flash('error', $error);
            } elseif ($new !== $request->formString('password2')) {
                $this->session->flash('error', 'The new passwords are not the same.');
            } else {
                $this->db->run('UPDATE admins SET password_hash = ?, must_change_password = 0 WHERE id = ?', [$this->hash($new), $admin['id']]);
                $this->audit->log((string)$admin['username'], 'admin.password_changed', (string)$admin['username'], '', $request->ip);
                $this->session->regenerate();
                $this->session->flash('success', 'Password changed.');
            }
            return $this->redirect('/admin/account');
        }
        if ($action === 'recovery-codes') {
            $codes = $this->twoFactor()->replaceRecoveryCodes($admin['id']);
            $this->audit->log((string)$admin['username'], 'admin.recovery_codes', (string)$admin['username'], '', $request->ip);
            $this->session->set('show_codes', $codes);
            return $this->redirect('/admin/recovery-codes');
        }
        throw HttpError::notFound();
    }


    // ===== helpers =====

    /** The signed-in admin; redirects to sign-in otherwise. POST requests must carry the CSRF token. @return array<string, mixed> */
    public function requireAdmin(Request $request, bool $post = false): array
    {
        $this->session->start($request);
        if ($post) {
            $this->session->checkCsrf($request);
        }
        $id = (int)$this->session->get('admin_id', 0);
        $admin = $this->session->get('stage') === 'full' && $id > 0 ? $this->db->one('SELECT * FROM admins WHERE id = ?', [$id]) : null;
        if ($admin === null || (int)$admin['is_active'] !== 1 || !$admin['totp_secret']) {
            if ($this->session->get('stage') === 'full') {
                $this->session->destroy(); // the account was disabled or its 2FA reset
            }
            // A sign-in that is half done (password OK, 2FA next) continues where it was.
            $next = $this->session->get('stage') === 'password' ? '/admin/login/verify' : '/admin/login';
            throw new RedirectException($this->url($next));
        }
        $this->admin = $admin;
        if ((int)$admin['must_change_password'] === 1 && !in_array($request->path, ['/admin/account', '/admin/account/password', '/admin/logout', '/admin/recovery-codes'], true)) {
            $this->session->flash('info', 'Choose a new password before you continue.');
            throw new RedirectException($this->url('/admin/account'));
        }
        return $admin;
    }

    /** @return array<string, mixed>|null the admin who passed the password step */
    private function pendingAdmin(): ?array
    {
        $id = (int)$this->session->get('pending_admin', 0);
        if ($this->session->get('stage') !== 'password' || $id === 0) {
            return null;
        }
        $admin = $this->db->one('SELECT * FROM admins WHERE id = ? AND is_active = 1', [$id]);
        return $admin;
    }

    /** @param array<string, mixed> $admin */
    private function completeLogin(Request $request, array $admin, string $method): Response
    {
        $this->session->regenerate();
        $this->session->remove('pending_admin');
        $this->session->set('stage', 'full');
        $this->session->set('admin_id', (int)$admin['id']);
        $this->db->run('UPDATE admins SET last_login_at = ? WHERE id = ?', [now(), $admin['id']]);
        $this->audit->log((string)$admin['username'], 'login', '', "Signed in with $method", $request->ip);
        return $this->redirect('/admin');
    }


    /** @return array<string, mixed> */
    public function findGame(string $code): array
    {
        $layout = Layout::tryParse($code);
        $game = $layout === null ? null : $this->db->one(
            'SELECT g.*, p.name AS creator_name, a.name AS app_name FROM games g
             LEFT JOIN players p ON p.id = g.created_by LEFT JOIN apps a ON a.id = g.app_id WHERE g.code = ?',
            [$layout->code()],
        );
        return $game ?? throw HttpError::notFound('Game not found');
    }

    public function crypto(): Crypto
    {
        return new Crypto($this->config->secretKey());
    }

    private function twoFactor(): TwoFactor
    {
        return new TwoFactor($this->db, $this->crypto(), 'admins');
    }

    private function algorithm(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    private function hash(string $password): string
    {
        return password_hash($password, $this->algorithm());
    }

    public function url(string $path): string
    {
        return $this->config->basePath() . $path;
    }

    public function redirect(string $path): Response
    {
        return Response::redirect($this->url($path));
    }

    /** Back to the page the form was on (only paths inside the admin), or a default. */
    public function back(Request $request, string $default): Response
    {
        $return = $request->formString('_return');
        return preg_match('~^/admin(/[A-Za-z0-9/_-]*)?(\?[A-Za-z0-9=&%_.-]*)?$~', $return) ? $this->redirect($return) : $this->redirect($default);
    }

    /** @param array<string, mixed> $vars */
    public function page(string $template, array $vars, bool $bare = false): Response
    {
        $vars += [
            'csrf' => $this->session->csrf(),
            'flash' => $this->session->takeFlash(),
            'me' => $this->admin,
            'pendingCount' => $bare ? 0 : (int)$this->db->value("SELECT COUNT(*) FROM apps WHERE status = 'pending'"),
            'setupLeft' => self::setupFile() !== null,
            'privateExposed' => self::privateFolderExposed(),
        ];
        $response = Response::html($this->view->render($template, $vars, $bare ? 'admin/bare' : 'admin/layout'));
        $response->headers['Cache-Control'] = 'no-store';
        $response->headers['Referrer-Policy'] = 'no-referrer';
        return $response;
    }
}
