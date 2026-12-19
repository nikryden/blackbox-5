<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

use BlackBox\Server\Db;

use function BlackBox\Server\iso;
use function BlackBox\Server\now;

/**
 * Rewards (badges) for signed-in players. The server is the only judge: every rule below is worked out from the
 * scores and games tables, and what a player has unlocked is kept in player_achievements. The app and the web
 * game only show what this class returns (the titles and texts come from here too).
 *
 * A badge, once unlocked, stays unlocked (also "Champion", when the lead is lost later).
 */
final class Achievements
{
    /** id => [group, title, description, goal (for a progress bar) or null]. Order = order on the Rewards page. */
    public const ALL = [
        'first-solve' => ['First steps', 'First solve', 'Solve any game.', null],
        'learner' => ['First steps', 'Learner', 'Finish the how-to-play guide.', null],
        'clean-check' => ['First steps', 'Clean check', 'Solve a game without a wrong check.', null],
        'sharp-eye' => ['Skill', 'Sharp eye', 'Solve a game using at most two rays per atom.', null],
        'speedrunner' => ['Skill', 'Speedrunner', 'Solve a game in under a minute.', null],
        'under-pressure' => ['Skill', 'Under pressure', 'Solve a timed game with 10 seconds or less left.', null],
        'big-box' => ['Skill', 'Big box', 'Solve a game with 8 atoms.', null],
        // Board sizes (web only for now: the app plays 8×8 games).
        'wide-board' => ['Skill', 'Wide board', 'Solve a game on a 10×10 board or bigger.', null],
        'huge-board' => ['Skill', 'Huge board', 'Solve a game on a 12×12 board or bigger.', null],
        'giant-board' => ['Skill', 'Giant board', 'Solve a 15×15 game.', null],
        'solver-1' => ['Persistence', 'Solver I', 'Solve 10 different games.', 10],
        'solver-2' => ['Persistence', 'Solver II', 'Solve 50 different games.', 50],
        'solver-3' => ['Persistence', 'Solver III', 'Solve 200 different games.', 200],
        'explorer' => ['Persistence', 'Explorer', 'Solve games with 3, 4, 5, 6, 7 and 8 atoms.', 6],
        'board-collector' => ['Persistence', 'Board collector', 'Solve games on 5 different board sizes.', 5],
        'library-clearer' => ['Persistence', 'Library clearer', 'Solve every online game (at least 10 games).', null],
        'streak-1' => ['Persistence', 'Streak I', 'Play on 3 days in a row.', 3],
        'streak-2' => ['Persistence', 'Streak II', 'Play on 7 days in a row.', 7],
        'streak-3' => ['Persistence', 'Streak III', 'Play on 30 days in a row.', 30],
        'challenger' => ['Competition', 'Challenger', "Beat another player's score on a game.", null],
        'leader' => ['Competition', 'Leader', 'Take first place on a game from another player.', null],
        'champion-1' => ['Competition', 'Champion I', 'Lead a game.', 1],
        'champion-2' => ['Competition', 'Champion II', 'Lead 10 games at the same time.', 10],
        'champion-3' => ['Competition', 'Champion III', 'Lead 50 games at the same time.', 50],
        'record-breaker' => ['Competition', 'Record breaker', 'Set the record on a game at least 5 players have solved.', null],
        'game-maker' => ['Creator', 'Game maker', 'Create a game.', null],
        'architect-1' => ['Creator', 'Architect I', 'Create 5 games.', 5],
        'architect-2' => ['Creator', 'Architect II', 'Create 20 games.', 20],
        'architect-3' => ['Creator', 'Architect III', 'Create 50 games.', 50],
        'crowd-pleaser' => ['Creator', 'Crowd pleaser', 'Another player solves a game you made.', null],
        'hit-maker' => ['Creator', 'Hit maker', '10 different players play a game you made.', 10],
    ];

    /** Unlocked by the player's client (POST /achievements/guide), not worked out from the scores. */
    public const REPORTED = ['learner'];

    /** Fewest games on the server before "Library clearer" can be earned. */
    private const CLEARER_MIN_GAMES = 10;

