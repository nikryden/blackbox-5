<?php
declare(strict_types=1);

namespace BlackBox\Server\Admin;

use BlackBox\Server\Account\AccountMail;
use BlackBox\Server\Account\Users;
use BlackBox\Server\Db;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Mail\MailException;
use BlackBox\Server\Security\Audit;
use BlackBox\Server\Security\TwoFactor;
use BlackBox\Server\Security\Validate;
use function BlackBox\Server\now;

/** Admin: the list of user accounts, one user with statistics, and pause / ban / remove. */
final class AdminUsers
{
    private const PAGE_SIZE = 50;
    private const FILTERS = ['active', 'paused', 'banned', 'unverified', 'no2fa'];

    public function __construct(
        private readonly Admin $admin,
        private readonly Db $db,
        private readonly Users $users,
        private readonly TwoFactor $twoFactor,
        private readonly AccountMail $mail,
        private readonly Audit $audit,
    ) {
    }

    public function routes(Router $r): void
    {
        $r->get('/admin/users', fn(Request $q) => $this->list($q));
        $r->get('/admin/users/{id}', fn(Request $q, array $a) => $this->show($q, $a['id']));
        $r->post('/admin/users/{id}/{action}', fn(Request $q, array $a) => $this->action($q, $a['id'], $a['action']));
    }

