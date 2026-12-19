<?php
declare(strict_types=1);

namespace BlackBox\Server\Api;

use BlackBox\Server\Account\Users;
use BlackBox\Server\Account\WebAuth;
use BlackBox\Server\Db;
use BlackBox\Server\Game\Achievements;
use BlackBox\Server\Game\Layout;
use BlackBox\Server\Game\Scorer;
use BlackBox\Server\Game\ScoreRejected;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Security\Audit;
use BlackBox\Server\Security\RateLimiter;
use BlackBox\Server\Security\Crypto;
use BlackBox\Server\Security\RequestSigner;
use BlackBox\Server\Security\TwoFactor;
use BlackBox\Server\Security\Validate;
use BlackBox\Server\Settings;
use function BlackBox\Server\displayCode;
use function BlackBox\Server\iso;
use function BlackBox\Server\now;

/**
 * The REST API under /api/v1. See server/openapi.yaml.
 * Reading (games, leaderboards, standings, sync) is public. Changes need a signed-in user: from the desktop
 * app (signed request + device token) or from the game web (session + CSRF header).
 */
final class Api
{
    private const VERSION = '1.1';

    public function __construct(
        private readonly Db $db,
        private readonly ApiAuth $auth,
        private readonly RateLimiter $limits,
        private readonly Audit $audit,
        private readonly Settings $settings,
        private readonly Users $users,
        private readonly WebAuth $web,
        private readonly TwoFactor $twoFactor,
        private readonly string $siteUrl,
    ) {
    }

    public function routes(Router $r): void
    {
        $p = '/api/v1';
        $r->get($p, fn(Request $q) => $this->info());
        $r->post("$p/apps/register", fn(Request $q) => $this->register($q));
        $r->get("$p/apps/me", fn(Request $q) => $this->me($q));

        $r->get("$p/players", fn(Request $q) => $this->listPlayers($q));
        $r->post("$p/players", fn(Request $q) => $this->savePlayer($q));
        $r->patch("$p/players/{id}", fn(Request $q, array $a) => $this->renamePlayer($q, $a['id']));

        $r->get("$p/games", fn(Request $q) => $this->listGames($q));
        $r->post("$p/games", fn(Request $q) => $this->createGame($q));
        $r->get("$p/games/{code}", fn(Request $q, array $a) => $this->getGame($q, $a['code']));
        $r->patch("$p/games/{code}", fn(Request $q, array $a) => $this->renameGame($q, $a['code']));
        $r->delete("$p/games/{code}", fn(Request $q, array $a) => $this->deleteGame($q, $a['code']));
        $r->post("$p/games/{code}/scores", fn(Request $q, array $a) => $this->addScore($q, $a['code']));
        $r->get("$p/games/{code}/leaderboard", fn(Request $q, array $a) => $this->leaderboard($q, $a['code']));
        $r->delete("$p/scores/{id}", fn(Request $q, array $a) => $this->deleteScore($q, $a['id']));
        $r->get("$p/leaderboard/players", fn(Request $q) => $this->standings($q));
        $r->get("$p/leaderboard/latest", fn(Request $q) => $this->latestLeaders($q));
        $r->get("$p/puzzles", fn(Request $q) => $this->puzzles($q));
        $r->get("$p/players/{id}/achievements", fn(Request $q, array $a) => $this->playerAchievements($q, $a['id']));
        $r->get("$p/achievements", fn(Request $q) => $this->myAchievements($q));
        $r->get("$p/achievements/catalog", fn(Request $q) => $this->achievementCatalog($q));
        $r->post("$p/achievements/seen", fn(Request $q) => $this->seenAchievements($q));
        $r->post("$p/achievements/guide", fn(Request $q) => $this->guideDone($q));
        $r->get("$p/sync", fn(Request $q) => $this->sync($q));

        $r->post("$p/auth/login", fn(Request $q) => $this->login($q));
        $r->post("$p/auth/logout", fn(Request $q) => $this->logout($q));
        $r->get("$p/auth/me", fn(Request $q) => $this->authMe($q));
    }

    // ----- service and apps -----

    private function info(): Response
    {
        $accounts = $this->settings->accountsAvailable();
        return Response::json([
            'service' => 'BlackBox',
            'apiVersion' => self::VERSION,
            'serverTime' => time(),
            'accounts' => $accounts,
            'appApprovalRequired' => $this->auth->approvalRequired(),
            'registrationOpen' => $accounts && $this->settings->bool(Settings::REGISTRATION_OPEN),
            'webUrl' => $this->siteUrl,
            'registerUrl' => $this->siteUrl . '/register',
            'accountUrl' => $this->siteUrl . '/account',
            'forgotUrl' => $this->siteUrl . '/forgot',
        ]);
    }

    /** Registers an app (or reports the status of an already registered one). Signed with the key being registered. */
    private function register(Request $request): Response
    {
        $this->limits->enforce('register:ip:' . $request->ip, 10, 3600);
        $data = $request->json();

        $errors = [];
        $appId = Validate::guid($data['appId'] ?? null);
        if ($appId === null) {
            $errors['appId'] = 'A GUID is required.';
        }
        $pem = is_string($data['publicKey'] ?? null) ? RequestSigner::normalizePublicKey($data['publicKey']) : null;
        if ($pem === null) {
            $errors['publicKey'] = 'An ECDSA P-256 public key (SubjectPublicKeyInfo, PEM or base64) is required.';
        }
        $name = Validate::name($data['name'] ?? null, 80);
        if ($name === false) {
            $errors['name'] = 'A name of 1-80 characters is required.';
        }
        if ($errors !== []) {
            throw HttpError::validation($errors);
        }
        if (Validate::guid($request->header('X-BB-App')) !== $appId) {
            throw new HttpError(401, 'Unauthorized', 'X-BB-App must match appId.');
        }

        // Proof of possession: the request must be signed with the key that is being registered.
        $this->auth->checkSignature($request, $appId, $pem);
        $fingerprint = RequestSigner::fingerprint($pem);
        $machine = Validate::text($data['machine'] ?? '', 80);
        $version = Validate::text($data['appVersion'] ?? '', 20);

        $existing = $this->db->one('SELECT * FROM apps WHERE id = ?', [$appId]);
        if ($existing !== null && $existing['public_key'] !== '') {
            if (!hash_equals((string)$existing['key_fingerprint'], $fingerprint)) {
                throw new HttpError(409, 'Conflict', 'This app ID is registered with another key. Ask the administrator to allow a new key.');
            }
            $this->db->run('UPDATE apps SET name = ?, machine = ?, app_version = ?, last_seen_at = ? WHERE id = ?', [$name, $machine, $version, now(), $appId]);
            return Response::json($this->appJson($this->db->one('SELECT * FROM apps WHERE id = ?', [$appId])));
        }

        if ($existing !== null) {
            // The administrator allowed a new key: store it, and wait for approval again.
            $this->db->run(
                "UPDATE apps SET public_key = ?, key_fingerprint = ?, name = ?, machine = ?, app_version = ?, status = ?,
                        decided_at = ?, decided_by = ?, registered_ip = ?, last_seen_at = ? WHERE id = ?",
                [$pem, $fingerprint, $name, $machine, $version, ...$this->newAppStatus(), $request->ip, now(), $appId],
            );
            $this->audit->log("app:$appId", 'app.rekey', $appId, "New key $fingerprint", $request->ip);
        } else {
            $this->db->run(
                "INSERT INTO apps (id, name, machine, app_version, public_key, key_fingerprint, status, decided_at, decided_by, registered_ip, created_at, last_seen_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$appId, $name, $machine, $version, $pem, $fingerprint, ...$this->newAppStatus(), $request->ip, now(), now()],
            );
            $this->audit->log("app:$appId", 'app.register', $appId, "$name ($machine)", $request->ip);
        }
        return Response::json($this->appJson($this->db->one('SELECT * FROM apps WHERE id = ?', [$appId])), 201);
    }

