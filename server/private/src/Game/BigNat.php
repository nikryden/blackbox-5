<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

/**
 * Non-negative whole numbers of any size, without GMP or BCMath (the host may have neither). Only what the sized game
 * codes need (Layout): add, subtract, compare, and multiply or divide by a small number. Immutable.
 * Stored as 24-bit limbs, least significant first, so a limb times a small number never overflows.
 */
final class BigNat
{
    private const BITS = 24;
    private const MASK = (1 << self::BITS) - 1;
    /** Small factors and divisors must be below this. */
    public const SMALL = 1 << self::BITS;

    /** @param list<int> $limbs least significant first, no zero limbs at the top */
    private function __construct(private readonly array $limbs)
    {
    }

    public static function of(int $value): self
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('BigNat is never negative.');
        }
        $limbs = [];
        for (; $value > 0; $value >>= self::BITS) {
            $limbs[] = $value & self::MASK;
        }
        return new self($limbs);
    }

    public function isZero(): bool
    {
        return $this->limbs === [];
    }

    /** -1, 0 or 1. */
    public function compare(self $other): int
    {
        $a = $this->limbs;
        $b = $other->limbs;
        if (count($a) !== count($b)) {
            return count($a) <=> count($b);
        }
        for ($i = count($a) - 1; $i >= 0; $i--) {
            if ($a[$i] !== $b[$i]) {
                return $a[$i] <=> $b[$i];
            }
        }
        return 0;
    }

    public function add(self $other): self
    {
        $a = $this->limbs;
        $b = $other->limbs;
        $out = [];
        $carry = 0;
        for ($i = 0, $n = max(count($a), count($b)); $i < $n; $i++) {
            $t = ($a[$i] ?? 0) + ($b[$i] ?? 0) + $carry;
            $out[] = $t & self::MASK;
            $carry = $t >> self::BITS;
        }
        if ($carry > 0) {
            $out[] = $carry;
        }
        return new self($out);
    }

    /** This minus a number that is not larger. */
    public function sub(self $other): self
    {
        if ($this->compare($other) < 0) {
            throw new \InvalidArgumentException('BigNat is never negative.');
        }
        $a = $this->limbs;
        $b = $other->limbs;
        $out = [];
        $borrow = 0;
        foreach ($a as $i => $limb) {
            $t = $limb - ($b[$i] ?? 0) - $borrow;
            $borrow = $t < 0 ? 1 : 0;
            $out[] = $t & self::MASK;
        }
        return new self(self::trim($out));
    }

    /** This times a small number (0 to SMALL - 1). */
    public function mulSmall(int $factor): self
    {
        self::small($factor);
        $out = [];
        $carry = 0;
        foreach ($this->limbs as $limb) {
            $t = $limb * $factor + $carry;
            $out[] = $t & self::MASK;
            $carry = $t >> self::BITS;
        }
        for (; $carry > 0; $carry >>= self::BITS) {
            $out[] = $carry & self::MASK;
        }
        return new self(self::trim($out));
    }

    /** This plus a small number (0 to SMALL - 1). */
    public function addSmall(int $value): self
    {
        self::small($value);
        return $this->add(self::of($value));
    }

    /** Quotient and remainder of a division by a small number (1 to SMALL - 1). @return array{self, int} */
    public function divSmall(int $divisor): array
    {
        self::small($divisor);
        if ($divisor === 0) {
            throw new \DivisionByZeroError('Division by zero.');
        }
        $out = [];
        $rest = 0;
        for ($i = count($this->limbs) - 1; $i >= 0; $i--) {
            $t = ($rest << self::BITS) | $this->limbs[$i];
            $out[$i] = intdiv($t, $divisor);
            $rest = $t % $divisor;
        }
        ksort($out);
        return [new self(self::trim(array_values($out))), $rest];
    }

    /** Bits needed to write the number (0 for zero). */
    public function bitLength(): int
    {
        if ($this->limbs === []) {
            return 0;
        }
        $top = $this->limbs[count($this->limbs) - 1];
        return (count($this->limbs) - 1) * self::BITS + strlen(decbin($top));
    }

    /** Decimal digits, for tests and messages. */
    public function __toString(): string
    {
        if ($this->limbs === []) {
            return '0';
        }
        $digits = '';
        $v = $this;
        while (!$v->isZero()) {
            [$v, $rest] = $v->divSmall(10_000_000);
            $digits = ($v->isZero() ? (string)$rest : sprintf('%07d', $rest)) . $digits;
        }
        return $digits;
    }

    private static function small(int $value): void
    {
        if ($value < 0 || $value >= self::SMALL) {
            throw new \InvalidArgumentException("$value is not a small number.");
        }
    }

    /** @param list<int> $limbs @return list<int> */
    private static function trim(array $limbs): array
    {
        while ($limbs !== [] && $limbs[count($limbs) - 1] === 0) {
            array_pop($limbs);
        }
        return $limbs;
    }
}
