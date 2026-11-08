<?php
// End-to-end tests of the account pages (register, e-mail links, sign-in with 2FA, settings, admin rules).
// E-mail is read from Mailpit (MAILPIT_URL, the dev stack sets it).
declare(strict_types=1);

namespace BlackBox\Server\Tests;

use BlackBox\Server\Db;
use BlackBox\Server\Security\Totp;

/** The Mailpit inbox of the dev stack. */
final class Mailbox
{
    public function __construct(private readonly string $url)
    {
    }

    public function clear(): void
    {
        http('DELETE', $this->url . '/api/v1/messages');
    }

    /** @return array{subject: string, text: string}|null the newest message to that address */
    public function latest(string $to): ?array
    {
        [, $list] = http('GET', $this->url . '/api/v1/search?limit=1&query=' . rawurlencode('to:"' . $to . '"'));
        $id = $list['messages'][0]['ID'] ?? null;
        if ($id === null) {
            return null;
        }
        [, $message] = http('GET', $this->url . '/api/v1/message/' . rawurlencode($id));
        return ['subject' => (string)($message['Subject'] ?? ''), 'text' => (string)($message['Text'] ?? '')];
    }

    public function count(string $to): int
    {
        [, $list] = http('GET', $this->url . '/api/v1/search?query=' . rawurlencode('to:"' . $to . '"'));
        return (int)($list['messages_count'] ?? 0);
    }

    /** The site path of the first link in the newest message to that address, e.g. "/verify?token=…". */
    public function link(string $to, string $path): string
    {
        $mail = $this->latest($to) ?? throw new \RuntimeException("No e-mail to $to");
        if (!preg_match('~https?://[^/\s]+(' . preg_quote($path, '~') . '[^\s]*)~', $mail['text'], $m)) {
            throw new \RuntimeException("No $path link in: " . $mail['subject']);
        }
        return $m[1];
    }
}

