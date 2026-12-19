<?php
// BlackBox server tests (no framework needed).
//   php server/private/tests/run.php                         unit tests
//   php server/private/tests/run.php http://127.0.0.1:8088/blackbox   + API tests against a running server
// The API tests approve their test app directly in the database (config from BLACKBOX_CONFIG or dev/config.local.php).
declare(strict_types=1);

namespace BlackBox\Server\Tests;

use BlackBox\Server\Config;
use BlackBox\Server\Db;
use BlackBox\Server\Game\Achievements;
use BlackBox\Server\Game\BigNat;
use BlackBox\Server\Game\Layout;
use BlackBox\Server\Game\RayTracer;
use BlackBox\Server\Game\Scorer;
use BlackBox\Server\Game\ScoreRejected;
use BlackBox\Server\Game\U64;
use BlackBox\Server\Security\Crypto;
use BlackBox\Server\Security\RequestSigner;
use BlackBox\Server\Security\Totp;
use BlackBox\Server\Security\TwoFactor;
use BlackBox\Server\Security\Validate;
use BlackBox\Server\Mail\Mailer;
use BlackBox\Server\Setup\Migrator;

error_reporting(E_ALL);
set_error_handler(static function (int $no, string $msg, string $file, int $line): never {
    throw new \ErrorException($msg, 0, $no, $file, $line);
});