    /** @return array{string, ?string, ?string} status, decided_at, decided_by for a newly registered key */
    private function newAppStatus(): array
    {
        return $this->auth->approvalRequired() ? ['pending', null, null] : ['approved', now(), 'automatic'];
    }

    private function me(Request $request): Response
    {
        $app = $this->auth->authenticate($request, allowPending: true);
        return Response::json($this->appJson($app));
    }

    // ----- players -----

    private function listPlayers(Request $request): Response
    {
        $app = $this->authed($request);
        $rows = $this->db->all('SELECT * FROM players WHERE app_id = ? ORDER BY name', [$app['id']]);
        return Response::json(['items' => array_map($this->playerJson(...), $rows)]);
    }

    /** Creates a player of this app, or renames it if it already exists (idempotent). */
    private function savePlayer(Request $request): Response
    {
        $app = $this->authed($request);
        $data = $request->json();
        $id = Validate::guid($data['playerId'] ?? null);
        $name = Validate::name($data['name'] ?? null, 40);
        $errors = array_filter([
            'playerId' => $id === null ? 'A GUID is required.' : null,
            'name' => $name === false ? 'A name of 1-40 characters is required.' : null,
        ]);
        if ($errors !== []) {
            throw HttpError::validation($errors);
        }

        $existing = $this->db->one('SELECT * FROM players WHERE id = ?', [$id]);
        if ($existing !== null) {
            if ($existing['app_id'] !== $app['id']) {
                throw new HttpError(409, 'Conflict', 'This player ID belongs to another app.');
            }
            if ($existing['name'] !== $name) {
                $this->db->run('UPDATE players SET name = ?, updated_at = ? WHERE id = ?', [$name, now(), $id]);
            }
            return Response::json($this->playerJson($this->db->one('SELECT * FROM players WHERE id = ?', [$id])));
        }

        $this->limits->enforce('players:app:' . $app['id'], 30, 3600);
        $this->db->run('INSERT INTO players (id, app_id, name, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [$id, $app['id'], $name, now(), now()]);
        return Response::json($this->playerJson($this->db->one('SELECT * FROM players WHERE id = ?', [$id])), 201);
    }

    private function renamePlayer(Request $request, string $playerId): Response
    {
        $app = $this->authed($request);
        $player = $this->ownPlayer($app, $playerId);
        $name = Validate::name($request->json()['name'] ?? null, 40);
        if ($name === false) {
            throw HttpError::validation(['name' => 'A name of 1-40 characters is required.']);
        }
        $this->db->run('UPDATE players SET name = ?, updated_at = ? WHERE id = ?', [$name, now(), $player['id']]);
        return Response::json($this->playerJson($this->db->one('SELECT * FROM players WHERE id = ?', [$player['id']])));
    }

    // ----- games -----

    private function listGames(Request $request): Response
    {
        $this->reader($request);
        $where = [$this->appFilter($request)];
        $params = [];

        $type = $request->queryString('type');
        if ($type !== '') {
            if (!in_array($type, self::GAME_TYPES, true)) {
                throw HttpError::validation(['type' => 'Use Random, Created or Puzzle.']);
            }
            $where[] = 'g.type = ?';
            $params[] = $type;
        }
        $atoms = $request->queryInt('atoms', 0, 0, Layout::MAX_ATOMS_ANY);
        if ($atoms > 0) {
            $where[] = 'g.atoms = ?';
            $params[] = $atoms;
        }
        $size = $request->queryInt('size', 0, 0, Layout::MAX_SIZE);
        if ($size > 0) {
            $where[] = 'g.size = ?';
            $params[] = $size;
        }
        $creator = Validate::guid($request->queryString('createdBy'));
        if ($creator !== null) {
            $where[] = 'g.created_by = ?';
            $params[] = $creator;
        }
        $search = mb_substr($request->queryString('q'), 0, 60);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $code = strtoupper(str_replace(['-', ' '], '', $search));
            $where[] = '(g.name LIKE ? OR p.name LIKE ? OR g.code LIKE ?)';
            array_push($params, $like, $like, '%' . addcslashes($code, '%_\\') . '%');
        }

        $order = match ($request->queryString('sort', 'new')) {
            'popular' => 'plays DESC, g.created_at DESC',
            'name' => 'g.name ASC',
            'unplayed' => 'plays ASC, g.created_at DESC',
            default => 'g.created_at DESC',
        };
        $pageSize = $request->queryInt('pageSize', 20, 1, 100);
        $page = $request->queryInt('page', 1, 1, 100000);

        $whereSql = implode(' AND ', $where);
        $total = (int)$this->db->value("SELECT COUNT(*) FROM games g LEFT JOIN players p ON p.id = g.created_by WHERE $whereSql", $params);
        $rows = $this->db->all(
            self::GAME_SELECT . " WHERE $whereSql ORDER BY $order LIMIT ? OFFSET ?",
            [...$params, $pageSize, ($page - 1) * $pageSize],
        );
        return Response::json([
            'items' => array_map($this->gameJson(...), $rows),
            'page' => $page,
            'pageSize' => $pageSize,
            'total' => $total,
        ]);
    }

