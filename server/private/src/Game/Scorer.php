<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

/**
 * Replays a finished game to calculate its score on the server, using the same rules as
 * BlackBox.Core.GameSession: hit or reflection 1 point, detour 2, each atom not found 5.
 * A port can only be fired while it has no marker (a detour marks both its ends).
 */
final class Scorer
{
    public const HIT_COST = 1;
    public const REFLECTION_COST = 1;
    public const DETOUR_COST = 2;
    public const MISSED_ATOM_COST = 5;
    public const OUTCOMES = ['Solved', 'Failed', 'TimedOut', 'GaveUp'];

    /**
     * @param list<int> $rays ports in the order they were fired
     * @param list<string> $guesses cell names such as "B2"
     * @return array{outcome: string, score: int, raysFired: int, missed: int}
     * @throws ScoreRejected when the play could not have happened
     */
    public static function evaluate(Layout $layout, array $rays, array $guesses, string $claimedOutcome): array
    {
        if (!in_array($claimedOutcome, self::OUTCOMES, true)) {
            throw new ScoreRejected('outcome', 'Unknown outcome.');
        }

        $marked = [];
        $rayScore = 0;
        foreach ($rays as $port) {
            if ($port < 1 || $port > 32) {
                throw new ScoreRejected('rays', 'Ports are numbered 1-32.');
            }
            if (isset($marked[$port])) {
                throw new ScoreRejected('rays', "Port $port was fired after it was already used.");
            }
            $ray = RayTracer::trace($layout, $port);
            $marked[$port] = true;
            if ($ray['outcome'] === RayTracer::DETOUR) {
                $marked[$ray['exit']] = true;
                $rayScore += self::DETOUR_COST;
            } else {
                $rayScore += $ray['outcome'] === RayTracer::HIT ? self::HIT_COST : self::REFLECTION_COST;
            }
        }

        $cells = [];
        foreach ($guesses as $name) {
            $cell = Layout::parseCell($name);
            if ($cell === null) {
                throw new ScoreRejected('guesses', "'$name' is not a cell (A1-H8).");
            }
            $key = Layout::cellName(...$cell);
            if (isset($cells[$key])) {
                throw new ScoreRejected('guesses', "Cell $key is guessed twice.");
            }
            $cells[$key] = $cell;
        }
        if (count($cells) > $layout->count()) {
            throw new ScoreRejected('guesses', 'More guesses than atoms.');
        }

        $missed = 0;
        foreach ($layout->atoms() as [$col, $row]) {
            if (!isset($cells[Layout::cellName($col, $row)])) {
                $missed++;
            }
        }

        $outcome = $claimedOutcome;
        if ($claimedOutcome === 'Solved' || $claimedOutcome === 'Failed') {
            if (count($cells) !== $layout->count()) {
                throw new ScoreRejected('guesses', 'A checked game has one guess per atom.');
            }
            $outcome = $missed === 0 ? 'Solved' : 'Failed';
            if ($outcome !== $claimedOutcome) {
                throw new ScoreRejected('outcome', "The guesses give '$outcome', not '$claimedOutcome'.");
            }
        }

        return [
            'outcome' => $outcome,
            'score' => $rayScore + self::MISSED_ATOM_COST * $missed,
            'raysFired' => count($rays),
            'missed' => $missed,
        ];
    }
}
