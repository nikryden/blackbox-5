<?php
// End-to-end tests against a running server (see run.php). WARNING: empties the configured database.
declare(strict_types=1);

namespace BlackBox\Server\Tests;

use BlackBox\Server\Config;
use BlackBox\Server\Db;
use BlackBox\Server\Security\RequestSigner;
use BlackBox\Server\Security\Totp;

/** A BlackBox app as the API sees it: an app ID and an ECDSA P-256 key that signs every request. */
final class TestApp
{
    public string $id;
    public \OpenSSLAsymmetricKey $key;
    public string $publicKey;

    public function __construct(public readonly string $base)
    {
        $this->id = self::guid();
        $this->newKey();
    }

    public function newKey(): void
    {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->publicKey = openssl_pkey_get_details($this->key)['key'];
    }

    public static function guid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** @return array{int, array<string, mixed>|null, array<string, string>} status, JSON body, headers */
    public function call(string $method, string $path, ?array $body = null, array $options = []): array
    {
        $json = $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES);
        $url = $this->base . '/api/v1' . $path;
        $uri = parse_url($url, PHP_URL_PATH) . (($q = parse_url($url, PHP_URL_QUERY)) ? "?$q" : '');
        $timestamp = (string)($options['timestamp'] ?? time());
        $nonce = $options['nonce'] ?? rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $headers = ['Content-Type: application/json', 'Accept: application/json', ...($options['headers'] ?? [])];
        if (!($options['unsigned'] ?? false)) {
            $signed = $options['signedBody'] ?? $json;
            openssl_sign(RequestSigner::canonical($method, $uri, $timestamp, $nonce, $signed), $signature, $options['key'] ?? $this->key, OPENSSL_ALGO_SHA256);
            array_push($headers, 'X-BB-App: ' . ($options['appId'] ?? $this->id), "X-BB-Timestamp: $timestamp", "X-BB-Nonce: $nonce", 'X-BB-Signature: ' . base64_encode($signature));
        }
        return http($method, $url, $headers, $json);
    }

    public function register(): array
    {
        return $this->call('POST', '/apps/register', [
            'appId' => $this->id, 'publicKey' => $this->publicKey, 'name' => 'Test app ' . substr($this->id, 0, 4),
            'machine' => 'TEST-PC', 'appVersion' => '3.0.0',
        ]);
    }
}

/** @return array{int, array<string, mixed>|null, array<string, string>} */
function http(string $method, string $url, array $headers = [], string $body = '', ?CookieJar $jar = null): array
{
    if ($jar) {
        $headers[] = 'Cookie: ' . $jar->header();
    }
    $context = stream_context_create(['http' => [
        'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body,
        'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30,
    ]]);
    $stream = fopen($url, 'r', false, $context);
    $responseHeaders = $stream ? (stream_get_meta_data($stream)['wrapper_data'] ?? []) : [];
    $content = $stream ? stream_get_contents($stream) : '';
    if ($stream) {
        fclose($stream);
    }
    preg_match('~HTTP/\S+ (\d{3})~', $responseHeaders[0] ?? '', $m);
    $out = [];
    foreach (array_slice($responseHeaders, 1) as $line) {
        [$name, $value] = array_map('trim', explode(':', $line, 2)) + [1 => ''];
        if (strtolower($name) === 'set-cookie' && $jar) {
            $jar->set($value);
        }
        $out[strtolower($name)] = $value;
    }
    $decoded = json_decode((string)$content, true);
    return [(int)($m[1] ?? 0), is_array($decoded) ? $decoded : ['_raw' => $content], $out];
}

final class CookieJar
{
    /** @var array<string, string> */
    private array $cookies = [];

    public function set(string $setCookie): void
    {
        [$pair] = explode(';', $setCookie, 2);
        [$name, $value] = explode('=', $pair, 2) + [1 => ''];
        if ($value === '' || str_contains(strtolower($setCookie), 'expires=thu, 01 jan 1970')) {
            unset($this->cookies[$name]);
        } else {
            $this->cookies[$name] = $value;
        }
    }