function runAccountTests(string $base, Db $db): void
{
    echo "\nAccount tests against $base\n";
    $mailUrl = getenv('MAILPIT_URL') ?: '';
    if ($mailUrl === '') {
        echo "  skip  (set MAILPIT_URL to run the account tests)\n";
        return;
    }
    $mail = new Mailbox(rtrim($mailUrl, '/'));
    $mail->clear();
    $db->run('DELETE FROM users');
    $db->run("UPDATE settings SET value = '1' WHERE name = 'registration_open'");
    $db->run("UPDATE settings SET value = '0' WHERE name = 'require_user_2fa'");
    $password = 'correct horse battery';
    $ada = new Browser($base);
    $secret = '';
    $recovery = [];

    test('registration checks username, e-mail and password', function () use ($ada) {
        [$status, $page] = $ada->post('/register', ['username' => 'a', 'email' => 'nope', 'password' => 'short', 'password2' => 'other']);
        same(200, $status);
        check(str_contains($page, 'Use 3-20 letters'), 'username rule');
        check(str_contains($page, 'valid e-mail'), 'e-mail rule');
        check(str_contains($page, 'at least 12'), 'password rule');
        [, $page] = $ada->post('/register', ['username' => 'Admin', 'email' => 'x@example.com', 'password' => str_repeat('p', 12), 'password2' => str_repeat('p', 12)]);
        check(str_contains($page, 'reserved'), 'reserved name');
        same(400, $ada->post('/register', ['username' => 'ada'], withCsrf: false)[0], 'CSRF required');
    });

    test('register sends a confirmation link; the account needs it before sign-in', function () use ($ada, $db, $mail, $password) {
        [$status, $page] = $ada->post('/register', ['username' => 'Ada', 'email' => 'ada@example.com', 'password' => $password, 'password2' => $password]);
        same(200, $status);
        check(str_contains($page, 'Check your e-mail'), 'check mail page');
        $user = $db->one('SELECT * FROM users WHERE username = ?', ['Ada']);
        check($user !== null && $user['email_verified_at'] === null, 'user created, not verified');
        same('Ada', $db->value('SELECT name FROM players WHERE user_id = ?', [$user['id']]), 'player row with the username');
        check(str_contains($mail->latest('ada@example.com')['subject'] ?? '', 'Confirm'), 'confirmation mail');
        [, $page] = $ada->post('/login', ['login' => 'ada', 'password' => $password]);
        check(str_contains($page, 'Confirm your e-mail address first'), 'not before confirming');
    });

    test('usernames are unique ignoring case; a used e-mail tells its owner instead', function () use ($ada, $db, $mail, $password) {
        [, $page] = (new Browser($ada->base))->post('/register', ['username' => 'ADA', 'email' => 'other@example.com', 'password' => $password, 'password2' => $password]);
        check(str_contains($page, 'taken'), 'username taken');
        $before = $mail->count('ada@example.com');
        [, $page] = (new Browser($ada->base))->post('/register', ['username' => 'Ada2', 'email' => 'ADA@example.com', 'password' => $password, 'password2' => $password]);
        check(str_contains($page, 'Check your e-mail'), 'same answer as a new account');
        same(null, $db->value('SELECT id FROM users WHERE username = ?', ['Ada2']), 'no second account');
        same($before + 1, $mail->count('ada@example.com'), 'owner got a notice');
    });

    test('the confirmation link works once', function () use ($ada, $mail, $db) {
        // The newest mail is the "already registered" notice; get the confirmation by asking for a new link.
        [, $page] = $ada->post('/verify/resend', ['login' => 'Ada']);
        check(str_contains($page, 'Check your e-mail'), 'resend page');
        $link = $mail->link('ada@example.com', '/verify?token=');
        [, $page] = $ada->get($link);
        check(str_contains($page, 'E-mail confirmed'), 'confirmed');
        check($db->value('SELECT email_verified_at FROM users WHERE username = ?', ['Ada']) !== null, 'stored');
        [, $page] = $ada->get($link);
        check(str_contains($page, 'Link not valid'), 'used link refused');
    });

    test('sign in, wrong password, and only local "next" redirects', function () use ($ada, $password) {
        [, $page] = $ada->post('/login', ['login' => 'Ada', 'password' => 'wrong password 123']);
        check(str_contains($page, 'Wrong username or password'), 'wrong password');
        [$status, , $headers] = $ada->post('/login', ['login' => 'ada@example.com', 'password' => $password, 'next' => '//evil.example/x']);
        same(303, $status);
        same('/play', parse_url($headers['location'], PHP_URL_PATH), 'next to another site is ignored: to the game');
        [$status, $page, $headers] = $ada->get('/account');
        same(200, $status);
        check(str_contains($page, 'ada@example.com'), 'account page');
        same('no-store', $headers['cache-control'] ?? null);
    });

    test('turn on 2FA; then sign-in asks for the code or a recovery code', function () use ($ada, $password, &$secret, &$recovery) {
        [, $page] = $ada->get('/account/2fa');
        preg_match('/<code class="secret">([A-Z2-7 ]+)<\/code>/', $page, $m);
        $secret = str_replace(' ', '', $m[1] ?? '');
        check(strlen($secret) === 32, 'secret shown');
        [, $page] = $ada->post('/account/2fa', ['code' => '000000']);
        check(str_contains($page, 'not valid'), 'wrong code');
        $step = intdiv(time(), 30);
        [$status, , $headers] = $ada->post('/account/2fa', ['code' => Totp::code($secret, $step)]);
        same(303, $status);
        [, $page] = $ada->get('/account/recovery-codes');
        preg_match_all('/<li>([a-z2-7]{5}-[a-z2-7]{5})<\/li>/', $page, $codes);
        same(10, count($codes[1]), 'ten recovery codes');
        $recovery = $codes[1];

        $phone = new Browser($ada->base);
        [, , $headers] = $phone->post('/login', ['login' => 'Ada', 'password' => $password]);
        check(str_ends_with(parse_url($headers['location'], PHP_URL_PATH), '/login/verify'), 'asks for the code');
        same(303, $phone->get('/account')[0], 'not signed in yet');
        [, $page] = $phone->post('/login/verify', ['code' => '123456'], csrfFrom: '/login/verify');
        check(str_contains($page, 'not valid'), 'wrong code refused');
        [$status] = $phone->post('/login/verify', ['code' => $codes[1][0]], csrfFrom: '/login/verify');
        same(303, $status, 'recovery code accepted');
        same(200, $phone->get('/account')[0]);

        $third = new Browser($ada->base);
        $third->post('/login', ['login' => 'Ada', 'password' => $password]);
        [, $page] = $third->post('/login/verify', ['code' => $codes[1][0]], csrfFrom: '/login/verify');
        check(str_contains($page, 'not valid'), 'a recovery code works once');
        [$status] = $third->post('/login/verify', ['code' => Totp::code($secret, $step + 1)], csrfFrom: '/login/verify');
        same(303, $status, 'next TOTP code accepted');
    });

    test('forgot password: link by e-mail, new password signs out every session', function () use ($ada, $mail, $password, &$recovery) {
        [, $page] = (new Browser($ada->base))->post('/forgot', ['login' => 'nobody@example.com']);
        check(str_contains($page, 'If an account matches'), 'same answer for unknown accounts');
        $guest = new Browser($ada->base);
        $guest->post('/forgot', ['login' => 'Ada']);
        $link = $mail->link('ada@example.com', '/reset?token=');
        [, $page] = $guest->get($link);
        check(str_contains($page, 'Choose a new password'), 'reset form');
        $token = substr($link, strpos($link, '=') + 1);
        [, $page] = $guest->post('/reset', ['token' => $token, 'password' => 'short', 'password2' => 'short'], csrfFrom: $link);
        check(str_contains($page, 'at least 12'), 'rules apply');
        [, $page] = $guest->post('/reset', ['token' => $token, 'password' => $password . '!', 'password2' => $password . '!'], csrfFrom: $link);
        check(str_contains($page, 'Password changed'), 'changed');
        [$status, , $headers] = $ada->get('/account');
        same(303, $status, 'old session ended');
        check(str_contains($headers['location'], '/login'), 'to sign-in');
        [, $page] = $guest->get($link);
        check(str_contains($page, 'Link not valid'), 'link used');
        // Sign in again for the next tests.
        $ada->post('/login', ['login' => 'Ada', 'password' => $password . '!']);
        // Every TOTP code of this 30 s window is used up by now: sign in with a recovery code.
        [$status] = $ada->post('/login/verify', ['code' => $recovery[1]], csrfFrom: '/login/verify');
        same(303, $status);
    });

    test('change e-mail: confirmed from the new address, notice to the old one', function () use ($ada, $mail, $db, $password) {
        $before = $mail->count('ada@example.com');
        [, , $headers] = $ada->post('/account/email', ['email' => 'ada@example.org', 'current' => $password . '!'], csrfFrom: '/account');
        same('/account', parse_url($headers['location'], PHP_URL_PATH));
        same('ada@example.com', $db->value('SELECT email FROM users WHERE username = ?', ['Ada']), 'not before confirming');
        [, $page] = $ada->get($mail->link('ada@example.org', '/email/confirm?token='));
        check(str_contains($page, 'E-mail address changed'), 'changed');
        same('ada@example.org', $db->value('SELECT email FROM users WHERE username = ?', ['Ada']));
        same($before + 1, $mail->count('ada@example.com'), 'old address told');
    });

    test('forced 2FA: a user without it can only set it up', function () use ($base, $db, $mail, $password) {
        $bob = new Browser($base);
        $bob->post('/register', ['username' => 'bob', 'email' => 'bob@example.com', 'password' => $password, 'password2' => $password]);
        $bob->get($mail->link('bob@example.com', '/verify?token='));
        $db->run("UPDATE settings SET value = '1' WHERE name = 'require_user_2fa'");
        try {
            [, , $headers] = $bob->post('/login', ['login' => 'bob', 'password' => $password]);
            same('/account/2fa', parse_url($headers['location'], PHP_URL_PATH), 'straight to 2FA setup');
            [$status, , $headers] = $bob->get('/account');
            same(303, $status);
            same('/account/2fa', parse_url($headers['location'], PHP_URL_PATH), 'other pages lead back to setup');
            [, $page] = $bob->get('/account/2fa');
            check(str_contains($page, 'requires two-factor'), 'explains why');
        } finally {
            $db->run("UPDATE settings SET value = '0' WHERE name = 'require_user_2fa'");
        }
    });

    test('paused and banned accounts are signed out and can not sign in', function () use ($base, $db, $password) {
        $bob = new Browser($base);
        $bob->post('/login', ['login' => 'bob', 'password' => $password]);
        same(200, $bob->get('/account')[0]);
        $db->run("UPDATE users SET status = 'paused', paused_until = UTC_TIMESTAMP() + INTERVAL 1 DAY, status_reason = 'Cool down' WHERE username = 'bob'");
        same(303, $bob->get('/account')[0], 'session ended');
        [, $page] = $bob->post('/login', ['login' => 'bob', 'password' => $password]);
        check(str_contains($page, 'paused until') && str_contains($page, 'Cool down'), 'pause shown with reason');
        $db->run("UPDATE users SET paused_until = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE username = 'bob'");
        same(303, $bob->post('/login', ['login' => 'bob', 'password' => $password])[0], 'pause over: signs in');
        same('active', $db->value("SELECT status FROM users WHERE username = 'bob'"));
        $db->run("UPDATE users SET status = 'banned', status_reason = 'Cheating' WHERE username = 'bob'");
        [, $page] = (new Browser($base))->post('/login', ['login' => 'bob', 'password' => $password]);
        check(str_contains($page, 'banned') && str_contains($page, 'Cheating'), 'ban shown');
    });

    test('registration can be closed', function () use ($base, $db) {
        $db->run("UPDATE settings SET value = '0' WHERE name = 'registration_open'");
        try {
            [, $page] = (new Browser($base))->get('/register');
            check(str_contains($page, 'Registration is closed'), 'closed');
        } finally {
            $db->run("UPDATE settings SET value = '1' WHERE name = 'registration_open'");
        }
    });

    test('remove account needs password, 2FA code and the username', function () use ($ada, $db, $password, &$recovery) {
        $id = $db->value("SELECT id FROM users WHERE username = 'Ada'");
        [, , $headers] = $ada->post('/account/delete', ['confirm' => 'Ada', 'current' => $password . '!', 'code' => '000000'], csrfFrom: '/account');
        check($db->value('SELECT id FROM users WHERE id = ?', [$id]) !== null, 'wrong code: kept');
        [, $page] = $ada->post('/account/delete', ['confirm' => 'ada', 'current' => $password . '!', 'code' => $recovery[2]], csrfFrom: '/account');
        check(str_contains($page, 'Account removed'), 'removed');
        same(null, $db->value('SELECT id FROM users WHERE id = ?', [$id]));
        same(null, $db->value('SELECT id FROM players WHERE user_id = ?', [$id]), 'player removed too');
    });
}
