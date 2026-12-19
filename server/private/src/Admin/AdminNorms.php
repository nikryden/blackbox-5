<?php
declare(strict_types=1);

namespace BlackBox\Server\Admin;

use BlackBox\Server\Db;
use BlackBox\Server\Game\Layout;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Security\Audit;
use BlackBox\Server\Setup\Migrator;
use function BlackBox\Server\now;

/**
 * Admin: norms (the score to beat) of the games (docs/plan-web-game.md, phase 4). The solver is JavaScript
 * (assets/js/core/solver.js) and runs in the admin's browser, in a Web Worker; this class lists the games that
 * were never checked, stores what the browser worked out, and lets an admin set a norm by hand.
 *
 * Rules: a booklet norm is never replaced (fair, M and the difficulty are still filled in). A hand-set norm is only
 * replaced by another hand-set one, or removed by an admin. A computed norm is replaced only when an admin asks for a
 * game to be computed again. Every change is in the audit log.
 */
final class AdminNorms
{
    /** Games per batch: the browser asks for this many, computes them and sends them back together. */
    public const BATCH = 20;
    /** Highest norm an admin can set by hand. */
    public const MAX_NORM = 999;

    public function __construct(
        private readonly Admin $admin,
        private readonly Db $db,
        private readonly Audit $audit,
        private readonly string $sqlDir,
    ) {
    }

    /** Registered before Admin::routes, so /admin/games/norms is not taken for a game code. */
    public function routes(Router $r): void
    {
        $r->get('/admin/games/norms', fn(Request $q) => $this->page($q));
        $r->get('/admin/games/norms/missing', fn(Request $q) => $this->missing($q));
        $r->post('/admin/games/norms', fn(Request $q) => $this->store($q));
        $r->post('/admin/games/puzzles/import', fn(Request $q) => $this->importPuzzles($q));
        $r->post('/admin/games/{code}/norm', fn(Request $q, array $a) => $this->setByHand($q, $a['code']));
    }

    /** Counts per board size, and the panel that computes the missing norms. */
    private function page(Request $request): Response
    {
        $this->admin->requireAdmin($request);
        $rows = $this->db->all(
            "SELECT size,
                    COUNT(*) AS games,
                    SUM(norm_source = 'booklet') AS booklet,
                    SUM(norm_source = 'computed') AS computed,
                    SUM(norm_source = 'manual') AS manual,
                    SUM(fair = 0) AS unfair,
                    SUM(fair IS NULL AND norm_version IS NOT NULL) AS undecided,
                    SUM(norm_version IS NULL) AS missing
             FROM games GROUP BY size ORDER BY size",
        );
        $sizes = array_map(fn(array $row) => array_map('intval', $row), $rows);
        return $this->admin->page('admin/norms', [
            'title' => 'Norms',
            'sizes' => $sizes,
            'missing' => array_sum(array_column($sizes, 'missing')),
            'batch' => self::BATCH,
            'puzzles' => [
                'inFile' => $this->puzzlesInFile(),
                'inDb' => (int)$this->db->value("SELECT COUNT(*) FROM games WHERE type = 'Puzzle'"),
            ],
        ]);
    }

    /** The premade puzzles file (made by dev/make-puzzles.mjs). */
    private function puzzlesFile(): string
    {
        return $this->sqlDir . '/puzzles.sql';
    }

    /** How many puzzles sql/puzzles.sql holds; null when the file is not there. */
    private function puzzlesInFile(): ?int
    {
        $sql = is_file($this->puzzlesFile()) ? file_get_contents($this->puzzlesFile()) : false;
        return $sql === false ? null : substr_count($sql, "', 'Puzzle', ");
    }

    /**
     * POST /admin/games/puzzles/import: runs sql/puzzles.sql. Safe to run again: puzzles already there keep their
     * plays (only a renamed puzzle gets its name back), and a game a player already made with the same atoms stays theirs.
     */
    private function importPuzzles(Request $request): Response
    {
        $admin = $this->admin->requireAdmin($request, post: true);
        $session = $this->admin->session();
        $sql = is_file($this->puzzlesFile()) ? file_get_contents($this->puzzlesFile()) : false;
        if ($sql === false) {
            $session->flash('error', 'sql/puzzles.sql is not on the server. Upload it with the other private files.');
            return $this->admin->redirect('/admin/games/norms');
        }
        $count = fn() => (int)$this->db->value("SELECT COUNT(*) FROM games WHERE type = 'Puzzle'");
        $before = $count();
        @set_time_limit(300);
        $pdo = $this->db->pdo();
        foreach (Migrator::statements($sql) as $statement) {
            $pdo->exec($statement);
        }
        $after = $count();
        $added = $after - $before;
        $this->audit->log((string)$admin['username'], 'puzzles.import', 'sql/puzzles.sql',
            "$added added, $after puzzles now (" . substr_count($sql, "', 'Puzzle', ") . ' in the file)', $request->ip);
        $session->flash('success', $added > 0 ? "Imported $added puzzles; there are $after now." : "No new puzzles: all $after are there.");
        return $this->admin->redirect('/admin/games/norms');
    }