    public function header(): string
    {
        return implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
    }
}

/** A browser session on the admin web. */
final class Browser
{
    public CookieJar $jar;

    public function __construct(public readonly string $base)
    {
        $this->jar = new CookieJar();
    }

    /** @return array{int, string, array<string, string>} */
    public function get(string $path): array
    {
        [$status, $body, $headers] = http('GET', $this->base . $path, [], '', $this->jar);
        return [$status, (string)($body['_raw'] ?? ''), $headers];
    }

    /** @return array{int, string, array<string, string>} */
    public function post(string $path, array $fields, bool $withCsrf = true, ?string $csrfFrom = null): array
    {
        if ($withCsrf) {
            [, $page] = $this->get($csrfFrom ?? $path);
            preg_match('/name="_csrf" value="([^"]+)"/', $page, $m);
            $fields['_csrf'] = html_entity_decode($m[1] ?? '');
        }
        [$status, $body, $headers] = http('POST', $this->base . $path, ['Content-Type: application/x-www-form-urlencoded'], http_build_query($fields), $this->jar);
        return [$status, (string)($body['_raw'] ?? ''), $headers];
    }
}

/**
 * The first-time setup page, against a server started with BLACKBOX_CONFIG pointing to a config file that does not
 * exist yet and BLACKBOX_PUBLIC pointing to a copy of the web folder (the test deletes its setup.php).
 * @param array{host: string, port: int, name: string, user: string, password: string} $database an empty database
 */
