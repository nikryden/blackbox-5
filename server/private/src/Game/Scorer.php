<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

/**
 * Replays a finished game to calculate its score on the server, using the same rules as
 * BlackBox.Core.GameSession: every ray fired 1 point, every wrong atom at a check 5 (the game goes on),
 * and 5 per atom not found when the game ends unsolved. A port can only be fired while it has no marker
 * (a detour marks both its ends). Any board size: 8x8 is the app's, the web game also has 6x6 to 15x15.
 */
final class Scorer
{
    public const RAY_COST = 1;
    public const WRONG_ATOM_COST = 5;
    public const MISSED_ATOM_COST = 5;
    /** 'Failed' (a check that ended the game) only comes from older app versions. */
    public const OUTCOMES = ['Solved', 'Failed', 'TimedOut', 'GaveUp'];

    /**
     * @param list<int> $rays ports in the order they were fired
     * @param list<string> $guesses the final guesses, cell names such as "B2"
     * @param list<list<string>> $checks the guesses of every check that had wrong atoms
     * @return array{outcome: string, score: int, raysFired: int, missed: int, wrongAtoms: int}
     * @throws ScoreRejected when the play could not have happened
     */
    public static function evaluate(Layout $layout, array $rays, array $guesses, string $claimedOutcome, array $checks = []): array
    {
        if (!in_array($claimedOutcome, self::OUTCOMES, true)) {
            throw new ScoreRejected('outcome', 'Unknown outcome.');
        }

        $size = $layout->size();
        $ports = 4 * $size;
        $marked = [];
        $rayScore = 0;
        foreach ($rays as $port) {
            if ($port < 1 || $port > $ports) {
                throw new ScoreRejected('rays', "Ports are numbered 1-$ports.");
            }
            if (isset($marked[$port])) {
                throw new ScoreRejected('rays', "Port $port was fired after it was already used.");
            }
            $ray = RayTracer::trace($layout, $port);
            $marked[$port] = true;
            if ($ray['outcome'] === RayTracer::DETOUR) {
                $marked[$ray['exit']] = true;
            }
            $rayScore += self::RAY_COST;
        }

        $wrongAtoms = 0;
        foreach ($checks as $i => $check) {
            $checked = self::cells($check, 'checks', $size);
            if (count($checked) !== $layout->count()) {
                throw new ScoreRejected('checks', 'A check has one guess per atom.');
            }
            $wrong = count(array_filter($checked, fn($c) => !$layout->contains(...$c)));
            if ($wrong === 0) {
                throw new ScoreRejected('checks', 'Check ' . ($i + 1) . ' was right, so the game would have ended there.');
            }
            $wrongAtoms += $wrong;
        }

        $cells = self::cells($guesses, 'guesses', $size);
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
            'score' => $rayScore + self::WRONG_ATOM_COST * $wrongAtoms + self::MISSED_ATOM_COST * $missed,
            'raysFired' => count($rays),
            'missed' => $missed,
            'wrongAtoms' => $wrongAtoms,
        ];
    }

    /**
     * @param list<mixed> $names cell names such as "B2"
     * @return array<string, array{int, int}> cell name => (col, row)
     */
    private static function cells(array $names, string $field, int $size): array
    {
        $cells = [];
        foreach ($names as $name) {
            $cell = is_string($name) ? Layout::parseCell($name, $size) : null;
            if ($cell === null) {
                $last = Layout::cellName($size - 1, $size - 1);
                throw new ScoreRejected($field, "'" . (is_scalar($name) ? $name : '?') . "' is not a cell (A1-$last).");
            }
            $key = Layout::cellName(...$cell);
            if (isset($cells[$key])) {
                throw new ScoreRejected($field, "Cell $key is guessed twice.");
            }
            $cells[$key] = $cell;
        }
        return $cells;
    }
}