    private function list(Request $request): Response
    {
        $this->admin->requireAdmin($request);
        $search = mb_substr($request->queryString('q'), 0, 60);
        $status = $request->queryString('status');
        $page = $request->queryInt('page', 1, 1, 10000);
        $where = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(u.username LIKE ? OR u.email LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like);
        }
        $where[] = match ($status) {
            'active', 'paused', 'banned' => "u.status = '$status'",
            'unverified' => 'u.email_verified_at IS NULL',
            'no2fa' => 'u.totp_secret IS NULL',
            default => '1 = 1',
        };
        $whereSql = implode(' AND ', $where);
        $total = (int)$this->db->value("SELECT COUNT(*) FROM users u WHERE $whereSql", $params);
        $rows = $this->db->all(
            "SELECT u.*, p.id AS player_id,
                    (SELECT COUNT(*) FROM scores s WHERE s.player_id = p.id) AS plays,
                    (SELECT COUNT(*) FROM games g WHERE g.created_by = p.id) AS games
             FROM users u LEFT JOIN players p ON p.user_id = u.id
             WHERE $whereSql ORDER BY u.created_at DESC LIMIT ? OFFSET ?",
            [...$params, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE],
        );
        return $this->admin->page('admin/users', [
            'title' => 'Users', 'users' => $rows, 'search' => $search, 'status' => in_array($status, self::FILTERS, true) ? $status : '',
            'page' => $page, 'pages' => max(1, (int)ceil($total / self::PAGE_SIZE)), 'total' => $total,
        ]);
    }

    private function show(Request $request, string $id): Response
    {
        $this->admin->requireAdmin($request);
        $user = $this->find($id);
        $playerId = (string)$user['player_id'];
        // Plays per month, the last 12 months (oldest first, months without plays included).
        $byMonth = [];
        for ($i = 11; $i >= 0; $i--) {
            $byMonth[gmdate('Y-m', strtotime("first day of -$i month"))] = ['plays' => 0, 'solved' => 0];
        }
        foreach ($this->db->all(
            "SELECT DATE_FORMAT(added_at, '%Y-%m') AS month, COUNT(*) AS plays, SUM(outcome = 'Solved') AS solved
             FROM scores WHERE player_id = ? AND added_at >= UTC_TIMESTAMP() - INTERVAL 12 MONTH GROUP BY month",
            [$playerId],
        ) as $row) {
            if (isset($byMonth[$row['month']])) {
                $byMonth[$row['month']] = ['plays' => (int)$row['plays'], 'solved' => (int)$row['solved']];
            }
        }
        return $this->admin->page('admin/user', [
            'title' => 'User ' . $user['username'],
            'user' => $user,
            'stats' => $this->users->stats($playerId),
            'byMonth' => $byMonth,
            'scores' => $this->db->all(
                'SELECT s.*, g.name AS game_name FROM scores s JOIN games g ON g.code = s.game_code
                 WHERE s.player_id = ? ORDER BY s.added_at DESC LIMIT 25',
                [$playerId],
            ),
            'games' => $this->db->all(
                'SELECT g.*, (SELECT COUNT(*) FROM scores s WHERE s.game_code = g.code) AS plays FROM games g
                 WHERE g.created_by = ? ORDER BY g.created_at DESC LIMIT 25',
                [$playerId],
            ),
            'devices' => $this->users->devices((string)$user['id']),
            'ips' => $this->db->all(
                "SELECT ip, COUNT(*) AS times, MAX(at) AS last FROM audit_log
                 WHERE (target = ? OR actor = ?) AND ip <> '' GROUP BY ip ORDER BY last DESC LIMIT 10",
                [$user['id'], 'user:' . $user['username']],
            ),
            'events' => $this->db->all(
                'SELECT * FROM audit_log WHERE target = ? OR actor = ? ORDER BY id DESC LIMIT 30',
                [$user['id'], 'user:' . $user['username']],
            ),
            'codesLeft' => TwoFactor::codesLeft($user),
        ]);
    }

    private function action(Request $request, string $id, string $action): Response
    {
        $admin = $this->admin->requireAdmin($request, post: true);
        $user = $this->find($id);
        $session = $this->admin->session();
        $reason = Validate::text($request->formString('reason'), 300);
        $setStatus = function (string $status, ?string $until = null) use ($admin, $user, $reason): void {
            $this->db->run(
                'UPDATE users SET status = ?, paused_until = ?, status_reason = ?, status_changed_at = ?, status_changed_by = ? WHERE id = ?',
                [$status, $until, $status === 'active' ? '' : $reason, now(), $admin['username'], $user['id']],
            );
        };
        $details = (string)$user['username'];

        switch ($action) {
            case 'pause':
                $until = null;
                $date = trim($request->formString('until'));
                if ($date !== '') {
                    $until = Validate::dateTime($date . (strlen($date) === 10 ? 'T23:59:59Z' : ''));
                    if ($until === null || strtotime($until . ' UTC') <= time()) {
                        $session->flash('error', 'Pick a date in the future, or leave it empty to pause until further notice.');
                        return $this->back($request, $user);
                    }
                }
                $setStatus('paused', $until);
                $details .= ' until ' . ($until ?? 'further notice') . ($reason !== '' ? ": $reason" : '');
                $message = "{$user['username']} is paused" . ($until ? ' until ' . substr($until, 0, 16) . ' UTC' : '') . '. They can not sign in or upload.';
                break;
            case 'ban':
                $setStatus('banned');
                $details .= $reason !== '' ? ": $reason" : '';
                $message = "{$user['username']} is banned.";
                break;
            case 'activate':
                $setStatus('active');
                $message = "{$user['username']} is active again.";
                break;
            case 'verify':
                $this->db->run('UPDATE users SET email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?', [now(), $user['id']]);
                $message = 'E-mail address marked as confirmed.';
                break;
            case 'resend':
                $token = $this->users->issueToken((string)$user['id'], 'verify_email');
                try {
                    $this->mail->verify((string)$user['email'], (string)$user['username'], $token);
                    $message = 'A new confirmation link was sent.';
                } catch (MailException $e) {
                    $session->flash('error', 'The e-mail could not be sent: ' . $e->getMessage());
                    return $this->back($request, $user);
                }
                break;
            case 'reset-2fa':
                $this->twoFactor->disable((string)$user['id']);
                $message = 'Two-factor authentication was turned off. The user can turn it on again from their account.';
                break;
            case 'signout':
                $this->db->run('UPDATE users SET session_epoch = session_epoch + 1 WHERE id = ?', [$user['id']]);
                $count = $this->users->revokeDevices((string)$user['id']);
                $message = "Signed out everywhere ($count apps).";
                break;
            case 'delete':
                if (strcasecmp(trim($request->formString('confirm')), (string)$user['username']) !== 0) {
                    $session->flash('error', 'Type the username to confirm.');
                    return $this->back($request, $user);
                }
                $this->users->delete((string)$user['id']);
                $this->audit->log((string)$admin['username'], 'user.delete', (string)$user['id'], $details . ' (' . $user['email'] . ')', $request->ip);
                $session->flash('success', "{$user['username']} was removed with their scores. Their games stay without a creator.");
                return $this->admin->redirect('/admin/users');
            default:
                throw HttpError::notFound();
        }
        $this->audit->log((string)$admin['username'], "user.$action", (string)$user['id'], $details, $request->ip);
        $session->flash('success', $message);
        return $this->back($request, $user);
    }

    /** @return array<string, mixed> */
    private function find(string $id): array
    {
        return (Validate::isGuid($id) ? $this->users->find(strtolower($id)) : null) ?? throw HttpError::notFound('User not found');
    }

    /** @param array<string, mixed> $user */
    private function back(Request $request, array $user): Response
    {
        return $this->admin->back($request, '/admin/users/' . $user['id']);
    }
}