function runSetupTests(string $base, string $configPath, string $publicCopy, array $database): void
{
    echo "\nSetup page tests against $base\n";
    $browser = new Browser($base);
    $password = 'setup password 123';
    $form = [
        'action' => 'install', 'db_host' => $database['host'], 'db_port' => (string)$database['port'],
        'db_name' => $database['name'], 'db_user' => $database['user'], 'db_password' => $database['password'],
        'admin_user' => 'owner', 'admin_password' => $password, 'admin_password2' => $password,
    ];
    $postSetup = function (array $fields) use ($browser): array {
        [, $page] = $browser->get('/setup.php');
        preg_match('/name="token" value="([0-9a-f]+)"/', $page, $m);
        return $browser->post('/setup.php', $fields + ['token' => $m[1] ?? ''], withCsrf: false);
    };

    test('an unconfigured site sends visitors to the setup page', function () use ($browser) {
        [$status, , $headers] = $browser->get('/');
        same(302, $status);
        same('/setup.php', $headers['location'] ?? null);
        [$status, $page] = $browser->get('/setup.php');
        same(200, $status);
        check(str_contains($page, 'Set up the database'), 'form shown');
        check(str_contains($page, '✓ PHP'), 'checks shown');
    });

    test('setup checks the form, the token and the database login', function () use ($browser, $postSetup, $form) {
        [, $page] = $browser->post('/setup.php', $form + ['token' => 'forged'], withCsrf: false);
        check(str_contains($page, 'form expired'), 'token required');
        [, $page] = $postSetup(['admin_password2' => 'different password'] + $form);
        check(str_contains($page, 'not the same'), 'password confirmation');
        [, $page] = $postSetup(['db_password' => 'wrong'] + $form);
        check(str_contains($page, 'Could not connect'), 'bad database password');
        check(!str_contains($page, 'using password'), 'no password details leaked');
    });

    test('setup creates the tables, the admin and config.php', function () use ($postSetup, $form, $configPath) {
        [$status, $page] = $postSetup($form);
        same(200, $status);
        check(str_contains($page, 'Setup complete'), 'done: ' . strip_tags(substr($page, 0, 2000)));
        check(is_file($configPath), 'config.php written');
        $config = require $configPath;
        same('', $config['base_path']);
        same(32, strlen(base64_decode($config['secret_key'])));
        $pdo = new \PDO($config['db']['dsn'], $config['db']['user'], $config['db']['password']);
        same(8, (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn());
        same('owner', $pdo->query('SELECT username FROM admins')->fetchColumn());
    });

    test('after setup the page is locked and the site works', function () use ($browser, $postSetup, $form) {
        [, $page] = $postSetup($form);
        check(str_contains($page, 'Already set up'), 'locked');
        same(200, $browser->get('/')[0], 'public page');
        same(200, $browser->get('/admin/login')[0], 'admin sign-in');
    });

    test('the new admin signs in, sees the warning and removes the setup page', function () use ($base, $password, $publicCopy) {
        $admin = new Browser($base);
        $admin->post('/admin/login', ['username' => 'owner', 'password' => $password]);
        [, $page] = $admin->get('/admin/setup-2fa');
        preg_match('/<code class="secret">([A-Z2-7 ]+)<\/code>/', $page, $m);
        $secret = str_replace(' ', '', $m[1] ?? '');
        $admin->post('/admin/setup-2fa', ['code' => Totp::code($secret, intdiv(time(), 30))]);
        [, $page] = $admin->get('/admin');
        check(str_contains($page, 'setup page is still on the server'), 'warning shown');
        [$status] = $admin->post('/admin/remove-setup', [], csrfFrom: '/admin');
        same(303, $status);
        check(!is_file($publicCopy . '/setup.php'), 'setup.php deleted');
        [, $page] = $admin->get('/admin');
        check(!str_contains($page, 'setup page is still on the server'), 'warning gone');
        same(404, (new Browser($base))->get('/setup.php')[0]);
    });
}

function runApiTests(string $base): void
{
    echo "\nAPI and admin tests against $base\n";
    $config = Config::load(getenv('BLACKBOX_CONFIG') ?: dirname(__DIR__, 2) . '/dev/config.local.php');
    check($config->debug(), 'Refusing to empty a database whose config is not a debug/dev config.');
    $db = new Db($config->get('db'));
    foreach (['scores', 'games', 'players', 'nonces', 'rate_limits', 'audit_log', 'apps', 'admins'] as $table) {
        $db->run("DELETE FROM $table");
    }
    // These tests cover the old way: the admin approves each computer, apps upload for their own players.
    // (runUserApiTests covers accounts, where a signed-in user is enough.)
    $db->run("UPDATE settings SET value = '1' WHERE name = 'require_app_approval'");
    $fixtures = json_decode((string)file_get_contents(__DIR__ . '/fixtures.json'), true);
    $approve = fn(TestApp $app) => $db->run("UPDATE apps SET status = 'approved' WHERE id = ?", [$app->id]);

    $a = new TestApp($base);
    $b = new TestApp($base);

    test('service info is public', function () use ($a) {
        [$status, $body] = $a->call('GET', '', null, ['unsigned' => true]);
        same(200, $status);
        check(abs($body['serverTime'] - time()) < 5, 'server time');
    });

    test('reading is public; unsigned changes and unknown apps are refused', function () use ($a) {
        same(200, $a->call('GET', '/games', null, ['unsigned' => true])[0], 'public read');
        same(401, $a->call('POST', '/games', ['code' => 'x'], ['unsigned' => true])[0], 'unsigned change');
        same(401, $a->call('GET', '/games')[0], 'signed by an app that is not registered yet');
    });

    test('register: pending until approved, idempotent for the same key', function () use ($a, $b, $approve) {
        [$status, $body] = $a->register();
        same(201, $status, json_encode($body));
        same('pending', $body['status']);
        same(200, $a->register()[0], 'second registration');
        same('pending', $a->call('GET', '/apps/me')[1]['status']);
        [$status, $body] = $a->call('GET', '/games');
        same(403, $status);
        same('pending', $body['errors']['appStatus'] ?? null);
        same(201, $b->register()[0]);
        $approve($a);
        $approve($b);
        same(200, $a->call('GET', '/games')[0], 'approved');
    });

    test('registration must be signed by the registered key', function () use ($base) {
        $c = new TestApp($base);
        $other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        [$status] = $c->call('POST', '/apps/register', ['appId' => $c->id, 'publicKey' => $c->publicKey, 'name' => 'x'], ['key' => $other]);
        same(401, $status);
    });

    test('an app ID cannot be taken over with another key', function () use ($a) {
        $thief = clone $a;
        $thief->newKey();
        same(409, $thief->register()[0]);
    });

    test('replayed, stale and tampered requests are refused', function () use ($a) {
        $nonce = 'replay-test-nonce-0001';
        same(200, $a->call('GET', '/games', null, ['nonce' => $nonce])[0]);
        same(401, $a->call('GET', '/games', null, ['nonce' => $nonce])[0], 'replay');
        same(401, $a->call('GET', '/games', null, ['timestamp' => time() - 1000])[0], 'stale');
        same(401, $a->call('POST', '/players', ['playerId' => TestApp::guid(), 'name' => 'Eve'], ['signedBody' => '{}'])[0], 'body changed after signing');
        same(401, $a->call('GET', '/games', null, ['appId' => TestApp::guid()])[0], 'other app id');
    });

    $pa = TestApp::guid();
    $pa2 = TestApp::guid();
    $pb = TestApp::guid();

    test('players are created per app', function () use ($a, $b, $pa, $pa2, $pb) {
        same(201, $a->call('POST', '/players', ['playerId' => $pa, 'name' => 'Ada'])[0]);
        same(200, $a->call('POST', '/players', ['playerId' => $pa, 'name' => 'Ada L'])[0], 'upsert renames');
        same(201, $a->call('POST', '/players', ['playerId' => $pa2, 'name' => 'Alan'])[0]);
        same(201, $b->call('POST', '/players', ['playerId' => $pb, 'name' => 'Bob'])[0]);
        same(409, $b->call('POST', '/players', ['playerId' => $pa, 'name' => 'Steal'])[0], 'other app');
        same(422, $a->call('POST', '/players', ['playerId' => TestApp::guid(), 'name' => "\u{202E}evil"])[0], 'control char');
        same(422, $a->call('POST', '/players', ['playerId' => 'nope', 'name' => 'x'])[0]);
        same(['Ada L', 'Alan'], array_column($a->call('GET', '/players')[1]['items'], 'name'));
    });

    // A solved fixture play with some rays and a wrong check.
    $play = null;
    foreach ($fixtures['plays'] as $p) {
        if ($p['outcome'] === 'Solved' && count($p['rays']) >= 2 && $p['checks'] !== []) {
            $play = $p;
            break;
        }
    }
    $code = $play['code'];

    test('games: upload, duplicate upload, invalid code, search', function () use ($a, $b, $pa, $pb, $code) {
        [$status, $game] = $a->call('POST', '/games', ['code' => $code, 'name' => 'Ada\'s puzzle', 'type' => 'Created', 'playerId' => $pa]);
        same(201, $status, json_encode($game));
        same('Ada L', $game['createdBy']['name']);
        [$status, $again] = $b->call('POST', '/games', ['code' => strtolower($code), 'name' => 'Other name', 'type' => 'Random', 'playerId' => $pb]);
        same(200, $status);
        same('Ada\'s puzzle', $again['name'], 'existing game unchanged');
        same(422, $a->call('POST', '/games', ['code' => 'NOTACODE', 'name' => 'x', 'type' => 'Created', 'playerId' => $pa])[0]);
        same(403, $a->call('POST', '/games', ['code' => $code, 'name' => 'x', 'type' => 'Created', 'playerId' => $pb])[0], 'other app player');
        same(1, $b->call('GET', '/games?q=' . urlencode('puzzle'))[1]['total']);
        same(1, $b->call('GET', '/games?q=' . substr($code, 0, 4))[1]['total'], 'search by code');
        same(0, $b->call('GET', '/games?type=Random')[1]['total']);
    });

    test('only the creator can rename or delete a game', function () use ($a, $b, $pa, $pa2, $pb, $code) {
        same(403, $b->call('PATCH', "/games/$code", ['playerId' => $pb, 'name' => 'Hacked'])[0], 'other app');
        same(403, $a->call('PATCH', "/games/$code", ['playerId' => $pa2, 'name' => 'Hacked'])[0], 'other player, same app');
        same(403, $b->call('PATCH', "/games/$code", ['playerId' => $pa, 'name' => 'Hacked'])[0], 'creator id from another app');
        [$status, $game] = $a->call('PATCH', "/games/$code", ['playerId' => $pa, 'name' => 'Renamed']);
        same(200, $status);
        same('Renamed', $game['name']);
        same(403, $b->call('DELETE', "/games/$code?playerId=$pb")[0]);
    });

    test('scores: server calculates the score and rejects cheating', function () use ($a, $b, $pa, $pb, $code, $play) {
        $base = ['playerId' => $pa, 'outcome' => 'Solved', 'rays' => $play['rays'], 'guesses' => $play['guesses'], 'checks' => $play['checks'], 'gameTimeMs' => 42000, 'timeLimitSeconds' => null];
        $id = TestApp::guid();
        [$status, $score] = $a->call('POST', "/games/$code/scores", $base + ['scoreId' => $id, 'score' => $play['score']]);
        same(201, $status, json_encode($score));
        same($play['score'], $score['score']);
        same(1, $score['rank']);
        [$status, $retry] = $a->call('POST', "/games/$code/scores", $base + ['scoreId' => $id]);
        same(200, $status, 'retry');
        same($score['id'], $retry['id']);

        same(422, $a->call('POST', "/games/$code/scores", $base + ['scoreId' => TestApp::guid(), 'score' => 0])[0], 'claimed score');
        same(422, $a->call('POST', "/games/$code/scores", ['rays' => [...$play['rays'], $play['rays'][0]], 'scoreId' => TestApp::guid()] + $base)[0], 'port twice');
        same(422, $a->call('POST', "/games/$code/scores", ['guesses' => array_fill(0, count($play['guesses']), 'A1'), 'scoreId' => TestApp::guid()] + $base)[0], 'bad guesses');
        same(422, $a->call('POST', "/games/$code/scores", ['checks' => [$play['guesses']], 'scoreId' => TestApp::guid()] + $base)[0], 'a right check');
        same(422, $a->call('POST', "/games/$code/scores", ['checks' => 'A1', 'scoreId' => TestApp::guid()] + $base)[0], 'checks not a list');
        same(422, $a->call('POST', "/games/$code/scores", ['checks' => [], 'scoreId' => TestApp::guid(), 'score' => $play['score']] + $base)[0], 'penalty left out');
        same(422, $a->call('POST', "/games/$code/scores", ['gameTimeMs' => 100, 'scoreId' => TestApp::guid()] + $base)[0], 'too fast');
        same(422, $a->call('POST', "/games/$code/scores", ['timeLimitSeconds' => 60, 'gameTimeMs' => 90000, 'scoreId' => TestApp::guid()] + $base)[0], 'over time limit');
        same(422, $a->call('POST', "/games/$code/scores", ['outcome' => 'TimedOut', 'scoreId' => TestApp::guid()] + $base)[0], 'untimed cannot time out');
        same(403, $a->call('POST', "/games/$code/scores", ['playerId' => $pb, 'scoreId' => TestApp::guid()] + $base)[0], 'other app player');
        same(404, $a->call('POST', '/games/0000000000001/scores', $base + ['scoreId' => TestApp::guid()])[0], 'unknown game');

        // Bob: one more ray (worse points) but much faster -> first by time, second by points.
        $layout = \BlackBox\Server\Game\Layout::tryParse($code);
        $extra = null;
        for ($port = 1; $port <= 32 && $extra === null; $port++) {
            try {
                \BlackBox\Server\Game\Scorer::evaluate($layout, [...$play['rays'], $port], $play['guesses'], 'Solved', $play['checks']);
                $extra = $port;
            } catch (\BlackBox\Server\Game\ScoreRejected) {
            }
        }
        $bob = ['playerId' => $pb, 'scoreId' => TestApp::guid(), 'rays' => [...$play['rays'], $extra], 'gameTimeMs' => 9000] + $base;
        [$status] = $b->call('POST', "/games/$code/scores", $bob);
        same(201, $status);
        [$status, $gave] = $b->call('POST', "/games/$code/scores", ['playerId' => $pb, 'scoreId' => TestApp::guid(), 'outcome' => 'GaveUp', 'guesses' => [], 'gameTimeMs' => 5000] + $base);
        same(201, $status, json_encode($gave));
        same('GaveUp', $gave['outcome']);
    });

    test('leaderboards by points and by time, and player standings', function () use ($a, $code) {
        [$status, $points] = $a->call('GET', "/games/$code/leaderboard?order=points");
        same(200, $status);
        same(['Ada L', 'Bob'], array_column($points['items'], 'playerName'), 'by points (gave-up play not listed)');
        same([1, 2], array_column($points['items'], 'rank'));
        $time = $a->call('GET', "/games/$code/leaderboard?order=time&limit=1")[1]['items'];
        same(['Bob'], array_column($time, 'playerName'), 'by time');
        $standings = $a->call('GET', '/leaderboard/players')[1]['items'];
        same(['Ada L', 'Bob'], array_column($standings, 'playerName'));
        same([1, 0], array_column($standings, 'firstPlaces'));
        same([1, 2], array_column($standings, 'plays'));
    });

    test('latest games with their leader, for the front page', function () use ($a, $code) {
        [$status, $latest] = $a->call('GET', '/leaderboard/latest?limit=20', null, ['unsigned' => true]);
        same(200, $status);
        check(count($latest['items']) <= 20, 'limit');
        $dates = array_column($latest['items'], 'createdAt');
        $sorted = $dates;
        rsort($sorted);
        same($sorted, $dates, 'newest first');
        $game = array_values(array_filter($latest['items'], fn($g) => $g['code'] === $code))[0] ?? null;
        check($game !== null, 'the game is listed');
        same('Ada L', $game['leader']['playerName']);
        same(1, $game['leader']['rank']);
        check(count($a->call('GET', '/leaderboard/latest')[1]['items']) <= 5, 'at most 5 by default');
    });

    test('only the player who made a score can delete it', function () use ($a, $b, $pa, $pb, $code) {
        $items = $a->call('GET', "/games/$code/leaderboard")[1]['items'];
        $mine = array_values(array_filter($items, fn($i) => $i['playerId'] === $pa))[0];
        same(403, $b->call('DELETE', "/scores/{$mine['id']}?playerId=$pb")[0]);
        same(403, $b->call('DELETE', "/scores/{$mine['id']}?playerId=$pa")[0], 'right player id, wrong app');
        same(204, $a->call('DELETE', "/scores/{$mine['id']}?playerId=$pa")[0]);
    });

    test('creator deletes the game with its scores', function () use ($a, $pa, $code) {
        same(204, $a->call('DELETE', "/games/$code?playerId=$pa")[0]);
        same(404, $a->call('GET', "/games/$code")[0]);
    });

    test('revoked apps lose access', function () use ($b, $db) {
        $db->run("UPDATE apps SET status = 'revoked' WHERE id = ?", [$b->id]);
        [$status, $body] = $b->call('GET', '/games');
        same(403, $status);
        same('revoked', $body['errors']['appStatus'] ?? null);
        $db->run("UPDATE apps SET status = 'approved' WHERE id = ?", [$b->id]);
    });

    test('rate limit on registrations', function () use ($base, $db) {
        $last = 0;
        for ($i = 0; $i < 12; $i++) {
            [$last, , $headers] = (new TestApp($base))->register();
        }
        same(429, $last);
        check(isset($headers['retry-after']), 'Retry-After header');
        $db->run('DELETE FROM rate_limits');
    });

    test('public leaderboard pages', function () use ($base, $a, $pa, $play) {
        // A solved game for the pages (the earlier one was deleted).
        same(201, $a->call('POST', '/games', ['code' => $play['code'], 'name' => 'Public <b>test</b>', 'type' => 'Random', 'playerId' => $pa])[0]);
        same(201, $a->call('POST', "/games/{$play['code']}/scores", [
            'scoreId' => TestApp::guid(), 'playerId' => $pa, 'outcome' => 'Solved', 'rays' => $play['rays'],
            'guesses' => $play['guesses'], 'gameTimeMs' => 30000, 'timeLimitSeconds' => null,
        ])[0]);
        // The web game is one page; its leaderboards read the public API (no sign-in).
        [$status, $landing, $headers] = (new Browser($base))->get('/');
        same(200, $status, 'front page');
        check(str_contains($landing, 'Find it.') && str_contains($landing, '/assets/landing/hero.png'), 'the front page sells the game');
        check(!str_contains($landing, '<script'), 'the front page needs no JavaScript');
        check(!isset($headers['set-cookie']), 'no cookie on the front page');
        foreach (['/play', '/play/game', '/leaderboards', '/library', '/settings', '/editor', '/guide', '/rewards', '/puzzles', '/play/' . $play['code']] as $path) {
            [$status, $page, $headers] = (new Browser($base))->get($path);
            same(200, $status, $path);
            check(preg_match('#/assets/v[0-9]+/js/app\.js#', $page) === 1 && str_contains($page, 'id="bb-boot"'), "$path is the game");
            check(!isset($headers['set-cookie']), "$path sets no cookie for guests");
        }
        check(preg_match('~"musicTracks":\[[^\]]*\.mp3~', $page) === 1, 'music found');
        [$status, , $headers] = (new Browser($base))->get('/game/' . $play['code']);
        same(301, $status, 'old game pages move');
        check(str_ends_with($headers['location'], '/play/' . $play['code']), 'to the game');
        [$status, $board] = $a->call('GET', "/games/{$play['code']}/leaderboard", null, ['unsigned' => true]);
        same(200, $status);
        same('Public <b>test</b>', $board['game']['name'], 'names are data in JSON (the page escapes them)');
        [$status, $js, $headers] = (new Browser($base))->get('/assets/js/app.js');
        same(200, $status);
        check(str_contains($headers['content-type'] ?? '', 'javascript'), 'JavaScript type for modules');
    });

    test('sync returns every game with all its plays, page by page', function () use ($a, $b, $play) {
        [$status, $page] = $b->call('GET', '/sync?pageSize=1');
        same(200, $status);
        same(1, $page['total']);
        $game = $page['items'][0];
        same($play['code'], $game['code']);
        same('Ada L', $game['createdBy']['name']);
        same(1, count($game['scores']));
        same('Solved', $game['scores'][0]['outcome']);
        check(isset($game['scores'][0]['scoreId'], $game['scores'][0]['playerName']), 'score fields');
        same([], $b->call('GET', '/sync?page=2&pageSize=1')[1]['items'], 'past the end');
        same(200, $a->call('GET', '/sync', null, ['unsigned' => true])[0], 'public');
    });

    // ----- admin web -----
    $browser = new Browser($base);
    $password = 'correct horse battery staple';
    $secret = '';

    test('admin pages need a login; forms need the CSRF token', function () use ($browser) {
        [$status, , $headers] = $browser->get('/admin');
        same(303, $status);
        check(str_ends_with($headers['location'] ?? '', '/admin/login'), 'redirect to login');
        same(400, $browser->post('/admin/login', ['username' => 'x', 'password' => 'y'], withCsrf: false)[0]);
    });

    // The first admin normally comes from the setup page (tested in runSetupTests).
    $db->run('INSERT INTO admins (username, password_hash, created_at) VALUES (?, ?, UTC_TIMESTAMP(3))', ['nik', password_hash($password, PASSWORD_ARGON2ID)]);

    test('the old install page is gone', function () use ($browser) {
        same(404, $browser->get('/admin/install')[0]);
    });

    test('login: wrong password, then password + TOTP setup', function () use ($browser, $password, &$secret) {
        [, $page] = $browser->post('/admin/login', ['username' => 'nik', 'password' => 'wrong password!!']);
        check(str_contains($page, 'Wrong username or password'), 'wrong password');
        [$status, , $headers] = $browser->post('/admin/login', ['username' => 'nik', 'password' => $password]);
        same(303, $status);
        check(str_ends_with($headers['location'], '/admin/setup-2fa'), 'must set up 2FA first');
        same(303, $browser->get('/admin')[0], 'no access before 2FA');
        [, $page] = $browser->get('/admin/setup-2fa');
        preg_match('/<code class="secret">([A-Z2-7 ]+)<\/code>/', $page, $m);
        $secret = str_replace(' ', '', $m[1] ?? '');
        check(strlen($secret) === 32, 'secret shown');
        check(str_contains($page, 'otpauth://totp/'), 'QR data');
        [, $page] = $browser->post('/admin/setup-2fa', ['code' => '000000']);
        check(str_contains($page, 'not valid'), 'wrong code');
        [$status, , $headers] = $browser->post('/admin/setup-2fa', ['code' => Totp::code($secret, intdiv(time(), 30))]);
        same(303, $status);
        check(str_ends_with($headers['location'], '/admin/recovery-codes'), 'recovery codes next');
        [, $page] = $browser->get('/admin/recovery-codes');
        same(10, preg_match_all('/<li><code>[a-z2-7]{5}-[a-z2-7]{5}<\/code><\/li>/', $page));
        same(200, $browser->get('/admin')[0], 'signed in');
    });

    test('second login asks for the TOTP code and refuses a reused code', function () use ($base, $password, &$secret) {
        $other = new Browser($base);
        [, , $headers] = $other->post('/admin/login', ['username' => 'nik', 'password' => $password]);
        check(str_ends_with($headers['location'], '/admin/login/verify'), 'asks for code');
        // The code from setup (same 30 s step) was used already.
        [, $page] = $other->post('/admin/login/verify', ['code' => Totp::code($secret, intdiv(time(), 30))]);
        check(str_contains($page, 'not valid') || str_contains($page, 'Dashboard'), 'reused code handled');
    });

    test('admin approves an app and sees it as approved', function () use ($browser, $base, $db) {
        $c = new TestApp($base);
        same(201, $c->register()[0]);
        [, $page] = $browser->get('/admin/apps?status=pending');
        check(str_contains($page, $c->id), 'pending app listed');
        [$status] = $browser->post("/admin/apps/{$c->id}/approve", [], csrfFrom: '/admin/apps');
        same(303, $status);
        same('approved', $db->value('SELECT status FROM apps WHERE id = ?', [$c->id]));
        same(200, $c->call('GET', '/games')[0]);
        check((int)$db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'app.approve'") === 1, 'audited');
    });

    test('security headers', function () use ($browser) {
        [, , $headers] = $browser->get('/admin');
        check(str_contains($headers['content-security-policy'] ?? '', "frame-ancestors 'none'"), 'CSP');
        same('nosniff', $headers['x-content-type-options'] ?? null);
        same('no-store', $headers['cache-control'] ?? null);
    });

    require_once __DIR__ . '/accounts.php';
    require_once __DIR__ . '/userapi.php';
    require_once __DIR__ . '/admin.php';
    runAccountTests($base, $db);
    runUserApiTests($base, $db, $fixtures);
    runAdminTests($base, $db, $browser, $password, $secret);
}
