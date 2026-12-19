<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

/**
 * Traces rays with the standard Black Box rules, exactly like BlackBox.Core.RayTracer and the web game's raytracer.js.
 * Ports on an n x n board are numbered 1 to 4n counter-clockwise: left 1..n (top to bottom), bottom n+1..2n (left to
 * right), right 2n+1..3n (bottom to top), top 3n+1..4n (right to left). On 8x8: 1-8, 9-16, 17-24, 25-32.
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
        $size = $layout->size();
        if ($port < 1 || $port > 4 * $size) {
            throw new \InvalidArgumentException('Port must be 1-' . 4 * $size . '.');
        }
        [$col, $row] = self::outside($port, $size);
        $direction = self::inward($port, $size);
        $outsideAtStart = true;

        for ($step = 0; $step < $size * $size * 4 + 8; $step++) {
            [$aCol, $aRow] = [$col + self::STEP[$direction][0], $row + self::STEP[$direction][1]];
            if (Layout::onBoard($aCol, $aRow, $size)) {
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
            if (!Layout::onBoard($col, $row, $size)) {
                $exit = self::fromOutside($col, $row, $size);
                return $exit === $port
                    ? ['outcome' => self::REFLECTION, 'exit' => $port]
                    : ['outcome' => self::DETOUR, 'exit' => $exit];
            }
        }
        throw new \LogicException('Ray did not terminate.');
    }

    private static function side(int $port, int $size): int
    {
        return intdiv($port - 1, $size); // 0 left, 1 bottom, 2 right, 3 top
    }

    private static function inward(int $port, int $size): int
    {
        return [1, 0, 3, 2][self::side($port, $size)];
    }

    /** @return array{int, int} the position just outside the box */
    private static function outside(int $port, int $size): array
    {
        $offset = ($port - 1) % $size;
        $last = $size - 1;
        return match (self::side($port, $size)) {
            0 => [-1, $offset],
            1 => [$offset, $size],
            2 => [$size, $last - $offset],
            default => [$last - $offset, -1],
        };
    }

    private static function fromOutside(int $col, int $row, int $size): int
    {
        $last = $size - 1;
        return match (true) {
            $col === -1 => 1 + $row,
            $row === $size => $size + 1 + $col,
            $col === $size => 2 * $size + 1 + ($last - $row),
            default => 3 * $size + 1 + ($last - $col),
        };
    }
}