    /** JSON: the next games the solver never ran on, small boards first. ?max=N leaves out boards over N×N. */
    private function missing(Request $request): Response
    {
        $this->admin->requireAdmin($request);
        $max = $request->queryInt('max', Layout::MAX_SIZE, Layout::MIN_SIZE, Layout::MAX_SIZE);
        $skip = array_values(array_filter(explode(',', $request->queryString('skip')), fn($c) => $c !== '' && strlen($c) <= Layout::MAX_CODE_LENGTH));
        $skip = array_slice($skip, 0, 200);
        $skipSql = $skip === [] ? '' : ' AND code NOT IN (' . implode(',', array_fill(0, count($skip), '?')) . ')';
        $where = "norm_version IS NULL AND size <= ?$skipSql";
        $games = $this->db->all(
            "SELECT code, name, size, atoms, norm_source FROM games WHERE $where ORDER BY size, atoms, created_at LIMIT " . self::BATCH,
            [$max, ...$skip],
        );
        return self::json([
            'left' => (int)$this->db->value("SELECT COUNT(*) FROM games WHERE $where", [$max, ...$skip]),
            'games' => array_map(fn(array $g) => [
                'code' => (string)$g['code'], 'name' => (string)$g['name'], 'size' => (int)$g['size'], 'atoms' => (int)$g['atoms'],
                'kept' => self::keptNorm($g['norm_source']),
            ], $games),
        ]);
    }

    /**
     * POST /admin/games/norms, JSON { mode: "missing" | "recompute", results: [{ code, fair, normRays, norm,
     * difficulty, version }] } (computeNorm in solver.js). "missing" only fills games the solver never ran on;
     * "recompute" is one game an admin asked for again. Answers { saved, skipped }.
     */
    private function store(Request $request): Response
    {
        $admin = $this->admin->requireAdmin($request, post: true);
        $body = $request->json();
        $mode = $body['mode'] ?? null;
        $results = $body['results'] ?? null;
        if (!in_array($mode, ['missing', 'recompute'], true) || !is_array($results) || !array_is_list($results)
            || $results === [] || count($results) > ($mode === 'recompute' ? 1 : self::BATCH)) {
            throw new HttpError(400, 'Bad request', 'Send mode "missing" with 1-' . self::BATCH . ' results, or "recompute" with one.');
        }
        $checked = array_map(fn($result) => $this->checkResult($result), $results);

        $now = now();
        $saved = $this->db->transaction(function () use ($checked, $mode, $now): array {
            $saved = [];
            foreach ($checked as $r) {
                $norm = $r['fair'] === true ? $r['norm'] : null;
                // MariaDB applies SET from left to right, so norm_source is changed last and the CASEs see the old one.
                $kept = "norm_source IN ('booklet','manual')";
                $statement = $this->db->run(
                    "UPDATE games SET fair = ?, norm_rays = ?, difficulty = ?, norm_version = ?,
                            norm = CASE WHEN $kept THEN norm ELSE ? END,
                            norm_at = CASE WHEN $kept THEN norm_at WHEN ? IS NULL THEN NULL ELSE ? END,
                            norm_source = CASE WHEN $kept THEN norm_source WHEN ? IS NULL THEN NULL ELSE 'computed' END
                     WHERE code = ?" . ($mode === 'missing' ? ' AND norm_version IS NULL' : ''),
                    [$r['fair'] === null ? null : (int)$r['fair'], $r['normRays'], $r['difficulty'], $r['version'],
                        $norm, $norm, $now, $norm, $r['code']],
                );
                // "missing" always changes norm_version, so 0 rows means the game was checked in the meantime.
                if ($mode === 'recompute' || $statement->rowCount() > 0) {
                    $saved[] = $r;
                }
            }
            return $saved;
        });

        if ($saved !== []) {
            $describe = fn(array $r) => match ($r['fair']) {
                true => "fair, M {$r['normRays']}, " . ($r['kept'] ? "{$r['kept']} norm kept" : "norm {$r['norm']}") . ", difficulty {$r['difficulty']}",
                false => 'not fair',
                null => 'undecided',
            };
            if ($mode === 'recompute') {
                $this->audit->log((string)$admin['username'], 'game.norm.compute', $saved[0]['code'],
                    $describe($saved[0]) . " (solver {$saved[0]['version']})", $request->ip);
            } else {
                $fair = count(array_filter($saved, fn($r) => $r['fair'] === true));
                $unfair = count(array_filter($saved, fn($r) => $r['fair'] === false));
                $this->audit->log((string)$admin['username'], 'game.norms.compute', count($saved) . ' games',
                    "$fair fair, $unfair not fair, " . (count($saved) - $fair - $unfair) . " undecided (solver {$saved[0]['version']}): "
                    . implode(', ', array_map(fn($r) => $r['code'] . match ($r['fair']) {
                        true => $r['kept'] ? " M{$r['normRays']} ({$r['kept']} norm kept)" : "={$r['norm']}",
                        false => '=unfair',
                        null => '=?',
                    }, $saved)),
                    $request->ip);
            }
        }
        return self::json(['saved' => count($saved), 'skipped' => count($checked) - count($saved)]);
    }

