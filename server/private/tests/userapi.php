<?php
// API tests with user accounts: the desktop app signs in (device token bound to its key), the web uses its
// session + CSRF header, admin rules (pause, ban, forced 2FA, computer approval) apply to both.
declare(strict_types=1);

namespace BlackBox\Server\Tests;

use BlackBox\Server\Db;
use BlackBox\Server\Security\Totp;

/** A browser signed in on the game web, calling the JSON API like the web game does. */
final class WebPlayer
{
    public Browser $browser;
    public string $csrf = '';

    public function __construct(string $base)
    {
        $this->browser = new Browser($base);
    }

    /** @return array{int, array<string, mixed>|null, array<string, string>} */
    public function call(string $method, string $path, ?array $body = null, bool $withCsrf = true): array
    {
        $headers = ['Accept: application/json', 'Content-Type: application/json'];
        if ($withCsrf && $this->csrf !== '') {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        return http($method, $this->browser->base . '/api/v1' . $path, $headers, $body === null ? '' : (string)json_encode($body), $this->browser->jar);
    }
}

function runUserApiTests(string $base, Db $db, array $fixtures): void
{
    echo "\nUser API tests against $base\n";
    $mailUrl = getenv('MAILPIT_URL') ?: '';
    if ($mailUrl === '') {
        echo "  skip  (set MAILPIT_URL to run the user API tests)\n";
        return;
    }
    $mail = new Mailbox(rtrim($mailUrl, '/'));
    $db->run("UPDATE settings SET value = '0' WHERE name = 'require_app_approval'");
    $db->run("UPDATE settings SET value = '0' WHERE name = 'require_user_2fa'");
    $db->run('DELETE FROM rate_limits');
    $password = 'correct horse battery';

    // Registers and confirms a user through the real pages.
    $makeUser = function (string $name) use ($base, $mail, $password): void {
        $browser = new Browser($base);
        $browser->post('/register', ['username' => $name, 'email' => "$name@example.com", 'password' => $password, 'password2' => $password]);
        $browser->get($mail->link("$name@example.com", '/verify?token='));
    };
    $makeUser('carol');
    $makeUser('dave');

    $plays = array_values(array_filter($fixtures['plays'], fn($p) => $p['outcome'] === 'Solved' && count($p['rays']) >= 1));
    $play = $plays[5];
    $other = $plays[6];
    $scoreOf = fn(array $p) => ['scoreId' => TestApp::guid(), 'outcome' => 'Solved', 'rays' => $p['rays'], 'guesses' => $p['guesses'], 'gameTimeMs' => 30000, 'timeLimitSeconds' => null];

    $app = new TestApp($base);
    $app2 = new TestApp($base);
    $token = '';
    $carolPlayer = (string)$db->value("SELECT p.id FROM players p JOIN users u ON u.id = p.user_id WHERE u.username = 'carol'");
    $bearer = function (string $t): array { return ['headers' => ["X-BB-Token: $t"]]; };

    test('service info tells apps how accounts work here', function () use ($app) {
        [, $info] = $app->call('GET', '', null, ['unsigned' => true]);
        same(true, $info['accounts']);
        same(false, $info['appApprovalRequired']);
        check(str_ends_with($info['registerUrl'], '/register'), 'register link');
    });

    test('without approval, a new computer is approved at once but can only read until a user signs in', function () use ($app, $app2, $play) {
        [$status, $body] = $app->register();
        same(201, $status);
        same('approved', $body['status']);
        same(201, $app2->register()[0]);
        same(200, $app->call('GET', '/leaderboard/players')[0]);
        [$status, $body] = $app->call('POST', '/games', ['code' => $play['code'], 'name' => 'x', 'type' => 'Created']);
        same(401, $status);
        same('login_required', $body['errors']['auth'] ?? null);
    });

    test('app sign-in: wrong password, then a device token', function () use ($app, $db, &$token, $password) {
        [$status, $body] = $app->call('POST', '/auth/login', ['login' => 'carol', 'password' => 'nope nope nope']);
        same(401, $status);
        same('credentials', $body['errors']['auth'] ?? null);
        same(401, $app->call('POST', '/auth/login', ['login' => 'carol', 'password' => $password], ['unsigned' => true])[0], 'must be signed by an app');
        [$status, $body] = $app->call('POST', '/auth/login', ['login' => 'Carol', 'password' => $password, 'deviceName' => 'Test PC']);
        same(200, $status, json_encode($body));
        same('carol', $body['user']['username']);
        $token = $body['token'];
        check(strlen($token) >= 40, 'token');
        same(1, (int)$db->value("SELECT COUNT(*) FROM user_devices d JOIN users u ON u.id = d.user_id WHERE u.username = 'carol' AND d.name = 'Test PC'"));
    });

    test('the app uploads games and scores as the user; scores are idempotent', function () use ($app, $play, $scoreOf, &$token, $bearer, $carolPlayer, $db) {
        [$status, $game] = $app->call('POST', '/games', ['code' => $play['code'], 'name' => "Carol's game", 'type' => 'Created'], $bearer($token));
        same(201, $status, json_encode($game));
        same('carol', $game['createdBy']['name']);
        same(403, $app->call('POST', '/games', ['code' => $play['code'], 'name' => 'x', 'type' => 'Created', 'playerId' => TestApp::guid()], $bearer($token))[0], 'only as yourself');
        $score = $scoreOf($play);
        [$status, $saved] = $app->call('POST', "/games/{$play['code']}/scores", $score, $bearer($token));
        same(201, $status, json_encode($saved));
        same($carolPlayer, $saved['playerId']);
        same(200, $app->call('POST', "/games/{$play['code']}/scores", $score, $bearer($token))[0], 'retry');
        same('app', $db->value('SELECT source FROM scores WHERE client_id = ?', [$score['scoreId']]));
    });

    test('a device token only works with the app that signed in', function () use ($app2, $play, $scoreOf, &$token, $bearer) {
        [$status, $body] = $app2->call('POST', "/games/{$play['code']}/scores", $scoreOf($play), $bearer($token));
        same(401, $status);
        same('token', $body['errors']['auth'] ?? null);
    });

    $web = new WebPlayer($base);

    test('web: signed-in player gets a CSRF token and uploads with it', function () use ($web, $password, $other, $scoreOf, $db) {
        [, $me] = $web->call('GET', '/auth/me');
        same(null, $me['user'], 'not signed in yet');
        same(401, $web->call('POST', '/games', ['code' => $other['code'], 'name' => 'Web game', 'type' => 'Random'])[0]);
        $web->browser->post('/login', ['login' => 'dave', 'password' => $password]);
        [, $me] = $web->call('GET', '/auth/me');
        same('dave', $me['user']['username']);
        $web->csrf = $me['csrfToken'];
        [$status, $body] = $web->call('POST', '/games', ['code' => $other['code'], 'name' => 'Web game', 'type' => 'Random'], withCsrf: false);
        same(403, $status, 'CSRF header required');
        same('csrf', $body['errors']['auth'] ?? null);
        same(201, $web->call('POST', '/games', ['code' => $other['code'], 'name' => 'Web game', 'type' => 'Random'])[0]);
        $score = $scoreOf($other);
        [$status, $saved] = $web->call('POST', "/games/{$other['code']}/scores", $score);
        same(201, $status, json_encode($saved));
        same('web', $db->value('SELECT source FROM scores WHERE client_id = ?', [$score['scoreId']]));
    });

    test('web: sync mine=1 lists only my games; leaderboards are public', function () use ($web, $base, $play, $other) {
        [, $mine] = $web->call('GET', '/sync?mine=1');
        same([$other['code']], array_column($mine['items'], 'code'));
        same(401, (new WebPlayer($base))->call('GET', '/sync?mine=1')[0], 'mine needs a user');
        [$status, $board] = (new WebPlayer($base))->call('GET', "/games/{$play['code']}/leaderboard");
        same(200, $status);
        same('carol', $board['items'][0]['playerName']);
    });

    test('only the creator renames a game, also across app and web', function () use ($web, $app, $play, $other, &$token, $bearer) {
        same(403, $web->call('PATCH', "/games/{$play['code']}", ['name' => 'Taken over'])[0]);
        [$status, $game] = $app->call('PATCH', "/games/{$play['code']}", ['name' => 'Carol renamed'], $bearer($token));
        same(200, $status);
        same('Carol renamed', $game['name']);
        same(403, $app->call('DELETE', "/games/{$other['code']}", null, $bearer($token))[0]);
    });

    test('paused users can not upload, from the app or the web', function () use ($web, $app, $db, $play, $other, $scoreOf, &$token, $bearer) {
        $db->run("UPDATE users SET status = 'paused', paused_until = NULL, status_reason = 'Spam' WHERE username IN ('carol', 'dave')");
        try {
            [$status, $body] = $app->call('POST', "/games/{$play['code']}/scores", $scoreOf($play), $bearer($token));
            same(403, $status);
            same('paused', $body['errors']['userStatus'] ?? null);
            check(str_contains($body['detail'], 'Spam'), 'reason shown');
            same(401, $web->call('POST', "/games/{$other['code']}/scores", $scoreOf($other))[0], 'web session ended');
        } finally {
            $db->run("UPDATE users SET status = 'active', status_reason = '' WHERE username IN ('carol', 'dave')");
        }
    });

    test('forced 2FA: app sign-in and old tokens need 2FA to be set up first', function () use ($app, $db, $play, $scoreOf, &$token, $bearer, $password) {
        $db->run("UPDATE settings SET value = '1' WHERE name = 'require_user_2fa'");
        try {
            [$status, $body] = $app->call('POST', "/games/{$play['code']}/scores", $scoreOf($play), $bearer($token));
            same(403, $status);
            same('setup_required', $body['errors']['twoFactor'] ?? null);
            [$status, $body] = $app->call('POST', '/auth/login', ['login' => 'carol', 'password' => $password]);
            same(403, $status);
            same('setup_required', $body['errors']['twoFactor'] ?? null);
        } finally {
            $db->run("UPDATE settings SET value = '0' WHERE name = 'require_user_2fa'");
        }
    });

    test('app sign-in with 2FA asks for the code', function () use ($app2, $db, $password) {
        $secret = Totp::newSecret();
        $crypto = new \BlackBox\Server\Security\Crypto(\BlackBox\Server\Config::load(getenv('BLACKBOX_CONFIG') ?: '')->secretKey());
        $db->run("UPDATE users SET totp_secret = ?, totp_last_step = 0 WHERE username = 'dave'", [$crypto->encrypt($secret)]);
        [$status, $body] = $app2->call('POST', '/auth/login', ['login' => 'dave', 'password' => $password]);
        same(401, $status);
        same('required', $body['errors']['twoFactor'] ?? null);
        [$status, $body] = $app2->call('POST', '/auth/login', ['login' => 'dave', 'password' => $password, 'totpCode' => '000000']);
        same('invalid', $body['errors']['twoFactor'] ?? null);
        [$status, $body] = $app2->call('POST', '/auth/login', ['login' => 'dave', 'password' => $password, 'totpCode' => Totp::code($secret, intdiv(time(), 30))]);
        same(200, $status, json_encode($body));
        same(true, $body['user']['twoFactor']);
    });

    test('sign-out ends the token; the account page lists and signs out apps', function () use ($app, $base, $db, &$token, $bearer, $password) {
        [$status, $me] = $app->call('GET', '/auth/me', null, $bearer($token));
        same(200, $status);
        same('carol', $me['user']['username']);
        same(204, $app->call('POST', '/auth/logout', null, $bearer($token))[0]);
        [$status, $body] = $app->call('GET', '/auth/me', null, $bearer($token));
        same(401, $status);
        same('token', $body['errors']['auth'] ?? null);

        [, $body] = $app->call('POST', '/auth/login', ['login' => 'carol', 'password' => $password, 'deviceName' => 'Kitchen PC']);
        $second = $body['token'];
        $carol = new Browser($base);
        $carol->post('/login', ['login' => 'carol', 'password' => $password]);
        [, $page] = $carol->get('/account');
        check(str_contains($page, 'Kitchen PC'), 'device listed');
        preg_match('/name="device" value="(\d+)"/', $page, $m);
        $carol->post('/account/device-signout', ['device' => $m[1]], csrfFrom: '/account');
        same(401, $app->call('GET', '/auth/me', null, $bearer($second))[0], 'signed out from the web');
    });

    test('with approval required, a signed-in user on an unapproved computer can not upload', function () use ($base, $db, $play, $scoreOf, $password) {
        $db->run("UPDATE settings SET value = '1' WHERE name = 'require_app_approval'");
        try {
            $new = new TestApp($base);
            [, $body] = $new->register();
            same('pending', $body['status']);
            [$status, $body] = $new->call('POST', '/auth/login', ['login' => 'carol', 'password' => $password]);
            same(403, $status);
            same('pending', $body['errors']['appStatus'] ?? null);
        } finally {
            $db->run("UPDATE settings SET value = '0' WHERE name = 'require_app_approval'");
        }
    });
}
