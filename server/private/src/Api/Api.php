<?php
declare(strict_types=1);

namespace BlackBox\Server\Api;

use BlackBox\Server\Db;
use BlackBox\Server\Game\Layout;
use BlackBox\Server\Game\Scorer;
use BlackBox\Server\Game\ScoreRejected;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Security\Audit;
use BlackBox\Server\Security\RateLimiter;
use BlackBox\Server\Security\RequestSigner;
use BlackBox\Server\Security\Validate;
use function BlackBox\Server\displayCode;
use function BlackBox\Server\iso;
use function BlackBox\Server\now;

/** The REST API under /api/v1. See server/openapi.yaml. */
final class Api
{
    private const VERSION = '1.0';

    public function __construct(
        private readonly Db $db,
        private readonly ApiAuth $auth,
        private readonly RateLimiter $limits,
        private readonly Audit $audit,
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
        $r->get("$p/sync", fn(Request $q) => $this->sync($q));
    }

    // ----- service and apps -----

    private function info(): Response
    {
        return Response::json(['service' => 'BlackBox', 'apiVersion' => self::VERSION, 'serverTime' => time()]);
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
                "UPDATE apps SET public_key = ?, key_fingerprint = ?, name = ?, machine = ?, app_version = ?, status = 'pending',
                        decided_at = NULL, decided_by = NULL, registered_ip = ?, last_seen_at = ? WHERE id = ?",
                [$pem, $fingerprint, $name, $machine, $version, $request->ip, now(), $appId],
            );
            $this->audit->log("app:$appId", 'app.rekey', $appId, "New key $fingerprint", $request->ip);
        } else {
            $this->db->run(
                "INSERT INTO apps (id, name, machine, app_version, public_key, key_fingerprint, status, registered_ip, created_at, last_seen_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?)",
                [$appId, $name, $machine, $version, $pem, $fingerprint, $request->ip, now(), now()],
            );
            $this->audit->log("app:$appId", 'app.register', $appId, "$name ($machine)", $request->ip);
        }
        return Response::json($this->appJson($this->db->one('SELECT * FROM apps WHERE id = ?', [$appId])), 201);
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
        $this->authed($request);
        $where = ['1 = 1'];
        $params = [];

        $type = $request->queryString('type');
        if ($type !== '') {
            if (!in_array($type, ['Random', 'Created'], true)) {
                throw HttpError::validation(['type' => 'Use Random or Created.']);
            }
            $where[] = 'g.type = ?';
            $params[] = $type;
        }
        $atoms = $request->queryInt('atoms', 0, 0, Layout::MAX_ATOMS);
        if ($atoms > 0) {
            $where[] = 'g.atoms = ?';
            $params[] = $atoms;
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
        $app = $this->authed($request);
        $data = $request->json();
        $layout = is_string($data['code'] ?? null) ? Layout::tryParse($data['code']) : null;
        $name = Validate::name($data['name'] ?? null, 60);
        $type = $data['type'] ?? null;
        $playerId = Validate::guid($data['playerId'] ?? null);
        $errors = array_filter([
            'code' => $layout === null ? 'A valid game code is required.' : null,
            'name' => $name === false ? 'A name of 1-60 characters is required.' : null,
            'type' => !in_array($type, ['Random', 'Created'], true) ? 'Use Random or Created.' : null,
            'playerId' => $playerId === null ? 'A GUID is required.' : null,
        ]);
        if ($errors !== []) {
            throw HttpError::validation($errors);
        }
        $player = $this->ownPlayer($app, $playerId);
        $code = $layout->code();

        $existing = $this->findGame($code);
        if ($existing !== null) {
            return Response::json($this->gameJson($existing));
        }

        $this->limits->enforce('games:app:' . $app['id'], 120, 3600);
        try {
            $this->db->run(
                'INSERT INTO games (code, name, type, atoms, created_by, app_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$code, $name, $type, $layout->count(), $player['id'], $app['id'], now(), now()],
            );
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            // Uploaded by someone else at the same moment.
            return Response::json($this->gameJson($this->findGame($code)));
        }
        return Response::json($this->gameJson($this->findGame($code)), 201);
    }

    private function getGame(Request $request, string $code): Response
    {
        $this->authed($request);
        return Response::json($this->gameJson($this->requireGame($code)));
    }

    /** Only the player who created the game may rename it. */
    private function renameGame(Request $request, string $code): Response
    {
        $app = $this->authed($request);
        $data = $request->json();
        $game = $this->requireGame($code);
        $this->requireOwner($app, $game, Validate::guid($data['playerId'] ?? null));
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
        $app = $this->authed($request);
        $game = $this->requireGame($code);
        $this->requireOwner($app, $game, Validate::guid($request->queryString('playerId')));
        $this->db->run('DELETE FROM games WHERE code = ?', [$game['code']]);
        $this->audit->log('app:' . $app['id'], 'game.delete', $game['code'], (string)$game['name'], $request->ip);
        return Response::noContent();
    }

    // ----- scores and leaderboards -----

    /** Records a finished play. The server replays the rays and guesses and calculates the score itself. */
    private function addScore(Request $request, string $code): Response
    {
        $app = $this->authed($request);
        $this->limits->enforce('scores:app:' . $app['id'], 60, 60);
        $data = $request->json();

        $clientId = Validate::guid($data['scoreId'] ?? null);
        $playerId = Validate::guid($data['playerId'] ?? null);
        $outcome = is_string($data['outcome'] ?? null) ? $data['outcome'] : '';
        $rays = $data['rays'] ?? null;
        $guesses = $data['guesses'] ?? null;
        $timeMs = $data['gameTimeMs'] ?? null;
        $limitS = $data['timeLimitSeconds'] ?? null;

        $errors = array_filter([
            'scoreId' => $clientId === null ? 'A GUID is required.' : null,
            'playerId' => $playerId === null ? 'A GUID is required.' : null,
            'outcome' => !in_array($outcome, Scorer::OUTCOMES, true) ? 'Use Solved, Failed, TimedOut or GaveUp.' : null,
            'rays' => !is_array($rays) || !array_is_list($rays) || count($rays) > 32 || array_filter($rays, fn($v) => !is_int($v)) !== []
                ? 'A list of at most 32 port numbers is required.' : null,
            'guesses' => !is_array($guesses) || !array_is_list($guesses) || count($guesses) > Layout::MAX_ATOMS || array_filter($guesses, fn($v) => !is_string($v)) !== []
                ? 'A list of cell names (e.g. "B2") is required.' : null,
            'gameTimeMs' => !is_int($timeMs) || $timeMs <= 0 || $timeMs > 86_400_000 ? 'Milliseconds, 1 to 86400000.' : null,
            'timeLimitSeconds' => $limitS !== null && (!is_int($limitS) || $limitS < 10 || $limitS > 3600) ? 'Seconds (10-3600) or null.' : null,
        ]);
        if ($errors !== []) {
            throw HttpError::validation($errors);
        }

        $existing = $this->db->one('SELECT s.*, p.name AS player_name FROM scores s JOIN players p ON p.id = s.player_id WHERE s.app_id = ? AND s.client_id = ?', [$app['id'], $clientId]);
        if ($existing !== null) {
            return Response::json($this->scoreJson($existing)); // a retry of a score that was already saved
        }

        $player = $this->ownPlayer($app, $playerId);
        $game = $this->requireGame($code);
        $layout = Layout::tryParse((string)$game['code']) ?? throw new \LogicException('Stored game code is invalid.');

        try {
            $result = Scorer::evaluate($layout, $rays, $guesses, $outcome);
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
        if (in_array($outcome, ['Solved', 'Failed'], true) && $timeMs < 150 * (count($rays) + count($guesses) + 1)) {
            throw HttpError::validation(['gameTimeMs' => 'Too fast to be real.']);
        }
        if (isset($data['score']) && $data['score'] !== $result['score']) {
            throw HttpError::validation(['score' => "The play scores {$result['score']} points, not {$data['score']}."]);
        }

        $this->db->run(
            'INSERT INTO scores (game_code, player_id, app_id, client_id, outcome, score, game_time_ms, time_limit_s, rays_fired, rays, guesses, played_at, added_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $game['code'], $player['id'], $app['id'], $clientId, $result['outcome'], $result['score'], $timeMs, $limitS,
                $result['raysFired'], implode(',', $rays), implode(',', array_map('strtoupper', $guesses)),
                Validate::dateTime($data['playedAt'] ?? null), now(),
            ],
        );
        $row = $this->db->one('SELECT s.*, p.name AS player_name FROM scores s JOIN players p ON p.id = s.player_id WHERE s.id = ?', [$this->db->lastId()]);
        $json = $this->scoreJson($row);
        if ($result['outcome'] === 'Solved') {
            $json['rank'] = $this->rankOf($row);
        }
        return Response::json($json, 201);
    }

    private function leaderboard(Request $request, string $code): Response
    {
        $this->authed($request);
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
        $app = $this->authed($request);
        if (!preg_match('/^\d{1,18}$/', $id)) {
            throw HttpError::notFound('Score not found');
        }
        $playerId = Validate::guid($request->queryString('playerId'));
        $score = $this->db->one('SELECT * FROM scores WHERE id = ?', [(int)$id]) ?? throw HttpError::notFound('Score not found');
        if ($playerId === null || $score['player_id'] !== $playerId || $score['app_id'] !== $app['id']) {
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
        $this->authed($request);
        $pageSize = $request->queryInt('pageSize', 100, 1, 200);
        $page = $request->queryInt('page', 1, 1, 100000);
        $total = (int)$this->db->value('SELECT COUNT(*) FROM games');
        $games = $this->db->all(
            self::GAME_SELECT . ' ORDER BY g.created_at, g.code LIMIT ? OFFSET ?',
            [$pageSize, ($page - 1) * $pageSize],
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

    private function standings(Request $request): Response
    {
        $this->authed($request);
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
             plays AS (SELECT player_id, COUNT(*) AS plays FROM scores GROUP BY player_id)
             SELECT p.id, p.name, COALESCE(l.first_places, 0) AS first_places, COALESCE(s.games_solved, 0) AS games_solved, pl.plays
             FROM plays pl
             JOIN players p ON p.id = pl.player_id
             LEFT JOIN leads l ON l.player_id = pl.player_id
             LEFT JOIN solved s ON s.player_id = pl.player_id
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
            ];
        }
        return $items;
    }

    // ----- helpers -----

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

    /** @param array<string, mixed> $app @return array<string, mixed> */
    private function ownPlayer(array $app, ?string $playerId): array
    {
        $player = $playerId === null ? null : $this->db->one('SELECT * FROM players WHERE id = ?', [strtolower($playerId)]);
        if ($player === null || $player['app_id'] !== $app['id']) {
            throw HttpError::forbidden('Unknown player for this app. Create the player first.');
        }
        return $player;
    }

    /** @param array<string, mixed> $app @param array<string, mixed> $game */
    private function requireOwner(array $app, array $game, ?string $playerId): void
    {
        $player = $playerId === null ? null : $this->db->one('SELECT * FROM players WHERE id = ?', [$playerId]);
        if ($player === null || $player['app_id'] !== $app['id'] || $game['created_by'] !== $player['id']) {
            throw HttpError::forbidden('Only the player who created this game can change or delete it.');
        }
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
            'atoms' => (int)$game['atoms'],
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