    /**
     * One result from the browser, checked as far as the server can: the game exists, and the numbers fit its board.
     * @return array{code: string, fair: bool|null, normRays: int|null, norm: int|null, difficulty: int|null, version: int, kept: string|null}
     */
    private function checkResult(mixed $result): array
    {
        $bad = fn(string $why) => new HttpError(400, 'Bad result', $why);
        if (!is_array($result)) {
            throw $bad('Each result must be an object.');
        }
        $layout = is_string($result['code'] ?? null) ? Layout::tryParse($result['code']) : null;
        $game = $layout === null ? null : $this->db->one('SELECT size, norm_source FROM games WHERE code = ?', [$layout->code()]);
        if ($game === null) {
            throw $bad('Unknown game code.');
        }
        $size = (int)$game['size'];
        $kept = self::keptNorm($game['norm_source']);
        $code = $layout->code();
        $fair = $result['fair'] ?? null;
        $version = $result['version'] ?? null;
        if (!is_bool($fair) && $fair !== null || !is_int($version) || $version < 1 || $version > 999) {
            throw $bad("$code: fair must be true, false or null, and version a positive number.");
        }
        $int = fn(string $key, int $min, int $max) => is_int($result[$key] ?? null) && $result[$key] >= $min && $result[$key] <= $max;
        if ($fair === true) {
            // M is at least 1 and at most one shot per port; the norm is M times a slack over 1.
            $ports = 4 * $size;
            if (!$int('normRays', 1, $ports) || !$int('norm', (int)$result['normRays'], self::MAX_NORM) || !$int('difficulty', 1, 4)) {
                throw $bad("$code: a fair result needs normRays 1-$ports, a norm from normRays to " . self::MAX_NORM . ' and difficulty 1-4.');
            }
            return ['code' => $code, 'fair' => true, 'normRays' => $result['normRays'], 'norm' => $result['norm'],
                'difficulty' => $result['difficulty'], 'version' => $version, 'kept' => $kept];
        }
        if (($result['normRays'] ?? null) !== null || ($result['norm'] ?? null) !== null || ($result['difficulty'] ?? null) !== null) {
            throw $bad("$code: only a fair layout has a norm.");
        }
        return ['code' => $code, 'fair' => $fair, 'normRays' => null, 'norm' => null, 'difficulty' => null, 'version' => $version, 'kept' => $kept];
    }

    /** POST /admin/games/{code}/norm: set a norm by hand, or remove a hand-set one (empty field). Booklet norms stay. */
    private function setByHand(Request $request, string $code): Response
    {
        $admin = $this->admin->requireAdmin($request, post: true);
        $game = $this->admin->findGame($code);
        $back = '/admin/games/' . $game['code'];
        $session = $this->admin->session();
        if ($game['norm_source'] === 'booklet') {
            $session->flash('error', 'Booklet norms are never changed.');
            return $this->admin->redirect($back);
        }
        $text = trim($request->formString('norm'));
        if ($text === '') {
            if ($game['norm_source'] !== 'manual') {
                $session->flash('error', 'Type a norm from 1 to ' . self::MAX_NORM . '.');
                return $this->admin->redirect($back);
            }
            $this->db->run("UPDATE games SET norm = NULL, norm_source = NULL, norm_at = NULL WHERE code = ?", [$game['code']]);
            $this->audit->log((string)$admin['username'], 'game.norm.set', (string)$game['code'], "removed (was {$game['norm']})", $request->ip);
            $session->flash('success', 'Norm removed. Compute it again to get one from the solver.');
            return $this->admin->redirect($back);
        }
        $norm = filter_var($text, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_NORM]]);
        if ($norm === false) {
            $session->flash('error', 'The norm must be a whole number from 1 to ' . self::MAX_NORM . '.');
            return $this->admin->redirect($back);
        }
        $this->db->run("UPDATE games SET norm = ?, norm_source = 'manual', norm_at = ? WHERE code = ?", [$norm, now(), $game['code']]);
        $was = $game['norm'] === null ? 'none' : "{$game['norm']} ({$game['norm_source']})";
        $this->audit->log((string)$admin['username'], 'game.norm.set', (string)$game['code'], "$norm (was $was)", $request->ip);
        $session->flash('success', "Norm set to $norm.");
        return $this->admin->redirect($back);
    }

    /** "booklet" or "hand-set" when computing leaves the game's norm as it is, otherwise null. */
    public static function keptNorm(?string $source): ?string
    {
        return match ($source) {
            'booklet' => 'booklet',
            'manual' => 'hand-set',
            default => null,
        };
    }

    private static function json(mixed $data): Response
    {
        $response = Response::json($data);
        $response->headers['Cache-Control'] = 'no-store';
        return $response;
    }
}
