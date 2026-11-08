<?php
declare(strict_types=1);

namespace BlackBox\Server\Account;

use BlackBox\Server\Admin\RedirectException;
use BlackBox\Server\Config;
use BlackBox\Server\Db;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Mail\MailException;
use BlackBox\Server\Security\Audit;
use BlackBox\Server\Security\RateLimiter;
use BlackBox\Server\Security\Totp;
use BlackBox\Server\Security\TwoFactor;
use BlackBox\Server\Security\Validate;
use BlackBox\Server\Settings;
use BlackBox\Server\View;
use function BlackBox\Server\now;

/**
 * Account pages for players: register, confirm e-mail, sign in (with 2FA), reset password and the
 * account settings (password, e-mail, 2FA, signed-in apps, delete account).
 */
final class Account
{
    private const ISSUER = 'BlackBox';

    private ?Request $request = null;

    public function __construct(
        private readonly Db $db,
        private readonly Config $config,
        private readonly Settings $settings,
        private readonly Users $users,
        private readonly WebAuth $auth,
        private readonly TwoFactor $twoFactor,
        private readonly AccountMail $mail,
        private readonly RateLimiter $limits,
        private readonly Audit $audit,
        private readonly View $view,
    ) {
    }

    public function routes(Router $r): void
    {
        $r->get('/register', fn(Request $q) => $this->at($q)->register($q));
        $r->post('/register', fn(Request $q) => $this->at($q)->register($q));
        $r->get('/verify', fn(Request $q) => $this->at($q)->verifyEmail($q));
        $r->get('/verify/resend', fn(Request $q) => $this->at($q)->resend($q));
        $r->post('/verify/resend', fn(Request $q) => $this->at($q)->resend($q));
        $r->get('/login', fn(Request $q) => $this->at($q)->login($q));
        $r->post('/login', fn(Request $q) => $this->at($q)->login($q));
        $r->get('/login/verify', fn(Request $q) => $this->at($q)->loginVerify($q));
        $r->post('/login/verify', fn(Request $q) => $this->at($q)->loginVerify($q));
        $r->post('/logout', fn(Request $q) => $this->at($q)->logout($q));
        $r->get('/forgot', fn(Request $q) => $this->at($q)->forgot($q));
        $r->post('/forgot', fn(Request $q) => $this->at($q)->forgot($q));
        $r->get('/reset', fn(Request $q) => $this->at($q)->reset($q));
        $r->post('/reset', fn(Request $q) => $this->at($q)->reset($q));
        $r->get('/email/confirm', fn(Request $q) => $this->at($q)->confirmEmail($q));
        $r->get('/account', fn(Request $q) => $this->at($q)->settingsPage($q));
        $r->get('/account/2fa', fn(Request $q) => $this->at($q)->setup2fa($q));
        $r->post('/account/2fa', fn(Request $q) => $this->at($q)->setup2fa($q));
        $r->get('/account/recovery-codes', fn(Request $q) => $this->at($q)->showRecoveryCodes($q));
        $r->post('/account/{action}', fn(Request $q, array $a) => $this->at($q)->accountAction($q, $a['action']));
    }

    /** Remembers the request being handled (for the page header). */
    private function at(Request $request): self
    {
        $this->request = $request;
        return $this;
    }

    // ===== register and confirm =====

    private function register(Request $request): Response
    {
        $this->requireAccounts();
        $this->auth->session()->start($request);
        if ($this->auth->current($request) !== null) {
            return $this->redirect('/account');
        }
        if (!$this->settings->bool(Settings::REGISTRATION_OPEN)) {
            return $this->message('Registration is closed', ['New accounts can not be created right now. Try again later.'], 'closed');
        }
        $in = ['username' => '', 'email' => ''];
        $errors = [];
        if ($request->method === 'POST') {
            $this->auth->session()->checkCsrf($request);
            $in = ['username' => trim($request->formString('username')), 'email' => trim($request->formString('email'))];
            $password = $request->formString('password');
            $errors = array_filter([
                'username' => $this->users->checkUsername($in['username']),
                'email' => Users::validEmail($in['email']) ? null : 'Enter a valid e-mail address.',
                'password' => Validate::password($password),
                'password2' => $password !== $request->formString('password2') ? 'The passwords are not the same.' : null,
            ]);
            // Only complete sign-ups count, so typing mistakes don't use up the limit.
            if ($errors === [] && !$this->limits->hit('signup:ip:' . $request->ip, 10, 3600)) {
                $errors['form'] = 'Too many new accounts from your network. Try again in an hour.';
            }
            if ($errors === []) {
                return $this->createAccount($request, $in['username'], $in['email'], $password);
            }
        }
        return $this->page('account/register', ['title' => 'Create account', 'in' => $in, 'errors' => $errors]);
    }

