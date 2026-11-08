<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

/**
 * Traces rays with the standard Black Box rules, exactly like BlackBox.Core.RayTracer.
 * Ports are numbered 1-32: left 1-8 (top to bottom), bottom 9-16 (left to right),
 * right 17-24 (bottom to top), top 25-32 (right to left).
 */
final class RayTracer
{
    public const HIT = 'Hit';
    public const REFLECTION = 'Reflection';
    public const DETOUR = 'Detour';

    // Directions: 0 up, 1 right, 2 down, 3 left.
    private const STEP = [[0, -1], [1, 0], [0, 1], [-1, 0]];

    /** @return array{outcome: string, exit: int|null} */
    public static function trace(Layout $layout, int $port): array
    {
        if ($port < 1 || $port > 32) {
            throw new \InvalidArgumentException('Port must be 1-32.');
        }
        [$col, $row] = self::outside($port);
        $direction = self::inward($port);
        $outsideAtStart = true;
        $size = Layout::SIZE;

        for ($step = 0; $step < $size * $size * 4 + 8; $step++) {
            [$aCol, $aRow] = [$col + self::STEP[$direction][0], $row + self::STEP[$direction][1]];
            if (Layout::onBoard($aCol, $aRow)) {
                if ($layout->contains($aCol, $aRow)) {
                    return ['outcome' => self::HIT, 'exit' => null];
                }
                $left = ($direction + 3) % 4;
                $right = ($direction + 1) % 4;
                $atomLeft = $layout->contains($aCol + self::STEP[$left][0], $aRow + self::STEP[$left][1]);
                $atomRight = $layout->contains($aCol + self::STEP[$right][0], $aRow + self::STEP[$right][1]);
                if ($atomLeft || $atomRight) {
                    if ($outsideAtStart) {
                        return ['outcome' => self::REFLECTION, 'exit' => $port];
                    }
                    $direction = match (true) {
                        $atomLeft && $atomRight => ($direction + 2) % 4,
                        $atomLeft => $right,
                        default => $left,
                    };
                    continue;
                }
            }

            [$col, $row] = [$aCol, $aRow];
            $outsideAtStart = false;
            if (!Layout::onBoard($col, $row)) {
                $exit = self::fromOutside($col, $row);
                return $exit === $port
                    ? ['outcome' => self::REFLECTION, 'exit' => $port]
                    : ['outcome' => self::DETOUR, 'exit' => $exit];
            }
        }
        throw new \LogicException('Ray did not terminate.');
    }

    private static function side(int $port): int
    {
        return intdiv($port - 1, Layout::SIZE); // 0 left, 1 bottom, 2 right, 3 top
    }

    private static function inward(int $port): int
    {
        return [1, 0, 3, 2][self::side($port)];
    }

    /** @return array{int, int} the position just outside the box */
    private static function outside(int $port): array
    {
        $offset = ($port - 1) % Layout::SIZE;
        $last = Layout::SIZE - 1;
        return match (self::side($port)) {
            0 => [-1, $offset],
            1 => [$offset, Layout::SIZE],
            2 => [Layout::SIZE, $last - $offset],
            default => [$last - $offset, -1],
        };
    }

    private static function fromOutside(int $col, int $row): int
    {
        $last = Layout::SIZE - 1;
        return match (true) {
            $col === -1 => 1 + $row,
            $row === Layout::SIZE => 9 + $col,
            $col === Layout::SIZE => 17 + ($last - $row),
            default => 25 + ($last - $col),
        };
    }
}