    /**
     * Works out every rule for one player.
     * @return array<string, array{unlocked: bool, progress: int|null}> id => state (REPORTED ones are never unlocked here)
     */
    public static function evaluate(Db $db, string $playerId): array
    {
        $s = $db->one(
            "SELECT
                COUNT(DISTINCT CASE WHEN s.outcome = 'Solved' THEN s.game_code END) AS games_solved,
                COALESCE(MAX(s.outcome = 'Solved' AND s.score = s.rays_fired), 0) AS clean,
                COALESCE(MAX(s.outcome = 'Solved' AND s.rays_fired <= g.atoms * 2), 0) AS sharp,
                COALESCE(MAX(s.outcome = 'Solved' AND s.game_time_ms < 60000), 0) AS speed,
                COALESCE(MAX(s.outcome = 'Solved' AND s.time_limit_s IS NOT NULL AND s.time_limit_s * 1000 - s.game_time_ms <= 10000), 0) AS pressure,
                COALESCE(MAX(s.outcome = 'Solved' AND g.atoms = 8), 0) AS big_box,
                COUNT(DISTINCT CASE WHEN s.outcome = 'Solved' AND g.atoms BETWEEN 3 AND 8 THEN g.atoms END) AS sizes,
                COALESCE(MAX(s.outcome = 'Solved' AND g.size >= 10), 0) AS wide_board,
                COALESCE(MAX(s.outcome = 'Solved' AND g.size >= 12), 0) AS huge_board,
                COALESCE(MAX(s.outcome = 'Solved' AND g.size >= 15), 0) AS giant_board,
                COUNT(DISTINCT CASE WHEN s.outcome = 'Solved' THEN g.size END) AS board_sizes
             FROM scores s JOIN games g ON g.code = s.game_code
             WHERE s.player_id = ?",
            [$playerId],
        ) ?? [];
        $solved = (int)($s['games_solved'] ?? 0);
        $totalGames = (int)$db->value('SELECT COUNT(*) FROM games');

        // Each of the player's solves against the best solve before it (the record it had to beat).
        $solves = $db->all(
            "SELECT s.score, s.game_time_ms, b.player_id AS best_player, b.score AS best_score, b.game_time_ms AS best_time,
                (SELECT COUNT(DISTINCT o.player_id) FROM scores o
                 WHERE o.game_code = s.game_code AND o.outcome = 'Solved' AND o.id < s.id AND o.player_id <> s.player_id) AS others_before
             FROM scores s
             LEFT JOIN scores b ON b.id = (
                 SELECT o.id FROM scores o WHERE o.game_code = s.game_code AND o.outcome = 'Solved' AND o.id < s.id
                 ORDER BY o.score, o.game_time_ms, o.id LIMIT 1)
             WHERE s.player_id = ? AND s.outcome = 'Solved'",
            [$playerId],
        );
        $leader = false;
        $recordBreaker = false;
        foreach ($solves as $r) {
            $beatsBest = $r['best_score'] === null || self::better($r['score'], $r['game_time_ms'], $r['best_score'], $r['best_time']);
            if ($beatsBest && $r['best_player'] !== null && $r['best_player'] !== $playerId) {
                $leader = true;
            }
            if ($beatsBest && (int)$r['others_before'] >= 4) {
                $recordBreaker = true;
            }
        }
        $challenger = (bool)$db->value(
            "SELECT EXISTS (SELECT 1 FROM scores s
                JOIN scores o ON o.game_code = s.game_code AND o.player_id <> s.player_id AND o.outcome = 'Solved' AND o.id < s.id
                WHERE s.player_id = ? AND s.outcome = 'Solved'
                  AND (s.score < o.score OR (s.score = o.score AND s.game_time_ms < o.game_time_ms)))",
            [$playerId],
        );
        $leads = (int)$db->value(
            "SELECT COUNT(*) FROM (
                SELECT player_id, ROW_NUMBER() OVER (PARTITION BY game_code ORDER BY score, game_time_ms, id) AS rn
                FROM scores WHERE outcome = 'Solved') ranked
             WHERE rn = 1 AND player_id = ?",
            [$playerId],
        );

        $created = (int)$db->value("SELECT COUNT(*) FROM games WHERE created_by = ? AND type = 'Created'", [$playerId]);
        $crowd = (bool)$db->value(
            "SELECT EXISTS (SELECT 1 FROM scores o JOIN games g ON g.code = o.game_code
                WHERE g.created_by = ? AND o.player_id <> g.created_by AND o.outcome = 'Solved')",
            [$playerId],
        );
        $fans = (int)$db->value(
            'SELECT COALESCE(MAX(n), 0) FROM (
                SELECT COUNT(DISTINCT o.player_id) AS n FROM scores o JOIN games g ON g.code = o.game_code
                WHERE g.created_by = ? AND o.player_id <> g.created_by GROUP BY g.code) per_game',
            [$playerId],
        );

        $streak = self::longestStreak(array_column($db->all(
            'SELECT DISTINCT DATE(COALESCE(played_at, added_at)) AS d FROM scores WHERE player_id = ? ORDER BY d',
            [$playerId],
        ), 'd'));

        $flag = static fn(bool $on) => ['unlocked' => $on, 'progress' => null];
        $count = static fn(int $value, int $goal) => ['unlocked' => $value >= $goal, 'progress' => min($value, $goal)];
        return [
            'first-solve' => $flag($solved > 0),
            'learner' => $flag(false),
            'clean-check' => $flag((bool)($s['clean'] ?? false)),
            'sharp-eye' => $flag((bool)($s['sharp'] ?? false)),
            'speedrunner' => $flag((bool)($s['speed'] ?? false)),
            'under-pressure' => $flag((bool)($s['pressure'] ?? false)),
            'big-box' => $flag((bool)($s['big_box'] ?? false)),
            'wide-board' => $flag((bool)($s['wide_board'] ?? false)),
            'huge-board' => $flag((bool)($s['huge_board'] ?? false)),
            'giant-board' => $flag((bool)($s['giant_board'] ?? false)),
            'solver-1' => $count($solved, 10),
            'solver-2' => $count($solved, 50),
            'solver-3' => $count($solved, 200),
            'explorer' => $count((int)($s['sizes'] ?? 0), 6),
            'board-collector' => $count((int)($s['board_sizes'] ?? 0), 5),
            'library-clearer' => $flag($totalGames >= self::CLEARER_MIN_GAMES && $solved >= $totalGames),
            'streak-1' => $count($streak, 3),
            'streak-2' => $count($streak, 7),
            'streak-3' => $count($streak, 30),
            'challenger' => $flag($challenger),
            'leader' => $flag($leader),
            'champion-1' => $count($leads, 1),
            'champion-2' => $count($leads, 10),
            'champion-3' => $count($leads, 50),
            'record-breaker' => $flag($recordBreaker),
            'game-maker' => $flag($created > 0),
            'architect-1' => $count($created, 5),
            'architect-2' => $count($created, 20),
            'architect-3' => $count($created, 50),
            'crowd-pleaser' => $flag($crowd),
            'hit-maker' => $count($fans, 10),
        ];
    }

    /**
     * Stores the badges a signed-in player has newly earned (unseen, so the player gets an "Unlocked" banner).
     * The first time a player is checked, everything found is stored as already seen: it was earned before rewards
     * existed. So call this before an action (a score, a new game) as well as after it: the first call does that
     * quiet catch-up, the second finds what the action itself earned. Players without an account earn nothing.
     * @return list<string> the ids unlocked now (empty on the quiet first check)
     */
    public static function award(Db $db, string $playerId): array
    {
        $player = $db->one('SELECT id, user_id, achievements_checked_at FROM players WHERE id = ?', [$playerId]);
        if ($player === null || $player['user_id'] === null) {
            return [];
        }
        $have = array_flip(array_column($db->all('SELECT achievement FROM player_achievements WHERE player_id = ?', [$playerId]), 'achievement'));
        $first = $player['achievements_checked_at'] === null;
        $now = now();
        $new = [];
        foreach (self::evaluate($db, $playerId) as $id => $state) {
            if ($state['unlocked'] && !isset($have[$id])) {
                $db->run(
                    'INSERT IGNORE INTO player_achievements (player_id, achievement, unlocked_at, seen_at) VALUES (?, ?, ?, ?)',
                    [$playerId, $id, $now, $first ? $now : null],
                );
                $new[] = $id;
            }
        }
        if ($first) {
            $db->run('UPDATE players SET achievements_checked_at = ? WHERE id = ?', [$now, $playerId]);
            return [];
        }
        return $new;
    }

    /** Unlocks a badge the client reports (the guide). @return list<string> ['learner'] when new, else [] */
    public static function report(Db $db, string $playerId, string $id): array
    {
        if (!in_array($id, self::REPORTED, true)) {
            throw new \InvalidArgumentException("Not a reported badge: $id");
        }
        $inserted = $db->run(
            'INSERT IGNORE INTO player_achievements (player_id, achievement, unlocked_at, seen_at) VALUES (?, ?, ?, NULL)',
            [$playerId, $id, now()],
        )->rowCount();
        return $inserted > 0 ? [$id] : [];
    }

    /**
     * Every badge with the player's state, in page order. Seen flags are included only for the player themselves.
     * @return list<array<string, mixed>>
     */
    public static function listFor(Db $db, string $playerId, bool $own): array
    {
        $rows = [];
        foreach ($db->all('SELECT achievement, unlocked_at, seen_at FROM player_achievements WHERE player_id = ?', [$playerId]) as $row) {
            $rows[$row['achievement']] = $row;
        }
        $state = self::evaluate($db, $playerId);
        $items = [];
        foreach (self::ALL as $id => [$group, $title, $description, $goal]) {
            $row = $rows[$id] ?? null;
            $item = self::json($id) + [
                'unlocked' => $row !== null,
                'unlockedAt' => iso($row['unlocked_at'] ?? null),
                'progress' => $row !== null ? $goal : $state[$id]['progress'],
                'goal' => $goal,
            ];
            if ($own) {
                $item['seen'] = $row === null || $row['seen_at'] !== null;
            }
            $items[] = $item;
        }
        return $items;
    }

    /** Every badge, none unlocked: what guests see. @return list<array<string, mixed>> */
    public static function catalog(): array
    {
        $items = [];
        foreach (self::ALL as $id => [, , , $goal]) {
            $items[] = self::json($id) + ['unlocked' => false, 'unlockedAt' => null, 'progress' => $goal === null ? null : 0, 'goal' => $goal];
        }
        return $items;
    }

    /** The badges the player has not been shown yet, oldest first. @return list<array<string, mixed>> */
    public static function unseen(Db $db, string $playerId): array
    {
        $ids = array_column($db->all(
            'SELECT achievement FROM player_achievements WHERE player_id = ? AND seen_at IS NULL ORDER BY unlocked_at, achievement',
            [$playerId],
        ), 'achievement');
        return array_values(array_map(self::json(...), array_filter($ids, fn(string $id) => isset(self::ALL[$id]))));
    }

    /** Marks badges as shown (all unseen ones when $ids is null). */
    public static function markSeen(Db $db, string $playerId, ?array $ids): void
    {
        if ($ids === null) {
            $db->run('UPDATE player_achievements SET seen_at = ? WHERE player_id = ? AND seen_at IS NULL', [now(), $playerId]);
            return;
        }
        foreach ($ids as $id) {
            $db->run('UPDATE player_achievements SET seen_at = ? WHERE player_id = ? AND achievement = ? AND seen_at IS NULL', [now(), $playerId, $id]);
        }
    }

    /** The badge's own fields. @return array<string, mixed> */
    public static function json(string $id): array
    {
        [$group, $title, $description] = self::ALL[$id];
        return ['id' => $id, 'group' => $group, 'title' => $title, 'description' => $description];
    }

    /** Lower score wins; ties go to the faster play. */
    private static function better(mixed $score, mixed $timeMs, mixed $otherScore, mixed $otherTimeMs): bool
    {
        return (int)$score < (int)$otherScore || ((int)$score === (int)$otherScore && (int)$timeMs < (int)$otherTimeMs);
    }

    /** Longest run of consecutive days. @param list<string> $days sorted 'Y-m-d' */
    public static function longestStreak(array $days): int
    {
        $best = 0;
        $run = 0;
        $previous = null;
        foreach ($days as $day) {
            $t = strtotime($day . ' 00:00:00 UTC');
            $run = $previous !== null && $t - $previous === 86400 ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $t;
        }
        return $best;
    }
}