    private function createAccount(Request $request, string $username, string $email, string $password): Response
    {
        $existing = $this->db->one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($existing !== null) {
            // Don't tell the visitor the address is registered; tell the owner instead.
            $this->trySend(fn() => $this->mail->alreadyRegistered((string)$existing['email'], (string)$existing['username']));
            return $this->checkMail($email);
        }
        try {
            $user = $this->users->create($username, $email, $password, $request->ip);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            return $this->page('account/register', ['title' => 'Create account', 'in' => ['username' => $username, 'email' => $email],
                'errors' => ['username' => 'That username is taken.']]);
        }
        $this->audit->log('user:' . $username, 'user.register', (string)$user['id'], $email, $request->ip);
        $token = $this->users->issueToken((string)$user['id'], 'verify_email');
        if (!$this->trySend(fn() => $this->mail->verify($email, $username, $token))) {
            return $this->message('Account created', [
                "Your account $username was created, but the confirmation e-mail could not be sent right now.",
                'Wait a few minutes and ask for a new link.',
            ], 'resend');
        }
        return $this->checkMail($email);
    }

    private function checkMail(string $email): Response
    {
        return $this->message('Check your e-mail', [
            "We sent a link to $email. Open it to confirm your address, then sign in.",
            'No e-mail after a few minutes? Look in the spam folder, or ask for a new link.',
        ], 'resend');
    }

    private function verifyEmail(Request $request): Response
    {
        $this->requireAccounts();
        $token = $this->users->useToken($request->queryString('token'), 'verify_email');
        if ($token === null) {
            return $this->message('Link not valid', ['This link has expired or was already used.', 'Sign in to check your account, or ask for a new link.'], 'resend');
        }
        $this->db->run('UPDATE users SET email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?', [now(), $token['user_id']]);
        $user = $this->users->find((string)$token['user_id']);
        $this->audit->log('user:' . ($user['username'] ?? '?'), 'user.verified', (string)$token['user_id'], '', $request->ip);
        return $this->message('E-mail confirmed', ['Your account is ready. Sign in to play online, here and in the BlackBox app.'], 'login');
    }

    private function resend(Request $request): Response
    {
        $this->requireAccounts();
        $this->auth->session()->start($request);
        if ($request->method === 'POST') {
            $this->auth->session()->checkCsrf($request);
            if ($this->limits->hit('resend:ip:' . $request->ip, 5, 3600)) {
                $user = $this->users->byLogin($request->formString('login'));
                if ($user !== null && $user['email_verified_at'] === null && $this->limits->hit('resend:user:' . $user['id'], 3, 3600)) {
                    $token = $this->users->issueToken((string)$user['id'], 'verify_email');
                    $this->trySend(fn() => $this->mail->verify((string)$user['email'], (string)$user['username'], $token));
                }
            }
            return $this->message('Check your e-mail', ['If that account is waiting for confirmation, we sent a new link to its e-mail address.'], 'login');
        }
        return $this->page('account/email_form', [
            'title' => 'New confirmation link', 'lead' => 'Enter your username or e-mail address.',
            'action' => '/verify/resend', 'button' => 'Send a new link',
        ]);
    }

    // ===== sign in =====