spl_autoload_register(static function (string $class): void {
    $prefix = 'BlackBox\\Server\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
require_once dirname(__DIR__) . '/src/functions.php';

$passed = 0;
$failed = 0;
function test(string $name, callable $body): void
{
    global $passed, $failed;
    try {
        $body();
        $passed++;
        echo "  ok    $name\n";
    } catch (\Throwable $e) {
        $failed++;
        echo "  FAIL  $name\n        " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}
function check(bool $condition, string $message = 'Assertion failed'): void
{
    if (!$condition) {
        throw new \RuntimeException($message);
    }
}
function same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new \RuntimeException(($what ? "$what: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

echo "Unit tests (PHP " . PHP_VERSION . ")\n";
$fixtures = json_decode((string)file_get_contents(__DIR__ . '/fixtures.json'), true, 512, JSON_THROW_ON_ERROR);

test('U64 multiplicative inverses', function () {
    foreach (['9E3779B97F4A7C15', 'BF58476D1CE4E5B9', '0000000000000001', 'FFFFFFFFFFFFFFFF'] as $hex) {
        same('0000000000000001', U64::toHex(U64::mul(U64::fromHex($hex), U64::modInverse(U64::fromHex($hex)))), $hex);
    }
});

test('U64 rotate and shift', function () {
    $v = U64::fromHex('8000000000000001');
    same('0000000000000003', U64::toHex(U64::rotl($v, 1)));
    same('c000000000000000', U64::toHex(U64::rotr($v, 1)));
    same('0000000400000000', U64::toHex(U64::shl([0, 1], 34)));
    same(U64::toHex($v), U64::toHex(U64::rotr(U64::rotl($v, 29), 29)));
});

test('game codes decode to the same atoms as the C# app (300 layouts)', function () use ($fixtures) {
    foreach ($fixtures['layouts'] as $f) {
        $layout = Layout::tryParse($f['code']) ?? throw new \RuntimeException("Could not parse {$f['code']}");
        $atoms = array_map(fn($c) => Layout::cellName(...$c), $layout->atoms());
        same($f['atoms'], $atoms, $f['code']);
        same($f['code'], $layout->code(), 'round trip');
    }
});

test('codes are read leniently and invalid codes rejected', function () use ($fixtures) {
    $code = $fixtures['layouts'][0]['code'];
    $display = substr($code, 0, 4) . '-' . substr($code, 4, 4) . '-' . substr($code, 8);
    same($code, Layout::tryParse(strtolower($display))?->code());
    same(null, Layout::tryParse('ABC'));
    same(null, Layout::tryParse('ZZZZZZZZZZZZZ')); // first digit > 15
    same(null, Layout::tryParse('0000000000000') !== null && Layout::tryParse('0000000000000')->count() === 0 ? 'empty' : null);
    same(null, Layout::tryParse('UUUUUUUUUUUUU')); // U is not in Crockford base32
});

test('ray tracing matches the C# app (300 layouts x 32 ports)', function () use ($fixtures) {
    foreach ($fixtures['layouts'] as $f) {
        $layout = Layout::tryParse($f['code']);
        foreach ($f['rays'] as $ray) {
            $result = RayTracer::trace($layout, $ray['port']);
            same($ray['outcome'], $result['outcome'], "{$f['code']} port {$ray['port']}");
            same($ray['exit'], $result['exit'], "{$f['code']} port {$ray['port']} exit");
        }
    }
});

test('BigNat arithmetic', function () {
    $big = BigNat::of(1);
    for ($i = 0; $i < 30; $i++) {
        $big = $big->mulSmall(1000);
    }
    same('1' . str_repeat('000', 30), (string)$big);
    same(299, $big->bitLength(), '10^90 needs 299 bits');
    same(0, BigNat::of(0)->bitLength());
    same(1, BigNat::of(1)->bitLength());
    [$q, $r] = $big->addSmall(7)->divSmall(1000);
    same(7, $r);
    same('1' . str_repeat('000', 29), (string)$q);
    same(1, $big->compare($q));
    same(-1, $q->compare($big));
    check($big->sub($big)->isZero());
    same(str_repeat('9', 21), (string)BigNat::of(1_000_000_000)->mulSmall(1_000_000)->mulSmall(1_000_000)->sub(BigNat::of(1)));
    same('16777216', (string)BigNat::of(16777215)->add(BigNat::of(1)), 'carry into a new limb');
    same('68', (string)Layout::choose(68, 1));
    same('4595146920', (string)Layout::choose(225, 5));
    same('17310309456440', (string)Layout::choose(100, 10));
    same('0', (string)Layout::choose(5, 6));
});

$sizeFixtures = json_decode((string)file_get_contents(__DIR__ . '/fixtures-sizes.json'), true, 512, JSON_THROW_ON_ERROR);

test('sized game codes match the web game (fixtures-sizes.json)', function () use ($sizeFixtures) {
    check(count($sizeFixtures['layouts']) >= 40, 'fixtures loaded');
    foreach ($sizeFixtures['layouts'] as $f) {
        $layout = Layout::tryParse($f['code']) ?? throw new \RuntimeException("Could not parse {$f['code']}");
        same($f['size'], $layout->size(), "{$f['code']} size");
        same($f['size'], Layout::sizeOfCode($f['code']), "{$f['code']} sizeOfCode");
        same($f['atoms'], array_map(fn($c) => Layout::cellName(...$c), $layout->atoms()), $f['code']);
        same($f['code'], $layout->code(), 'round trip');
        $cells = array_map(fn($name) => Layout::parseCell($name, $f['size']), $f['atoms']);
        same($f['code'], Layout::fromCells($cells, $f['size'])->code(), "{$f['code']} from its cells");
    }
});

test('sized rays match the web game (fixtures-sizes.json)', function () use ($sizeFixtures) {
    foreach ($sizeFixtures['layouts'] as $f) {
        $layout = Layout::tryParse($f['code']);
        $rays = [];
        for ($port = 1; $port <= 4 * $f['size']; $port++) {
            $ray = RayTracer::trace($layout, $port);
            $rays[] = match ($ray['outcome']) {
                RayTracer::HIT => 'H',
                RayTracer::REFLECTION => 'R',
                default => 'D' . $ray['exit'],
            };
        }
        same($f['rays'], implode(' ', $rays), $f['code']);
    }
});

test('sized codes: display form, lenient reading, invalid codes rejected', function () use ($sizeFixtures) {
    $code = $sizeFixtures['layouts'][0]['code'];
    $display = \BlackBox\Server\displayCode($code);
    same(substr($code, 0, 2) . '-' . substr($code, 2, 4) . '-', substr($display, 0, 8), 'grouped like layout.js');
    same($code, Layout::tryParse(strtolower($display))?->code());
    $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    foreach ($sizeFixtures['layouts'] as $f) {
        // Any single changed character is caught.
        for ($i = 0; $i < strlen($f['code']); $i++) {
            $bad = $f['code'];
            $bad[$i] = $alphabet[(strpos($alphabet, $bad[$i]) + 1 + $i % 30) % 32];
            same(null, Layout::tryParse($bad), "$bad (character $i of {$f['code']} changed)");
        }
        same(null, Layout::tryParse($f['code'] . '0'), 'too long');
        same(null, Layout::tryParse(substr($f['code'], 0, -1)), 'too short');
    }
    same(null, Layout::tryParse('81' . str_repeat('0', 12)), '8x8 never has a sized code');
    same(null, Layout::tryParse('6' . 'Z' . str_repeat('0', 12)), 'too many atoms for 6x6');
    same(null, Layout::tryParse('G1' . str_repeat('0', 12)), 'size 16');
    same(15, Layout::sizeOfCode('FK0000000000000000'));
    same(8, Layout::sizeOfCode('0000000000000'));
    same(null, Layout::sizeOfCode('5K000000000000'));
    same(20, Layout::maxAtoms(15));
    same(12, Layout::maxAtoms(8));
    same(7, Layout::maxAtoms(6));
    // The longest code: 15x15 with 20 atoms.
    $cells = [];
    for ($i = 0; $i < 20; $i++) {
        $cells[] = [$i % 15, 14 - intdiv($i, 15)];
    }
    $long = Layout::fromCells($cells, 15);
    same(Layout::MAX_CODE_LENGTH, strlen($long->code()));
    same($long->code(), Layout::tryParse($long->code())?->code());
});

test('scoring on other board sizes', function () {
    $layout = Layout::fromCells([[0, 0], [9, 9]], 10); // A1, J10
    same('A1 J10', implode(' ', array_map(fn($c) => Layout::cellName(...$c), $layout->atoms())));
    same(RayTracer::HIT, RayTracer::trace($layout, 40)['outcome'], 'port 40 (top, leftmost) hits A1');
    same(2 + 5, Scorer::evaluate($layout, [1, 40], ['A1', 'J10'], 'Solved', [['A1', 'B2']])['score']);
    same(5, Scorer::evaluate($layout, [], ['J10'], 'GaveUp')['score']);
    foreach ([
        'port 41' => fn() => Scorer::evaluate($layout, [41], [], 'GaveUp'),
        'cell K1' => fn() => Scorer::evaluate($layout, [], ['K1'], 'GaveUp'),
        'cell A11' => fn() => Scorer::evaluate($layout, [], ['A11'], 'GaveUp'),
    ] as $name => $call) {
        try {
            $call();
            throw new \RuntimeException("Accepted: $name");
        } catch (ScoreRejected) {
        }
    }
    same([14, 14], Layout::parseCell('O15', 15));
    same(null, Layout::parseCell('O15', 14));
    same(null, Layout::parseCell('A01', 15));
});

test('scores match the C# app (300 plays)', function () use ($fixtures) {
    $withChecks = 0;
    foreach ($fixtures['plays'] as $p) {
        $withChecks += $p['checks'] !== [] ? 1 : 0;
        $result = Scorer::evaluate(Layout::tryParse($p['code']), $p['rays'], $p['guesses'], $p['outcome'], $p['checks']);
        same($p['score'], $result['score'], "{$p['code']} score");
        same($p['outcome'], $result['outcome'], "{$p['code']} outcome");
    }
    check($withChecks > 50, 'many fixture plays have wrong checks');
});

test('scoring: 1 point per ray, 5 per wrong atom at a check, 5 per atom not found when unsolved', function () {
    $layout = Layout::fromCells([[0, 0], [7, 7]]); // A1, H8
    // Port 1 enters at A1's row: a hit (1 point, whatever the ray does).
    same(1, Scorer::evaluate($layout, [1], ['A1', 'H8'], 'Solved')['score']);
    // Two wrong checks: one wrong atom (5), then two (10).
    same(1 + 5 + 10, Scorer::evaluate($layout, [1], ['A1', 'H8'], 'Solved', [['A1', 'B2'], ['C3', 'D4']])['score']);
    // Given up with one atom found: 5 for the one not found.
    same(5 + 5, Scorer::evaluate($layout, [], ['A1'], 'GaveUp', [['A1', 'B2']])['score']);
});

test('impossible plays are rejected', function () use ($fixtures) {
    $solved = null;
    foreach ($fixtures['plays'] as $p) {
        if ($p['outcome'] === 'Solved' && count($p['rays']) > 0) {
            $solved = $p;
            break;
        }
    }
    check($solved !== null, 'fixture with a solved play');
    $layout = Layout::tryParse($solved['code']);
    $rejects = [
        'same port twice' => fn() => Scorer::evaluate($layout, [...$solved['rays'], $solved['rays'][0]], $solved['guesses'], 'Solved'),
        'claims solved with wrong guess' => fn() => Scorer::evaluate($layout, $solved['rays'], ['A1', 'B1', 'C1', 'D1', 'E1', 'F1', 'G1', 'H1', 'A2', 'B2', 'C2', 'D2'], 'Solved'),
        'too few guesses for a check' => fn() => Scorer::evaluate($layout, $solved['rays'], [], 'Solved'),
        'cell outside board' => fn() => Scorer::evaluate($layout, [], ['Z9'], 'GaveUp'),
        'port 33' => fn() => Scorer::evaluate($layout, [33], [], 'GaveUp'),
        'unknown outcome' => fn() => Scorer::evaluate($layout, [], [], 'Won'),
        'a right check that did not end the game' => fn() => Scorer::evaluate($layout, $solved['rays'], $solved['guesses'], 'Solved', [$solved['guesses']]),
        'a check with too few guesses' => fn() => Scorer::evaluate($layout, $solved['rays'], $solved['guesses'], 'Solved', [[]]),
        'a check outside the board' => fn() => Scorer::evaluate($layout, [], [], 'GaveUp', [array_fill(0, $layout->count(), 'Z9')]),
    ];
    foreach ($rejects as $name => $call) {
        try {
            $call();
            throw new \RuntimeException("Accepted: $name");
        } catch (ScoreRejected) {
        }
    }
});

test('TOTP matches RFC 6238 test vectors', function () {
    $secret = Totp::base32Encode('12345678901234567890');
    same('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
    same('287082', Totp::code($secret, intdiv(59, 30)));
    same('081804', Totp::code($secret, intdiv(1111111109, 30)));
    same('005924', Totp::code($secret, intdiv(1234567890, 30))); // RFC: 89005924 (8 digits)
    same(intdiv(59, 30), Totp::verify($secret, '287082', 0, 59));
    same(null, Totp::verify($secret, '287082', intdiv(59, 30), 59), 'reuse of a step');
    same(null, Totp::verify($secret, '000000', 0, 59));
    same('12345678901234567890', Totp::base32Decode($secret));
});

test('crypto round trip and tamper detection', function () {
    $crypto = new Crypto(random_bytes(32));
    $sealed = $crypto->encrypt('JBSWY3DPEHPK3PXP');
    same('JBSWY3DPEHPK3PXP', $crypto->decrypt($sealed));
    $raw = base64_decode(substr($sealed, 3));
    $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
    try {
        $crypto->decrypt('v1:' . base64_encode($raw));
        throw new \LogicException('tampered secret accepted');
    } catch (\RuntimeException $e) {
        check(!($e instanceof \LogicException), $e->getMessage());
    }
});

test('request signatures (ECDSA P-256)', function () {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $pem = openssl_pkey_get_details($key)['key'];
    $normalized = RequestSigner::normalizePublicKey($pem);
    check($normalized !== null, 'EC key accepted');
    $der = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $pem));
    same($normalized, RequestSigner::normalizePublicKey(base64_encode($der)), 'base64 DER form');
    $canonical = RequestSigner::canonical('POST', '/blackbox/api/v1/games', '1700000000', 'abcdefghijklmnop', '{"a":1}');
    openssl_sign($canonical, $signature, $key, OPENSSL_ALGO_SHA256);
    check(RequestSigner::verify($normalized, $canonical, base64_encode($signature)), 'valid signature');
    check(!RequestSigner::verify($normalized, $canonical . 'x', base64_encode($signature)), 'changed body');
    $rsa = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    same(null, RequestSigner::normalizePublicKey(openssl_pkey_get_details($rsa)['key']), 'RSA keys are refused');
});

test('input validation', function () {
    same('ada lovelace', Validate::name("  ada \t lovelace ", 40));
    same(false, Validate::name('', 40));
    same(false, Validate::name(str_repeat('x', 41), 40));
    same(false, Validate::name("bad\u{200B}name", 40), 'zero-width space');
    same(false, Validate::name("bell\x07", 40));
    same('Åsa Öberg', Validate::name('Åsa Öberg', 40));
    check(Validate::isGuid('0f8fad5b-d9cb-469f-a165-70867728950e'));
    check(!Validate::isGuid("0f8fad5b-d9cb-469f-a165-70867728950e' OR 1=1"));
    same('2026-01-02 03:04:05.000', Validate::dateTime('2026-01-02T04:04:05+01:00'));
});

test('recovery codes', function () {
    $codes = TwoFactor::newRecoveryCodes();
    same(10, count($codes));
    same(10, count(array_unique($codes)));
    check((bool)preg_match('/^[a-z2-7]{5}-[a-z2-7]{5}$/', $codes[0]), 'format');
    same(TwoFactor::hashRecovery('ABCDE-fghij'), TwoFactor::hashRecovery(' abcde fghij '), 'case, dash and spaces ignored');
    same(2, TwoFactor::codesLeft(['recovery_codes' => '["a","b"]']));
});

test('e-mail messages', function () {
    same('Hello', Mailer::encodeHeader('Hello'));
    same('=?UTF-8?B?' . base64_encode('Välkommen') . '?=', Mailer::encodeHeader('Välkommen'));
    same('a Bcc: x', Mailer::encodeHeader("a
Bcc: x"), 'no header injection');
    $mailer = new Mailer(['transport' => 'log', 'from' => 'no-reply@example.com', 'from_name' => 'BlackBox']);
    check($mailer->isConfigured());
    [$headers, $body] = $mailer->compose('ada@example.com', 'Confirm', "Line 1
Line 2", '<p>Hi</p>');
    check(in_array('From: BlackBox <no-reply@example.com>', $headers, true), 'from header');
    check(str_contains($body, "Line 1
Line 2"), 'CRLF line endings');
    check(str_contains($body, 'text/html'), 'html part');
    check(!(new Mailer(['transport' => 'smtp', 'from' => 'no-reply@example.com']))->isConfigured(), 'smtp needs a host');
});

test('rewards: longest run of days, and every badge is described', function () {
    same(0, Achievements::longestStreak([]));
    same(1, Achievements::longestStreak(['2026-01-05']));
    same(3, Achievements::longestStreak(['2026-01-01', '2026-01-03', '2026-01-04', '2026-01-05', '2026-01-07']));
    same(2, Achievements::longestStreak(['2026-02-28', '2026-03-01']), 'across a month end');
    foreach (Achievements::ALL as $id => [$group, $title, $description, $goal]) {
        check((bool)preg_match('/^[a-z0-9-]{1,32}$/', $id), "$id fits player_achievements.achievement");
        check(in_array($group, ['First steps', 'Skill', 'Persistence', 'Competition', 'Creator'], true), "$id group");
        check($title !== '' && str_ends_with($description, '.'), "$id texts");
        check($goal === null || $goal > 0, "$id goal");
    }
});

test('migration files split into statements and are numbered', function () {
    same(['CREATE TABLE a (x INT)', "INSERT INTO a VALUES (1)"], Migrator::statements("-- c
CREATE TABLE a (x INT);
  -- d
INSERT INTO a VALUES (1);
"));
    $dir = dirname(__DIR__) . '/sql';
    $files = glob($dir . '/migrations/*.sql');
    check($files !== [], 'migrations exist');
    foreach ($files as $i => $file) {
        check((bool)preg_match('/^\d{3}_[a-z0-9_]+\.sql$/', basename($file)), basename($file) . ' is named NNN_name.sql');
        $version = (int)substr(basename($file), 0, 3);
        same($i + 2, $version, 'migrations are numbered from 002 without gaps');
        check(str_contains((string)file_get_contents($file), "INSERT INTO schema_version (version, applied_at) VALUES ($version,"), basename($file) . ' records its version');
    }
});

if (isset($argv[1]) && $argv[1] !== '-') {
    require_once __DIR__ . '/api.php';
    runApiTests(rtrim($argv[1], '/'));
}
// Setup page: php run.php - <setup server url> <config path> <public copy> <db host> <db port> <db name> <db user> <db password>
if (isset($argv[2])) {
    require_once __DIR__ . '/api.php';
    runSetupTests(rtrim($argv[2], '/'), $argv[3], $argv[4], [
        'host' => $argv[5], 'port' => (int)$argv[6], 'name' => $argv[7], 'user' => $argv[8], 'password' => $argv[9],
    ]);
}

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