    /** Uploads a game. If the layout is already on the server, the existing game is returned unchanged. */
    private function createGame(Request $request): Response
    {
        $caller = $this->writer($request);
        $data = $request->json();
        $layout = is_string($data['code'] ?? null) ? Layout::tryParse($data['code']) : null;
        $name = Validate::name($data['name'] ?? null, 60);
        $type = $data['type'] ?? null;
        $playerId = Validate::guid($data['playerId'] ?? null);
        $errors = array_filter([
            'code' => $layout === null ? 'A valid game code is required.' : null,
            'name' => $name === false ? 'A name of 1-60 characters is required.' : null,
            'type' => !in_array($type, ['Random', 'Created'], true) ? 'Use Random or Created.' : null,
            'playerId' => $playerId === null && $caller->user === null ? 'A GUID is required.' : null,
        ]);
        if ($errors !== []) {
            throw HttpError::validation($errors);
        }
        $player = $this->playerOf($caller, $playerId);
        $code = $layout->code();

        $existing = $this->findGame($code);
        if ($existing !== null) {
            return Response::json($this->gameJson($existing));
        }

        $this->limits->enforce('games:' . $caller->bucket(), 120, 3600);
        $this->awardBefore($caller, $player);
        try {
            $this->db->run(
                'INSERT INTO games (code, name, type, size, atoms, created_by, app_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$code, $name, $type, $layout->size(), $layout->count(), $player['id'], $caller->appId(), now(), now()],
            );
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            // Uploaded by someone else at the same moment.
            return Response::json($this->gameJson($this->findGame($code)));
        }
        return Response::json($this->gameJson($this->findGame($code)) + $this->awardAfter($caller, $player), 201);
    }

    private function getGame(Request $request, string $code): Response
    {
        $this->reader($request);
        return Response::json($this->gameJson($this->requireGame($code)));
    }

    /** Only the player who created the game may rename it. */
    private function renameGame(Request $request, string $code): Response
    {
        $caller = $this->writer($request);
        $data = $request->json();
        $game = $this->requireGame($code);
        $this->requireOwner($caller, $game, Validate::guid($data['playerId'] ?? null));
        $name = Validate::name($data['name'] ?? null, 60);
        if ($name === false) {
            throw HttpError::validation(['name' => 'A name of 1-60 characters is required.']);
        }
        $this->db->run('UPDATE games SET name = ?, updated_at = ? WHERE code = ?', [$name, now(), $game['code']]);
        return Response::json($this->gameJson($this->findGame($game['code'])));
    }

    /** Only the player who created the game may delete it (its scores are deleted with it). */
    private function deleteGame(Request $request, string $code): Response
    {
        $caller = $this->writer($request);
        $game = $this->requireGame($code);
        $this->requireOwner($caller, $game, Validate::guid($request->queryString('playerId')));
        $this->db->run('DELETE FROM games WHERE code = ?', [$game['code']]);
        $this->audit->log($caller->actor(), 'game.delete', $game['code'], (string)$game['name'], $request->ip);
        return Response::noContent();
    }

    // ----- scores and leaderboards -----