    private function login(Request $request): Response
    {
        $this->requireAccounts();
        $this->auth->session()->start($request);
        $next = $this->safeNext($request->method === 'POST' ? $request->formString('next') : $request->queryString('next'));
        if ($this->auth->current($request) !== null) {
            return $this->redirect($next);
        }
        $error = null;
        $blocked = null;
        $login = '';
        if ($request->method === 'POST') {
            $this->auth->session()->checkCsrf($request);
            $login = trim($request->formString('login'));
            $password = $request->formString('password');
            $userBucket = 'user-login:' . strtolower($login);
            if (!$this->limits->hit('user-login:ip:' . $request->ip, 30, 900) || $this->limits->count($userBucket, 900) >= 5) {
                $error = 'Too many attempts. Wait 15 minutes and try again.';
            } else {
                $user = $this->users->byLogin($login);
                // Always check a hash so unknown names take as long as known ones.
                $ok = password_verify($password, (string)($user['password_hash'] ?? Users::hash(random_bytes(8))));
                if ($user !== null && $ok) {
                    $this->limits->clear($userBucket);
                    if (password_needs_rehash((string)$user['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
                        $this->db->run('UPDATE users SET password_hash = ? WHERE id = ?', [Users::hash($password), $user['id']]);
                    }
                    $reason = $this->users->blockedReason($user);
                    if ($reason !== null) {
                        $this->audit->log('user:' . $user['username'], 'user.login_blocked', (string)$user['id'], $reason, $request->ip);
                        $blocked = $reason;
                        $error = Users::blockedMessage($reason, $user);
                    } elseif ($user['totp_secret']) {
                        $this->auth->startTwoFactor($request, $user);
                        return $this->redirect('/login/verify' . ($next !== '/' ? '?next=' . rawurlencode($next) : ''));
                    } else {
                        return $this->finishLogin($request, $user, 'password', $next);
                    }
                } else {
                    $this->limits->hit($userBucket, 5, 900);
                    $this->audit->log('user:' . mb_substr($login, 0, 60), 'user.login_failed', '', 'Wrong username or password', $request->ip);
                    $error = 'Wrong username or password.';
                }
            }
        }
        return $this->page('account/login', ['title' => 'Sign in', 'error' => $error, 'blocked' => $blocked, 'login' => $login, 'next' => $next,
            'endedBecause' => $this->auth->endedBecause()]);
    }

    private function loginVerify(Request $request): Response
    {
        $this->requireAccounts();
        $user = $this->auth->pending($request);
        $next = $this->safeNext($request->method === 'POST' ? $request->formString('next') : $request->queryString('next'));
        if ($user === null) {
            return $this->redirect('/login');
        }
        $error = null;
        if ($request->method === 'POST') {
            $this->auth->session()->checkCsrf($request);
            if (!$this->limits->hit('totp:user:' . $user['id'], 6, 300)) {
                $error = 'Too many attempts. Wait 5 minutes and try again.';
            } else {
                $method = $this->twoFactor->verify($user, $request->formString('code'));
                if ($method !== null) {
                    if ($method === 'recovery code') {
                        $this->auth->session()->flash('info', 'You signed in with a recovery code. It can not be used again. '
                            . TwoFactor::codesLeft($this->users->find((string)$user['id']) ?? []) . ' codes left.');
                    }
                    return $this->finishLogin($request, $user, $method, $next);
                }
                $this->audit->log('user:' . $user['username'], 'user.login_2fa_failed', (string)$user['id'], '', $request->ip);
                $error = 'That code is not valid. Use the current 6-digit code from your authenticator app, or a recovery code.';
            }
        }
        return $this->page('account/verify', ['title' => 'Two-factor authentication', 'error' => $error, 'next' => $next]);
    }

    /** @param array<string, mixed> $user */
    private function finishLogin(Request $request, array $user, string $method, string $next): Response
    {
        $this->auth->signIn($request, $user);
        $this->audit->log('user:' . $user['username'], 'user.login', (string)$user['id'], "Signed in with $method (web)", $request->ip);
        if ($this->auth->needs2faSetup($user)) {
            return $this->redirect('/account/2fa');
        }
        return $this->redirect($next);
    }

    private function logout(Request $request): Response
    {
        $this->auth->session()->start($request);
        $this->auth->session()->checkCsrf($request);
        $this->auth->signOut();
        return $this->redirect('/');
    }

    // ===== forgotten password =====

    private function forgot(Request $request): Response
    {
        $this->requireAccounts();
        $this->auth->session()->start($request);
        if ($request->method === 'POST') {
            $this->auth->session()->checkCsrf($request);
            if ($this->limits->hit('forgot:ip:' . $request->ip, 5, 3600)) {
                $user = $this->users->byLogin($request->formString('login'));
                if ($user !== null && $user['status'] !== 'banned' && $this->limits->hit('forgot:user:' . $user['id'], 3, 3600)) {
                    $token = $this->users->issueToken((string)$user['id'], 'reset_password');
                    $this->trySend(fn() => $this->mail->resetPassword((string)$user['email'], (string)$user['username'], $token));
                    $this->audit->log('user:' . $user['username'], 'user.reset_requested', (string)$user['id'], '', $request->ip);
                }
            }
            return $this->message('Check your e-mail', ['If an account matches, we sent a link to its e-mail address. It works for 1 hour.'], 'login');
        }
        return $this->page('account/email_form', [
            'title' => 'Forgot your password?', 'lead' => 'Enter your username or e-mail address and we send you a link to choose a new password.',
            'action' => '/forgot', 'button' => 'Send link',
        ]);
    }

    private function reset(Request $request): Response
    {
        $this->requireAccounts();
        $this->auth->session()->start($request);
        $token = $request->method === 'POST' ? $request->formString('token') : $request->queryString('token');
        if ($this->users->peekToken($token, 'reset_password') === null) {
            return $this->message('Link not valid', ['This link has expired or was already used. Ask for a new one.'], 'forgot');
        }
        $error = null;
        if ($request->method === 'POST') {
            $this->auth->session()->checkCsrf($request);
            $password = $request->formString('password');
            $error = Validate::password($password)
                ?? ($password !== $request->formString('password2') ? 'The passwords are not the same.' : null);
            if ($error === null) {
                $row = $this->users->useToken($token, 'reset_password');
                if ($row === null) {
                    return $this->message('Link not valid', ['This link has expired or was already used. Ask for a new one.'], 'forgot');
                }
                $this->users->setPassword((string)$row['user_id'], $password);
                // Following the link proves the address belongs to them.
                $this->db->run('UPDATE users SET email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?', [now(), $row['user_id']]);
                $user = $this->users->find((string)$row['user_id']);
                $this->audit->log('user:' . ($user['username'] ?? '?'), 'user.password_reset', (string)$row['user_id'], '', $request->ip);
                $this->auth->signOut();
                return $this->message('Password changed', ['Your new password is saved. You were signed out everywhere, also in the app.'], 'login');
            }
        }
        return $this->page('account/reset', ['title' => 'Choose a new password', 'token' => $token, 'error' => $error]);
    }

    private function confirmEmail(Request $request): Response
    {
        $this->requireAccounts();
        $row = $this->users->useToken($request->queryString('token'), 'change_email');
        $user = $row ? $this->users->find((string)$row['user_id']) : null;
        if ($row === null || $user === null || !Users::validEmail((string)$row['new_email'])) {
            return $this->message('Link not valid', ['This link has expired or was already used.'], 'account');
        }
        $old = (string)$user['email'];
        try {
            $this->db->run('UPDATE users SET email = ?, email_verified_at = ? WHERE id = ?', [$row['new_email'], now(), $user['id']]);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            return $this->message('Address in use', ['Another account uses that e-mail address now.'], 'account');
        }
        $this->trySend(fn() => $this->mail->notice($old, (string)$user['username'], 'Your BlackBox e-mail address was changed',
            'The e-mail address of your BlackBox account was changed to ' . $row['new_email'] . '.'));
        $this->audit->log('user:' . $user['username'], 'user.email_changed', (string)$user['id'], "$old -> {$row['new_email']}", $request->ip);
        return $this->message('E-mail address changed', ['From now on we send e-mail to ' . $row['new_email'] . '.'], 'account');
    }

    // ===== account settings =====

    private function settingsPage(Request $request): Response
    {
        $user = $this->requireUser($request);
        return $this->page('account/settings', [
            'title' => 'Account',
            'stats' => $user['player_id'] ? $this->users->stats((string)$user['player_id']) : null,
            'devices' => $this->users->devices((string)$user['id']),
            'codesLeft' => TwoFactor::codesLeft($user),
            'twoFactorRequired' => $this->settings->bool(Settings::REQUIRE_USER_2FA),
        ]);
    }

    private function accountAction(Request $request, string $action): Response
    {
        $user = $this->requireUser($request, post: true);
        $id = (string)$user['id'];
        $actor = 'user:' . $user['username'];
        $session = $this->auth->session();
        $passwordOk = fn() => password_verify($request->formString('current'), (string)$user['password_hash']);

        switch ($action) {
            case 'password':
                $new = $request->formString('password');
                if (!$passwordOk()) {
                    $session->flash('error', 'Your current password is wrong.');
                } elseif ($error = Validate::password($new)) {
                    $session->flash('error', $error);
                } elseif ($new !== $request->formString('password2')) {
                    $session->flash('error', 'The new passwords are not the same.');
                } else {
                    $this->users->setPassword($id, $new);
                    $this->auth->keepAfterEpochChange($user);
                    $this->audit->log($actor, 'user.password_changed', $id, '', $request->ip);
                    $this->trySend(fn() => $this->mail->notice((string)$user['email'], (string)$user['username'],
                        'Your BlackBox password was changed', 'The password of your BlackBox account was just changed.'));
                    $session->flash('success', 'Password changed. Other browsers and the app were signed out.');
                }
                break;

            case 'email':
                $email = trim($request->formString('email'));
                if (!$passwordOk()) {
                    $session->flash('error', 'Your current password is wrong.');
                } elseif (!Users::validEmail($email)) {
                    $session->flash('error', 'Enter a valid e-mail address.');
                } elseif (strcasecmp($email, (string)$user['email']) === 0) {
                    $session->flash('info', 'That is already your address.');
                } elseif (!$this->limits->hit('email-change:user:' . $id, 3, 3600)) {
                    $session->flash('error', 'Too many changes. Try again in an hour.');
                } elseif ($this->db->value('SELECT 1 FROM users WHERE email = ?', [$email]) !== null) {
                    $session->flash('error', 'Another account uses that e-mail address.');
                } else {
                    $token = $this->users->issueToken($id, 'change_email', $email);
                    $sent = $this->trySend(fn() => $this->mail->confirmNewEmail($email, (string)$user['username'], $token));
                    $session->flash($sent ? 'success' : 'error', $sent
                        ? "We sent a link to $email. Your address changes when you open it."
                        : 'The e-mail could not be sent right now. Try again later.');
                }
                break;

            case '2fa-disable':
                if ($this->settings->bool(Settings::REQUIRE_USER_2FA)) {
                    $session->flash('error', 'Two-factor authentication is required on this site and can not be turned off.');
                } elseif (!$passwordOk() || $this->twoFactor->verify($user, $request->formString('code')) === null) {
                    $session->flash('error', 'Your password or the code is wrong.');
                } else {
                    $this->twoFactor->disable($id);
                    $this->audit->log($actor, 'user.2fa_disabled', $id, '', $request->ip);
                    $this->trySend(fn() => $this->mail->notice((string)$user['email'], (string)$user['username'],
                        'Two-factor authentication turned off', 'Two-factor authentication was turned off for your BlackBox account.'));
                    $session->flash('success', 'Two-factor authentication is off.');
                }
                break;

            case 'recovery-codes':
                if (!$user['totp_secret']) {
                    break;
                }
                if (!$passwordOk()) {
                    $session->flash('error', 'Your current password is wrong.');
                    break;
                }
                $session->set('show_codes', $this->twoFactor->replaceRecoveryCodes($id));
                $this->audit->log($actor, 'user.recovery_codes', $id, '', $request->ip);
                return $this->redirect('/account/recovery-codes');

            case 'device-signout':
                $count = $this->users->revokeDevices($id, (int)$request->formString('device'));
                $session->flash('success', $count > 0 ? 'The app was signed out.' : 'That app was already signed out.');
                $this->audit->log($actor, 'user.device_signout', $id, $request->formString('device'), $request->ip);
                break;

            case 'signout-everywhere':
                $this->db->run('UPDATE users SET session_epoch = session_epoch + 1 WHERE id = ?', [$id]);
                $this->users->revokeDevices($id);
                $this->auth->keepAfterEpochChange($user);
                $this->audit->log($actor, 'user.signout_everywhere', $id, '', $request->ip);
                $session->flash('success', 'Signed out from every other browser and app.');
                break;

            case 'delete':
                $codeOk = !$user['totp_secret'] || $this->twoFactor->verify($user, $request->formString('code')) !== null;
                if (!$passwordOk() || !$codeOk) {
                    $session->flash('error', 'Your password or the code is wrong.');
                } elseif (strcasecmp(trim($request->formString('confirm')), (string)$user['username']) !== 0) {
                    $session->flash('error', 'Type your username to confirm.');
                } else {
                    $this->users->delete($id);
                    $this->audit->log($actor, 'user.deleted_self', $id, (string)$user['email'], $request->ip);
                    $this->auth->signOut();
                    return $this->message('Account removed', ['Your account and your scores were removed. Games you created stay, without your name.'], 'home');
                }
                break;

            default:
                throw HttpError::notFound();
        }
        return $this->redirect('/account');
    }

    /** Turns on 2FA (also the forced setup when the admin requires 2FA). */
    private function setup2fa(Request $request): Response
    {
        $user = $this->requireUser($request, post: $request->method === 'POST');
        if ($user['totp_secret']) {
            return $this->redirect('/account');
        }
        $session = $this->auth->session();
        $secret = (string)($session->get('new_totp') ?? '');
        if ($secret === '') {
            $secret = Totp::newSecret();
            $session->set('new_totp', $secret);
        }
        $error = null;
        if ($request->method === 'POST') {
            $this->limits->enforce('totp-setup:user:' . $user['id'], 10, 300);
            $codes = $this->twoFactor->enable((string)$user['id'], $secret, $request->formString('code'));
            if ($codes !== null) {
                $session->remove('new_totp');
                $session->set('show_codes', $codes);
                $this->audit->log('user:' . $user['username'], 'user.2fa_enabled', (string)$user['id'], '', $request->ip);
                return $this->redirect('/account/recovery-codes');
            }
            $error = 'That code is not valid. Check that the time on your phone is correct.';
        }
        return $this->page('account/setup2fa', [
            'title' => 'Two-factor authentication',
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, (string)$user['username'], self::ISSUER),
            'error' => $error,
            'forced' => $this->auth->needs2faSetup($user),
        ]);
    }

    private function showRecoveryCodes(Request $request): Response
    {
        $this->requireUser($request);
        $codes = $this->auth->session()->get('show_codes');
        $this->auth->session()->remove('show_codes');
        if (!is_array($codes)) {
            return $this->redirect('/account');
        }
        return $this->page('account/recovery', ['title' => 'Recovery codes', 'codes' => $codes]);
    }

    // ===== helpers =====

    /**
     * The signed-in user, or a redirect to sign in. While forced 2FA is not set up, only the 2FA pages work.
     * @return array<string, mixed>
     */
    private function requireUser(Request $request, bool $post = false): array
    {
        $this->requireAccounts();
        $user = $this->auth->current($request);
        if ($user === null) {
            if ($why = $this->auth->endedBecause()) {
                $this->auth->session()->start($request);
                $this->auth->session()->flash('info', $why);
            }
            throw new RedirectException($this->url('/login?next=' . rawurlencode($request->path)));
        }
        if ($post) {
            $this->auth->session()->checkCsrf($request);
        }
        if ($this->auth->needs2faSetup($user) && !in_array($request->path, ['/account/2fa', '/account/recovery-codes'], true)) {
            $this->auth->session()->flash('info', 'This site requires two-factor authentication. Set it up to continue.');
            throw new RedirectException($this->url('/account/2fa'));
        }
        return $user;
    }

    private function requireAccounts(): void
    {
        if (!$this->settings->accountsAvailable()) {
            throw new HttpError(503, 'Accounts are not ready', 'The administrator has to update the database first (Admin → Settings → Apply migrations).');
        }
    }

    /** Runs a mail send; on failure logs it and returns false. */
    private function trySend(callable $send): bool
    {
        try {
            $send();
            return true;
        } catch (MailException $e) {
            error_log('BlackBox mail: ' . $e->getMessage());
            return false;
        }
    }

    /** Only paths on this site, so a link can't send people elsewhere after signing in. */
    private function safeNext(string $next): string
    {
        $ok = preg_match('~^/(?!/)[A-Za-z0-9/_.-]*(\?[A-Za-z0-9=&%_.-]*)?$~', $next) && !str_starts_with($next, '/login') && $next !== '/';
        return $ok ? $next : '/play'; // the game menu (/ is the landing page)
    }

    private function url(string $path): string
    {
        return $this->config->basePath() . $path;
    }

    private function redirect(string $path): Response
    {
        return Response::redirect($this->url($path));
    }

    /**
     * A short page with a title, some text and one next step.
     * @param list<string> $paragraphs
     * @param 'login'|'resend'|'forgot'|'account'|'home'|'closed' $next
     */
    private function message(string $title, array $paragraphs, string $next): Response
    {
        return $this->page('account/message', ['title' => $title, 'paragraphs' => $paragraphs, 'next' => $next]);
    }

    /** @param array<string, mixed> $vars */
    private function page(string $template, array $vars): Response
    {
        $session = $this->auth->session();
        $vars += [
            'csrf' => $session->isStarted() ? $session->csrf() : '',
            'flash' => $session->isStarted() ? $session->takeFlash() : null,
            'user' => $this->request ? $this->auth->current($this->request) : null,
        ];
        $response = Response::html($this->view->render($template, $vars, 'account/layout'));
        $response->headers['Cache-Control'] = 'no-store';
        $response->headers['Referrer-Policy'] = 'no-referrer'; // tokens in the URL must not leak
        return $response;
    }
}
