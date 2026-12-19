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

    test('rewards: a signed-in player earns badges, sees them once, and others can look', function () use ($app, &$token, $bearer, $carolPlayer, $db) {
        [$status, $mine] = $app->call('GET', '/achievements', null, $bearer($token));
        same(200, $status, json_encode($mine));
        $byId = array_column($mine['items'], null, 'id');
        check($byId['game-maker']['unlocked'], 'game-maker for the uploaded game');
        check($byId['first-solve']['unlocked'], 'first-solve for the solved score');
        check(!$byId['learner']['unlocked'], 'not the guide yet');
        same(1, $byId['architect-1']['progress'], 'progress towards 5 games');
        same(5, $byId['architect-1']['goal']);
        $unseen = array_column($mine['unseen'], 'id');
        check(in_array('game-maker', $unseen, true) && in_array('first-solve', $unseen, true), 'both are new: ' . json_encode($unseen));
        same(count($byId), $mine['total']);

        [$status, $seen] = $app->call('POST', '/achievements/seen', ['ids' => ['game-maker']], $bearer($token));
        same(200, $status, json_encode($seen));
        check(!in_array('game-maker', array_column($seen['unseen'], 'id'), true), 'game-maker seen');
        same(422, $app->call('POST', '/achievements/seen', ['ids' => ['no-such-badge']], $bearer($token))[0]);
        same(200, $app->call('POST', '/achievements/seen', [], $bearer($token))[0]);
        same([], $app->call('GET', '/achievements', null, $bearer($token))[1]['unseen'], 'all seen');

        [$status, $guide] = $app->call('POST', '/achievements/guide', [], $bearer($token));
        same(200, $status);
        same(['learner'], array_column($guide['unlocked'], 'id'));
        same(['learner'], array_column($app->call('POST', '/achievements/guide', [], $bearer($token))[1]['unlocked'], 'id'), 'still unseen, not twice');

        [$status, $public] = $app->call('GET', "/players/$carolPlayer/achievements", null, ['unsigned' => true]);
        same(200, $status);
        same(true, $public['eligible']);
        same((int)$db->value('SELECT COUNT(*) FROM player_achievements WHERE player_id = ?', [$carolPlayer]), $public['unlocked']);
        check(!array_key_exists('seen', $public['items'][0]), 'seen flags are private');
        same(404, $app->call('GET', '/players/' . TestApp::guid() . '/achievements', null, ['unsigned' => true])[0]);
        same(401, $app->call('GET', '/achievements')[0], 'only signed in');
        [$status, $catalog] = $app->call('GET', '/achievements/catalog', null, ['unsigned' => true]);
        same(200, $status);
        same(false, $catalog['eligible']);
        same($public['total'], count($catalog['items']));
        same([], array_filter($catalog['items'], fn($i) => $i['unlocked']), 'nothing unlocked for guests');

        $carol = array_values(array_filter($app->call('GET', '/leaderboard/players')[1]['items'], fn($r) => $r['playerId'] === $carolPlayer))[0];
        same($public['unlocked'], $carol['rewards'], 'rewards in the players ranking');
    });

    test('web: the signed-in browser reads its badges without a CSRF header (a GET)', function () use ($base, $password) {
        $web = new WebPlayer($base);
        $web->browser->post('/login', ['login' => 'carol', 'password' => $password]);
        [$status, $mine] = $web->call('GET', '/achievements', null, false);
        same(200, $status, json_encode($mine));
        same(true, $mine['eligible']);
        same(401, (new WebPlayer($base))->call('GET', '/achievements', null, false)[0], 'guests');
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

    test('web: other board sizes and puzzles are played on the web; apps never see them', function () use ($web, $app, $db, $base) {
        $sized = json_decode((string)file_get_contents(__DIR__ . '/fixtures-sizes.json'), true)['layouts'];
        $ten = array_values(array_filter($sized, fn($f) => $f['size'] === 10))[1];
        [$status, $game] = $web->call('POST', '/games', ['code' => $ten['code'], 'name' => 'Big board', 'type' => 'Created']);
        same(201, $status, json_encode($game));
        same(10, $game['size']);
        same(count($ten['atoms']), $game['atoms']);
        same(null, $game['norm']);
        same(substr($ten['code'], 0, 2) . '-', substr($game['displayCode'], 0, 3));
        $score = ['scoreId' => TestApp::guid(), 'outcome' => 'Solved', 'rays' => [37], 'guesses' => $ten['atoms'], 'gameTimeMs' => 30000, 'timeLimitSeconds' => null];
        [$status, $saved] = $web->call('POST', "/games/{$ten['code']}/scores", $score);
        same(201, $status, json_encode($saved));
        same(1, $saved['score']);
        same(422, $web->call('POST', "/games/{$ten['code']}/scores", ['rays' => [41], 'scoreId' => TestApp::guid()] + $score)[0], 'port 41 on 10x10');
        $badges = array_column($web->call('GET', '/achievements', null, false)[1]['items'], null, 'id');
        check($badges['wide-board']['unlocked'], 'a 10x10 solve earns "Wide board"');
        check(!$badges['huge-board']['unlocked'] && !$badges['giant-board']['unlocked'], 'but not the bigger boards');
        same(2, $badges['board-collector']['progress'], '8x8 and 10x10 solved');

        // An 8x8 puzzle (premade, web only).
        $puzzle = \BlackBox\Server\Game\Layout::fromCells([[1, 0], [6, 2], [3, 5], [0, 7], [7, 6]])->code();
        $db->run("INSERT INTO games (code, name, type, size, atoms, norm, norm_rays, difficulty, fair, norm_source, created_at, updated_at)
                  VALUES (?, 'Puzzle test', 'Puzzle', 8, 5, 12, 4, 2, 1, 'computed', NOW(3), NOW(3))", [$puzzle]);

        same(1, $web->call('GET', '/games?size=10&q=' . urlencode('Big board'))[1]['total'], 'the web finds it');
        same(1, $web->call('GET', '/games?type=Puzzle&q=' . urlencode('Puzzle test'))[1]['total'], 'the web finds puzzles');
        same(0, $app->call('GET', '/games?size=10')[1]['total'], 'apps only get 8x8');
        same(0, $app->call('GET', '/games?q=' . urlencode('Big board'))[1]['total']);
        same(0, $app->call('GET', '/games?type=Puzzle')[1]['total'], 'apps get no puzzles');
        $synced = [];
        for ($page = 1; ; $page++) {
            [, $body] = $app->call('GET', "/sync?pageSize=200&page=$page");
            array_push($synced, ...array_column($body['items'], 'code'));
            if ($page * 200 >= $body['total']) {
                break;
            }
        }
        check(!in_array($ten['code'], $synced, true) && !in_array($puzzle, $synced, true), 'app sync has neither');
        check(array_filter($synced, fn($c) => strlen($c) !== 13) === [], 'app sync has only 13-character codes');
        $latest = array_column($web->call('GET', '/leaderboard/latest?limit=20')[1]['items'], 'code');
        check(in_array($ten['code'], $latest, true), 'the web front page shows the new 10x10 game');
        check(!in_array($puzzle, $latest, true), 'puzzles are not "latest games"');
        check(!in_array($ten['code'], array_column($app->call('GET', '/leaderboard/latest?limit=20')[1]['items'], 'code'), true), 'nor for apps');

        // The Puzzles page: counts per size, then every puzzle of a size with the player's best score.
        [$status, $list] = $web->call('GET', '/puzzles');
        same(200, $status);
        check(in_array(['size' => 8, 'puzzles' => (int)$db->value("SELECT COUNT(*) FROM games WHERE type = 'Puzzle' AND size = 8")], $list['sizes'], true), 'puzzles per size');
        same([], $list['items'], 'no size: no list');
        $find = fn(array $body) => array_values(array_filter($body['items'], fn($p) => $p['code'] === $puzzle))[0] ?? null;
        $entry = $find($web->call('GET', '/puzzles?size=8')[1]);
        same(['code' => $puzzle, 'name' => 'Puzzle test', 'atoms' => 5, 'norm' => 12, 'difficulty' => 2, 'solvers' => 0, 'best' => null], $entry);
        same([], $app->call('GET', '/puzzles')[1]['sizes'], 'apps get no puzzles');
        same([], $app->call('GET', '/puzzles?size=8')[1]['items']);
        $webSync = fn() => array_column($web->call('GET', '/sync?pageSize=200')[1]['items'], 'code');
        check(!in_array($puzzle, $webSync(), true), 'the web library does not get puzzles nobody here played');
        $guesses = array_map(fn($c) => \BlackBox\Server\Game\Layout::cellName($c[0], $c[1]), [[1, 0], [6, 2], [3, 5], [0, 7], [7, 6]]);
        [$status, $saved] = $web->call('POST', "/games/$puzzle/scores", ['scoreId' => TestApp::guid(), 'outcome' => 'Solved', 'rays' => [1, 2],
            'guesses' => $guesses, 'gameTimeMs' => 40000, 'timeLimitSeconds' => null]);
        same(201, $status, json_encode($saved));
        $entry = $find($web->call('GET', '/puzzles?size=8')[1]);
        same([1, $saved['score']], [$entry['solvers'], $entry['best']], 'solved: one solver, and the best score');
        same(null, $find((new WebPlayer($base))->call('GET', '/puzzles?size=8')[1])['best'], 'a guest has no best');
        check(in_array($puzzle, $webSync(), true), 'a played puzzle comes into the library');
        $db->run('DELETE FROM games WHERE code IN (?, ?)', [$ten['code'], $puzzle]);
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