    /** Records a finished play. The server replays the rays, wrong checks and guesses and calculates the score itself. */
    private function addScore(Request $request, string $code): Response
    {
        $caller = $this->writer($request);
        $this->limits->enforce('scores:' . $caller->bucket(), 60, 60);
        $data = $request->json();

        $clientId = Validate::guid($data['scoreId'] ?? null);
        $playerId = Validate::guid($data['playerId'] ?? null);
        $outcome = is_string($data['outcome'] ?? null) ? $data['outcome'] : '';
        $rays = $data['rays'] ?? null;
        $guesses = $data['guesses'] ?? null;
        $checks = $data['checks'] ?? [];
        $timeMs = $data['gameTimeMs'] ?? null;
        $limitS = $data['timeLimitSeconds'] ?? null;

        $errors = array_filter([
            'scoreId' => $clientId === null ? 'A GUID is required.' : null,
            'playerId' => $playerId === null && $caller->user === null ? 'A GUID is required.' : null,
            'outcome' => !in_array($outcome, Scorer::OUTCOMES, true) ? 'Use Solved, Failed, TimedOut or GaveUp.' : null,
            // The board's own limits (4 ports per row, its atom count) are checked by the Scorer.
            'rays' => !is_array($rays) || !array_is_list($rays) || count($rays) > 4 * Layout::MAX_SIZE || array_filter($rays, fn($v) => !is_int($v)) !== []
                ? 'A list of port numbers (each fired once) is required.' : null,
            'guesses' => !is_array($guesses) || !array_is_list($guesses) || count($guesses) > Layout::MAX_ATOMS_ANY || array_filter($guesses, fn($v) => !is_string($v)) !== []
                ? 'A list of cell names (e.g. "B2") is required.' : null,
            'checks' => !is_array($checks) || !array_is_list($checks) || count($checks) > 100
                || array_filter($checks, fn($c) => !is_array($c) || !array_is_list($c) || count($c) > Layout::MAX_ATOMS_ANY) !== []
                ? 'A list (at most 100) of the guesses at each wrong check is required.' : null,
            'gameTimeMs' => !is_int($timeMs) || $timeMs <= 0 || $timeMs > 86_400_000 ? 'Milliseconds, 1 to 86400000.' : null,
            'timeLimitSeconds' => $limitS !== null && (!is_int($limitS) || $limitS < 10 || $limitS > 3600) ? 'Seconds (10-3600) or null.' : null,
        ]);
        if ($errors !== []) {
            throw HttpError::validation($errors);
        }

        $player = $this->playerOf($caller, $playerId);
        $existing = $this->db->one('SELECT s.*, p.name AS player_name FROM scores s JOIN players p ON p.id = s.player_id WHERE s.player_id = ? AND s.client_id = ?', [$player['id'], $clientId]);
        if ($existing !== null) {
            return Response::json($this->scoreJson($existing)); // a retry of a score that was already saved
        }

        $game = $this->requireGame($code);
        $layout = Layout::tryParse((string)$game['code']) ?? throw new \LogicException('Stored game code is invalid.');

        try {
            $result = Scorer::evaluate($layout, $rays, $guesses, $outcome, $checks);
        } catch (ScoreRejected $e) {
            throw HttpError::validation([$e->field => $e->getMessage()]);
        }

        // Times: within the limit for timed games, and humanly possible (about 150 ms per click at least).
        if ($limitS !== null && $timeMs > $limitS * 1000 + 2000) {
            throw HttpError::validation(['gameTimeMs' => 'Longer than the time limit.']);
        }
        if ($outcome === 'TimedOut' && ($limitS === null || $timeMs < $limitS * 1000 - 2000)) {
            throw HttpError::validation(['outcome' => 'Only a timed game can time out, at its time limit.']);
        }
        if (in_array($outcome, ['Solved', 'Failed'], true) && $timeMs < 150 * (count($rays) + count($guesses) + count($checks) + 1)) {
            throw HttpError::validation(['gameTimeMs' => 'Too fast to be real.']);
        }
        if (isset($data['score']) && $data['score'] !== $result['score']) {
            throw HttpError::validation(['score' => "The play scores {$result['score']} points, not {$data['score']}."]);
        }

        $this->awardBefore($caller, $player);
        $this->db->run(
            'INSERT INTO scores (game_code, player_id, app_id, source, client_id, outcome, score, game_time_ms, time_limit_s, rays_fired, rays, guesses, played_at, added_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $game['code'], $player['id'], $caller->appId(), $caller->source, $clientId, $result['outcome'], $result['score'], $timeMs, $limitS,
                $result['raysFired'], implode(',', $rays), implode(',', array_map('strtoupper', $guesses)),
                Validate::dateTime($data['playedAt'] ?? null), now(),
            ],
        );
        $row = $this->db->one('SELECT s.*, p.name AS player_name FROM scores s JOIN players p ON p.id = s.player_id WHERE s.id = ?', [$this->db->lastId()]);
        $json = $this->scoreJson($row);
        if ($result['outcome'] === 'Solved') {
            $json['rank'] = $this->rankOf($row);
        }
        // The game's creator may have earned something too (they see it at their next visit).
        if ($game['created_by'] !== null && $game['created_by'] !== $player['id']) {
            Achievements::award($this->db, (string)$game['created_by']);
        }
        return Response::json($json + $this->awardAfter($caller, $player), 201);
    }

    private function leaderboard(Request $request, string $code): Response
    {
        $this->reader($request);
        $game = $this->requireGame($code);
        $order = $request->queryString('order', 'points') === 'time' ? 'time' : 'points';
        $limit = $request->queryInt('limit', 10, 1, 50);
        return Response::json([
            'game' => $this->gameJson($game),
            'order' => $order,
            'items' => self::topScores($this->db, (string)$game['code'], $order, $limit),
        ]);
    }

    /** The best solved plays of a game, best first. @return list<array<string, mixed>> */
    public static function topScores(Db $db, string $code, string $order, int $limit): array
    {
        $sort = $order === 'time' ? 's.game_time_ms, s.score, s.id' : 's.score, s.game_time_ms, s.id';
        $rows = $db->all(
            "SELECT s.*, p.name AS player_name FROM scores s JOIN players p ON p.id = s.player_id
             WHERE s.game_code = ? AND s.outcome = 'Solved' ORDER BY $sort LIMIT ?",
            [$code, $limit],
        );
        $items = [];
        foreach ($rows as $i => $row) {
            $items[] = ['rank' => $i + 1] + self::scoreJsonStatic($row);
        }
        return $items;
    }

    private function deleteScore(Request $request, string $id): Response
    {
        $caller = $this->writer($request);
        if (!preg_match('/^\d{1,18}$/', $id)) {
            throw HttpError::notFound('Score not found');
        }
        $score = $this->db->one('SELECT * FROM scores WHERE id = ?', [(int)$id]) ?? throw HttpError::notFound('Score not found');
        $player = $caller->user !== null ? $this->playerOf($caller, null) : null;
        $playerId = $player['id'] ?? Validate::guid($request->queryString('playerId'));
        $allowed = $player !== null
            ? $score['player_id'] === $player['id']
            : $playerId !== null && $score['player_id'] === $playerId && $score['app_id'] === $caller->appId();
        if (!$allowed) {
            throw HttpError::forbidden('Only the player who made this score can delete it.');
        }
        $this->db->run('DELETE FROM scores WHERE id = ?', [(int)$id]);
        return Response::noContent();
    }

    /**
     * Everything an app needs to show all games locally: games (oldest first, so pages are stable) with all their
     * plays. The app downloads every page and merges it into its library.
     */
    private function sync(Request $request): Response
    {
        $this->reader($request);
        $pageSize = $request->queryInt('pageSize', 100, 1, 200);
        $page = $request->queryInt('page', 1, 1, 100000);
        // mine=1: only games the signed-in user created or played (the web library of a user).
        $where = $this->appFilter($request);
        $params = [];
        $user = null;
        if ($request->queryString('mine') === '1') {
            $user = $this->signedInUser($request) ?? throw new HttpError(401, 'Unauthorized', 'Sign in to see your own games.', ['auth' => 'login_required']);
            $where .= ' AND (g.created_by = ? OR EXISTS (SELECT 1 FROM scores m WHERE m.game_code = g.code AND m.player_id = ?))';
            $params = [$user['player_id'], $user['player_id']];
        }
        // The web library gets puzzles only once they are played: there are thousands (the Puzzles page lists them).
        if ($request->header('X-BB-App') === '') {
            $user ??= $this->signedInUser($request);
            $where .= $user === null ? " AND g.type <> 'Puzzle'"
                : " AND (g.type <> 'Puzzle' OR EXISTS (SELECT 1 FROM scores pz WHERE pz.game_code = g.code AND pz.player_id = ?))";
            if ($user !== null) {
                $params[] = $user['player_id'];
            }
        }
        $total = (int)$this->db->value("SELECT COUNT(*) FROM games g WHERE $where", $params);
        $games = $this->db->all(
            self::GAME_SELECT . " WHERE $where ORDER BY g.created_at, g.code LIMIT ? OFFSET ?",
            [...$params, $pageSize, ($page - 1) * $pageSize],
        );

        $scoresByGame = [];
        if ($games !== []) {
            $codes = array_column($games, 'code');
            $marks = implode(',', array_fill(0, count($codes), '?'));
            $rows = $this->db->all(
                "SELECT s.*, p.name AS player_name FROM scores s JOIN players p ON p.id = s.player_id
                 WHERE s.game_code IN ($marks) ORDER BY s.id",
                $codes,
            );
            foreach ($rows as $row) {
                $scoresByGame[$row['game_code']][] = self::scoreJsonStatic($row);
            }
        }

        return Response::json([
            'items' => array_map(fn(array $g) => $this->gameJson($g) + ['scores' => $scoresByGame[$g['code']] ?? []], $games),
            'page' => $page,
            'pageSize' => $pageSize,
            'total' => $total,
        ]);
    }

    /** The newest games, each with its leader (best by points, or null when nobody has solved it): for the front page. */
    private function latestLeaders(Request $request): Response
    {
        $this->reader($request);
        $limit = $request->queryInt('limit', 5, 1, 20);
        $rows = $this->db->all(
            self::GAME_SELECT . " WHERE {$this->appFilter($request)} AND g.type <> 'Puzzle' ORDER BY g.created_at DESC, g.code LIMIT ?",
            [$limit],
        );
        return Response::json(['items' => array_map(
            fn(array $g) => $this->gameJson($g) + ['leader' => self::topScores($this->db, (string)$g['code'], 'points', 1)[0] ?? null],
            $rows,
        )]);
    }

    /**
     * The premade puzzles (web only, docs/plan-web-game.md): how many there are per board size, and with ?size=N every
     * puzzle of that size, easy to hard, with how many players solved it and the signed-in player's best score
     * (null when not solved, or not signed in). Apps get none.
     */
    private function puzzles(Request $request): Response
    {
        $this->reader($request);
        $filter = $this->appFilter($request);
        $sizes = array_map(
            fn(array $row) => ['size' => (int)$row['size'], 'puzzles' => (int)$row['puzzles']],
            $this->db->all("SELECT g.size, COUNT(*) AS puzzles FROM games g WHERE $filter AND g.type = 'Puzzle' GROUP BY g.size ORDER BY g.size"),
        );
        $size = $request->queryInt('size', 0, 0, Layout::MAX_SIZE);
        $items = [];
        if ($size > 0) {
            $solvers = array_column($this->db->all(
                "SELECT s.game_code, COUNT(DISTINCT s.player_id) AS solvers FROM scores s JOIN games g ON g.code = s.game_code
                 WHERE g.type = 'Puzzle' AND g.size = ? AND s.outcome = 'Solved' GROUP BY s.game_code",
                [$size],
            ), 'solvers', 'game_code');
            $user = $this->signedInUser($request);
            $mine = $user === null ? [] : array_column($this->db->all(
                "SELECT s.game_code, MIN(s.score) AS best FROM scores s JOIN games g ON g.code = s.game_code
                 WHERE s.player_id = ? AND g.type = 'Puzzle' AND g.size = ? AND s.outcome = 'Solved' GROUP BY s.game_code",
                [$user['player_id'], $size],
            ), 'best', 'game_code');
            // "Puzzle 8×8 #9" before "#10": shorter names first.
            $rows = $this->db->all(
                "SELECT g.code, g.name, g.atoms, g.norm, g.difficulty FROM games g
                 WHERE $filter AND g.type = 'Puzzle' AND g.size = ? ORDER BY CHAR_LENGTH(g.name), g.name, g.code",
                [$size],
            );
            $items = array_map(fn(array $g) => [
                'code' => $g['code'],
                'name' => $g['name'],
                'atoms' => (int)$g['atoms'],
                'norm' => $g['norm'] === null ? null : (int)$g['norm'],
                'difficulty' => $g['difficulty'] === null ? null : (int)$g['difficulty'],
                'solvers' => (int)($solvers[$g['code']] ?? 0),
                'best' => isset($mine[$g['code']]) ? (int)$mine[$g['code']] : null,
            ], $rows);
        }
        return Response::json(['sizes' => $sizes, 'size' => $size > 0 ? $size : null, 'items' => $items]);
    }

    // ----- rewards (badges); the rules are in Game/Achievements.php -----

    /** Every badge with this player's state. Public, like the leaderboards. */
    private function playerAchievements(Request $request, string $id): Response
    {
        $this->reader($request);
        $player = Validate::guid($id) === null ? null : $this->db->one('SELECT id, name, user_id FROM players WHERE id = ?', [strtolower($id)]);
        if ($player === null) {
            throw HttpError::notFound('No such player.');
        }
        $items = Achievements::listFor($this->db, (string)$player['id'], false);
        return Response::json([
            'playerId' => $player['id'], 'playerName' => $player['name'], 'eligible' => $player['user_id'] !== null,
            'unlocked' => count(array_filter($items, fn($i) => $i['unlocked'])), 'total' => count($items), 'items' => $items,
        ]);
    }

    /** Every badge, for guests (nothing unlocked). */
    private function achievementCatalog(Request $request): Response
    {
        $this->reader($request);
        $items = Achievements::catalog();
        return Response::json(['eligible' => false, 'unlocked' => 0, 'total' => count($items), 'items' => $items]);
    }

    /** The signed-in user's badges, with the ones they have not been shown yet. */
    private function myAchievements(Request $request): Response
    {
        // A read: the web game sends no CSRF header with GET, so this checks the sign-in without one.
        $user = $this->signedInUser($request);
        if ($user === null) {
            throw new HttpError(401, 'Unauthorized', 'Sign in to earn rewards.', ['auth' => 'login_required']);
        }
        $this->requireReady($user);
        $this->limits->enforce('api:user:' . $user['id'], 600, 60);
        $player = $this->db->one('SELECT * FROM players WHERE id = ?', [$user['player_id']])
            ?? throw new \LogicException('User without a player.');
        Achievements::award($this->db, (string)$player['id']);
        $items = Achievements::listFor($this->db, (string)$player['id'], true);
        return Response::json([
            'playerId' => $player['id'], 'playerName' => $player['name'], 'eligible' => true,
            'unlocked' => count(array_filter($items, fn($i) => $i['unlocked'])), 'total' => count($items), 'items' => $items,
            'unseen' => Achievements::unseen($this->db, (string)$player['id']),
        ]);
    }

    /** Body: {"ids": ["first-solve", ...]}, or {} for all: the "Unlocked" banner was shown. */
    private function seenAchievements(Request $request): Response
    {
        $player = $this->rewardPlayer($this->writer($request));
        $ids = $request->json()['ids'] ?? null;
        if ($ids !== null && (!is_array($ids) || !array_is_list($ids) || count($ids) > count(Achievements::ALL)
            || array_filter($ids, fn($v) => !is_string($v) || !isset(Achievements::ALL[$v])) !== [])) {
            throw HttpError::validation(['ids' => 'A list of badge ids, or leave it out for all.']);
        }
        Achievements::markSeen($this->db, (string)$player['id'], $ids);
        return Response::json(['unseen' => Achievements::unseen($this->db, (string)$player['id'])]);
    }

    /** The player finished the how-to-play guide. */
    private function guideDone(Request $request): Response
    {
        $player = $this->rewardPlayer($this->writer($request));
        Achievements::award($this->db, (string)$player['id']);
        Achievements::report($this->db, (string)$player['id'], 'learner');
        return Response::json(['unlocked' => Achievements::unseen($this->db, (string)$player['id'])]);
    }

    /** Only signed-in users earn badges. @return array<string, mixed> */
    private function rewardPlayer(Caller $caller): array
    {
        if ($caller->user === null) {
            throw new HttpError(401, 'Unauthorized', 'Sign in to earn rewards.', ['auth' => 'login_required']);
        }
        return $this->playerOf($caller, null);
    }

    /** Before a score or a new game: the quiet first check of a player who played before rewards existed. @param array<string, mixed> $player */
    private function awardBefore(Caller $caller, array $player): void
    {
        if ($caller->user !== null) {
            Achievements::award($this->db, (string)$player['id']);
        }
    }

    /**
     * After a score or a new game: what it earned, plus anything else not shown yet.
     * @param array<string, mixed> $player @return array<string, mixed>
     */
    private function awardAfter(Caller $caller, array $player): array
    {
        if ($caller->user === null) {
            return [];
        }
        Achievements::award($this->db, (string)$player['id']);
        return ['unlocked' => Achievements::unseen($this->db, (string)$player['id'])];
    }

    private function standings(Request $request): Response
    {
        $this->reader($request);
        return Response::json(['items' => self::playerStandings($this->db, $request->queryInt('limit', 50, 1, 200))]);
    }

    /**
     * Players ranked by games they lead (first place by points), then games solved, then fewest plays.
     * @return list<array<string, mixed>>
     */
    public static function playerStandings(Db $db, int $limit): array
    {
        $rows = $db->all(
            "WITH ranked AS (
                 SELECT player_id, ROW_NUMBER() OVER (PARTITION BY game_code ORDER BY score, game_time_ms, id) AS rn
                 FROM scores WHERE outcome = 'Solved'),
             leads AS (SELECT player_id, COUNT(*) AS first_places FROM ranked WHERE rn = 1 GROUP BY player_id),
             solved AS (SELECT player_id, COUNT(DISTINCT game_code) AS games_solved FROM scores WHERE outcome = 'Solved' GROUP BY player_id),
             plays AS (SELECT player_id, COUNT(*) AS plays FROM scores GROUP BY player_id),
             rewards AS (SELECT player_id, COUNT(*) AS rewards FROM player_achievements GROUP BY player_id)
             SELECT p.id, p.name, COALESCE(l.first_places, 0) AS first_places, COALESCE(s.games_solved, 0) AS games_solved, pl.plays,
                    COALESCE(r.rewards, 0) AS rewards
             FROM plays pl
             JOIN players p ON p.id = pl.player_id
             LEFT JOIN leads l ON l.player_id = pl.player_id
             LEFT JOIN solved s ON s.player_id = pl.player_id
             LEFT JOIN rewards r ON r.player_id = pl.player_id
             ORDER BY first_places DESC, games_solved DESC, pl.plays ASC, p.name ASC
             LIMIT ?",
            [$limit],
        );
        $items = [];
        foreach ($rows as $i => $row) {
            $items[] = [
                'rank' => $i + 1,
                'playerId' => $row['id'],
                'playerName' => $row['name'],
                'firstPlaces' => (int)$row['first_places'],
                'gamesSolved' => (int)$row['games_solved'],
                'plays' => (int)$row['plays'],
                'rewards' => (int)$row['rewards'],
            ];
        }
        return $items;
    }

    // ----- helpers -----

    /** Game types in the games table. Players upload Random and Created games; Puzzle games are premade. */
    private const GAME_TYPES = ['Random', 'Created', 'Puzzle'];

    /**
     * SQL condition on games (alias g) for what this caller can play. The desktop app only knows the 8x8 board and
     * the Random and Created types, so signed app requests never see other sizes or puzzles. The web sees everything.
     */
    private function appFilter(Request $request): string
    {
        return $request->header('X-BB-App') !== ''
            ? 'g.size = ' . Layout::SIZE . " AND g.type IN ('Random', 'Created')"
            : '1 = 1';
    }

    private const GAME_SELECT = "SELECT g.*, p.name AS creator_name,
            (SELECT COUNT(*) FROM scores s WHERE s.game_code = g.code) AS plays,
            (SELECT COUNT(*) FROM scores s WHERE s.game_code = g.code AND s.outcome = 'Solved') AS solved,
            (SELECT MIN(score) FROM scores s WHERE s.game_code = g.code AND s.outcome = 'Solved') AS best_score,
            (SELECT MIN(game_time_ms) FROM scores s WHERE s.game_code = g.code AND s.outcome = 'Solved') AS best_time_ms
        FROM games g LEFT JOIN players p ON p.id = g.created_by";

    /** @return array<string, mixed> */
    private function authed(Request $request): array
    {
        $app = $this->auth->authenticate($request);
        $this->limits->enforce('api:app:' . $app['id'], 600, 60);
        $this->limits->cleanup();
        return $app;
    }

    // ----- who is calling -----

    /**
     * Reading is public. A signed app request is still checked (so a revoked app stays out); everyone else is
     * rate-limited by IP.
     */
    private function reader(Request $request): void
    {
        if ($request->header('X-BB-App') !== '') {
            $this->authed($request);
            return;
        }
        $this->limits->enforce('api:ip:' . $request->ip, 300, 60);
    }

    /** Who may make this change. See Caller. */
    private function writer(Request $request): Caller
    {
        if ($request->header('X-BB-App') !== '') {
            $app = $this->authed($request);
            $token = $this->bearer($request);
            if ($token !== '') {
                return new Caller($app, $this->userFromToken($app, $token, $request), 'app');
            }
            if (!$this->auth->approvalRequired()) {
                throw new HttpError(401, 'Unauthorized', 'Sign in to share scores and games.', ['auth' => 'login_required']);
            }
            return new Caller($app, null, 'app'); // the old way: an approved computer and its own players
        }
        $user = $this->web->current($request);
        if ($user === null) {
            throw new HttpError(401, 'Unauthorized', $this->web->endedBecause() ?? 'Sign in to share scores and games.', ['auth' => 'login_required']);
        }
        $token = $request->header('X-CSRF-Token');
        if ($token === '' || !hash_equals($this->web->session()->csrf(), $token)) {
            throw new HttpError(403, 'Forbidden', 'The page is out of date. Reload it and try again.', ['auth' => 'csrf']);
        }
        $this->requireReady($user);
        $this->limits->enforce('api:user:' . $user['id'], 600, 60);
        return new Caller(null, $user, 'web');
    }

    /** A signed-in user from the web session or an app device token, if any. @return array<string, mixed>|null */
    private function signedInUser(Request $request): ?array
    {
        if ($request->header('X-BB-App') !== '') {
            $token = $this->bearer($request);
            return $token === '' ? null : $this->userFromToken($this->authed($request), $token, $request);
        }
        return $this->web->current($request);
    }

    /** @param array<string, mixed> $app @return array<string, mixed> */
    private function userFromToken(array $app, string $token, Request $request): array
    {
        $device = $this->db->one(
            'SELECT * FROM user_devices WHERE token_hash = ? AND app_id = ? AND revoked_at IS NULL',
            [hash('sha256', $token), $app['id']],
        );
        $user = $device === null ? null : $this->users->find((string)$device['user_id']);
        if ($user === null) {
            throw new HttpError(401, 'Unauthorized', 'You were signed out. Sign in again.', ['auth' => 'token']);
        }
        $this->requireReady($user);
        if ($device['last_used_at'] === null || strtotime((string)$device['last_used_at'] . ' UTC') < time() - 60) {
            $this->db->run('UPDATE user_devices SET last_used_at = ?, last_ip = ? WHERE id = ?', [now(), $request->ip, $device['id']]);
        }
        return $user;
    }

    /** Paused, banned and unconfirmed users can't change anything; nor users who must set up 2FA first. @param array<string, mixed> $user */
    private function requireReady(array $user): void
    {
        $reason = $this->users->blockedReason($user);
        if ($reason !== null) {
            throw new HttpError(403, 'Forbidden', Users::blockedMessage($reason, $user), ['userStatus' => $reason]);
        }
        if ($this->web->needs2faSetup($user)) {
            throw new HttpError(403, 'Forbidden', 'This site requires two-factor authentication. Set it up on the web first.',
                ['twoFactor' => 'setup_required', 'url' => $this->siteUrl . '/account/2fa']);
        }
    }

    /**
     * The app's device token: X-BB-Token (Apache on shared hosting often drops the Authorization header
     * before PHP sees it), or "Authorization: Bearer" where the server passes it on.
     */
    private function bearer(Request $request): string
    {
        $token = $request->header('X-BB-Token');
        if ($token === '' && preg_match('/^Bearer (\S+)$/', $request->header('Authorization'), $m)) {
            $token = $m[1];
        }
        return preg_match('/^[A-Za-z0-9_-]{20,100}$/', $token) ? $token : '';
    }

    /**
     * The player a change is made as. A user always plays as their own player; an app without a user only
     * with players it created itself.
     * @return array<string, mixed>
     */
    private function playerOf(Caller $caller, ?string $playerId): array
    {
        if ($caller->user !== null) {
            if ($playerId !== null && strtolower($playerId) !== $caller->user['player_id']) {
                throw HttpError::forbidden('You can only play as yourself (playerId must be your own player).');
            }
            return $this->db->one('SELECT * FROM players WHERE id = ?', [$caller->user['player_id']])
                ?? throw new \LogicException('User without a player.');
        }
        return $this->ownPlayer($caller->app ?? [], $playerId);
    }

    /** A player the app created itself (not an account's player). @param array<string, mixed> $app @return array<string, mixed> */
    private function ownPlayer(array $app, ?string $playerId): array
    {
        $player = $playerId === null ? null : $this->db->one('SELECT * FROM players WHERE id = ?', [strtolower($playerId)]);
        if ($player === null || $player['app_id'] !== ($app['id'] ?? null) || $player['user_id'] !== null) {
            throw HttpError::forbidden('Unknown player for this app. Create the player first.');
        }
        return $player;
    }

    /** @param array<string, mixed> $game */
    private function requireOwner(Caller $caller, array $game, ?string $playerId): void
    {
        try {
            $player = $this->playerOf($caller, $playerId);
        } catch (HttpError) {
            $player = null;
        }
        if ($player === null || $game['created_by'] !== $player['id']) {
            throw HttpError::forbidden('Only the player who created this game can change or delete it.');
        }
    }

    // ----- signing in from the app -----

    /**
     * Signs a user in on this app and returns a device token. The token only works on requests signed by this
     * app's key, so a copied token is useless on another computer.
     */
    private function login(Request $request): Response
    {
        if (!$this->settings->accountsAvailable()) {
            throw new HttpError(503, 'Service unavailable', 'Accounts are not set up on this server yet.');
        }
        $app = $this->authed($request);
        $data = $request->json();
        $login = is_string($data['login'] ?? null) ? trim($data['login']) : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        $code = is_string($data['totpCode'] ?? null) ? $data['totpCode'] : '';
        $userBucket = 'user-login:' . strtolower($login);
        if (!$this->limits->hit('user-login:ip:' . $request->ip, 30, 900) || $this->limits->count($userBucket, 900) >= 5) {
            throw new HttpError(429, 'Too many requests', 'Too many attempts. Wait 15 minutes and try again.');
        }

        $user = $this->users->byLogin($login);
        $ok = password_verify($password, (string)($user['password_hash'] ?? Users::hash(random_bytes(8))));
        if ($user === null || !$ok) {
            $this->limits->hit($userBucket, 5, 900);
            $this->audit->log('user:' . mb_substr($login, 0, 60), 'user.login_failed', '', 'Wrong username or password (app)', $request->ip);
            throw new HttpError(401, 'Unauthorized', 'Wrong username or password.', ['auth' => 'credentials']);
        }
        $this->limits->clear($userBucket);
        $this->requireReady($user);
        if ($user['totp_secret']) {
            if (trim($code) === '') {
                throw new HttpError(401, 'Unauthorized', 'Enter the code from your authenticator app.', ['twoFactor' => 'required']);
            }
            if (!$this->limits->hit('totp:user:' . $user['id'], 6, 300)) {
                throw new HttpError(429, 'Too many requests', 'Too many attempts. Wait 5 minutes and try again.');
            }
            if ($this->twoFactor->verify($user, $code) === null) {
                $this->audit->log('user:' . $user['username'], 'user.login_2fa_failed', (string)$user['id'], 'app', $request->ip);
                throw new HttpError(401, 'Unauthorized', 'That code is not valid.', ['twoFactor' => 'invalid']);
            }
        }

        $token = Crypto::token(32);
        $name = Validate::text($data['deviceName'] ?? '', 80);
        $this->db->run(
            'INSERT INTO user_devices (user_id, app_id, token_hash, name, created_at, last_used_at, last_ip) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$user['id'], $app['id'], hash('sha256', $token), $name !== '' ? $name : (string)$app['machine'], now(), now(), $request->ip],
        );
        $this->db->run('UPDATE users SET last_login_at = ?, last_login_ip = ? WHERE id = ?', [now(), $request->ip, $user['id']]);
        $this->audit->log('user:' . $user['username'], 'user.login', (string)$user['id'], 'Signed in on app ' . $app['id'], $request->ip);
        return Response::json(['token' => $token, 'user' => $this->userJson($user)]);
    }

    private function logout(Request $request): Response
    {
        $app = $this->authed($request);
        $token = $this->bearer($request);
        if ($token !== '') {
            $this->db->run('UPDATE user_devices SET revoked_at = ? WHERE token_hash = ? AND app_id = ? AND revoked_at IS NULL', [now(), hash('sha256', $token), $app['id']]);
        }
        return Response::noContent();
    }

    /** The signed-in user (app token or web session). The web also gets its CSRF token here. */
    private function authMe(Request $request): Response
    {
        $user = $this->signedInUser($request);
        if ($user === null) {
            if ($request->header('X-BB-App') !== '') {
                throw new HttpError(401, 'Unauthorized', 'Not signed in.', ['auth' => 'login_required']);
            }
            return Response::json(['user' => null]);
        }
        $json = ['user' => $this->userJson($user)];
        $reason = $this->users->blockedReason($user);
        if ($reason !== null) {
            throw new HttpError(403, 'Forbidden', Users::blockedMessage($reason, $user), ['userStatus' => $reason]);
        }
        if ($request->header('X-BB-App') === '') {
            $json['csrfToken'] = $this->web->session()->csrf();
            $json['twoFactorSetupRequired'] = $this->web->needs2faSetup($user);
        }
        return Response::json($json);
    }

    /** @param array<string, mixed> $user @return array<string, mixed> */
    private function userJson(array $user): array
    {
        return [
            'userId' => $user['id'],
            'username' => $user['username'],
            'playerId' => $user['player_id'],
            'twoFactor' => (bool)$user['totp_secret'],
        ];
    }

    /** @return array<string, mixed>|null */
    private function findGame(string $code): ?array
    {
        return $this->db->one(self::GAME_SELECT . ' WHERE g.code = ?', [$code]);
    }

    /** @return array<string, mixed> */
    private function requireGame(string $code): array
    {
        $layout = Layout::tryParse($code);
        $game = $layout === null ? null : $this->findGame($layout->code());
        return $game ?? throw HttpError::notFound('Game not found');
    }

    /** @param array<string, mixed> $score */
    private function rankOf(array $score): int
    {
        return 1 + (int)$this->db->value(
            "SELECT COUNT(*) FROM scores WHERE game_code = ? AND outcome = 'Solved'
             AND (score < ? OR (score = ? AND (game_time_ms < ? OR (game_time_ms = ? AND id < ?))))",
            [$score['game_code'], $score['score'], $score['score'], $score['game_time_ms'], $score['game_time_ms'], $score['id']],
        );
    }

    /** @param array<string, mixed> $app @return array<string, mixed> */
    private function appJson(array $app): array
    {
        return [
            'appId' => $app['id'],
            'name' => $app['name'],
            'status' => $app['status'],
            'keyFingerprint' => $app['key_fingerprint'],
            'createdAt' => iso($app['created_at']),
            'decidedAt' => iso($app['decided_at']),
        ];
    }

    /** @param array<string, mixed> $player @return array<string, mixed> */
    private function playerJson(array $player): array
    {
        return ['playerId' => $player['id'], 'name' => $player['name'], 'createdAt' => iso($player['created_at'])];
    }

    /** @param array<string, mixed> $game @return array<string, mixed> */
    private function gameJson(array $game): array
    {
        return [
            'code' => $game['code'],
            'displayCode' => displayCode((string)$game['code']),
            'name' => $game['name'],
            'type' => $game['type'],
            'size' => (int)$game['size'],
            'atoms' => (int)$game['atoms'],
            // The score to beat and how hard it is (1-4), null until worked out (docs/plan-web-game.md).
            'norm' => $game['norm'] === null ? null : (int)$game['norm'],
            'difficulty' => $game['difficulty'] === null ? null : (int)$game['difficulty'],
            'createdBy' => $game['created_by'] === null ? null : ['playerId' => $game['created_by'], 'name' => $game['creator_name']],
            'createdAt' => iso($game['created_at']),
            'updatedAt' => iso($game['updated_at']),
            'plays' => (int)$game['plays'],
            'solved' => (int)$game['solved'],
            'bestScore' => $game['best_score'] === null ? null : (int)$game['best_score'],
            'bestTimeMs' => $game['best_time_ms'] === null ? null : (int)$game['best_time_ms'],
        ];
    }

    /** @param array<string, mixed> $score @return array<string, mixed> */
    private function scoreJson(array $score): array
    {
        return self::scoreJsonStatic($score);
    }

    /** @param array<string, mixed> $score @return array<string, mixed> */
    private static function scoreJsonStatic(array $score): array
    {
        return [
            'id' => (int)$score['id'],
            'scoreId' => $score['client_id'],
            'gameCode' => $score['game_code'],
            'playerId' => $score['player_id'],
            'playerName' => $score['player_name'] ?? null,
            'outcome' => $score['outcome'],
            'score' => (int)$score['score'],
            'gameTimeMs' => (int)$score['game_time_ms'],
            'timeLimitSeconds' => $score['time_limit_s'] === null ? null : (int)$score['time_limit_s'],
            'raysFired' => (int)$score['rays_fired'],
            'playedAt' => iso($score['played_at']),
            'addedAt' => iso($score['added_at']),
        ];
    }
}
