<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

/**
 * The atoms of a game, decoded from its 13-character game code exactly like BlackBox.Core.Layout.
 * Cells are 0-based (col, row) on the 8x8 board; bit index = row * 8 + col.
 */
final class Layout
{
    public const SIZE = 8;
    public const MIN_ATOMS = 1;
    public const MAX_ATOMS = 12;
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; // Crockford base32
    private const CODE_LENGTH = 13;

    /** @var array{int, int} */
    private array $mask;

    /** @var array<int, true> bit index => true */
    private array $atoms = [];

    /** @param array{int, int} $mask */
    private function __construct(array $mask)
    {
        $this->mask = $mask;
        for ($i = 0; $i < 64; $i++) {
            if (U64::bit($mask, $i)) {
                $this->atoms[$i] = true;
            }
        }
    }

    /** @param list<array{int, int}> $cells (col, row) */
    public static function fromCells(array $cells): self
    {
        $mask = [0, 0];
        foreach ($cells as [$col, $row]) {
            if (!self::onBoard($col, $row)) {
                throw new \InvalidArgumentException('Atom outside the board.');
            }
            $mask = U64::xor($mask, U64::shl([0, 1], $row * self::SIZE + $col));
        }
        return new self($mask);
    }

    /** Parses a code (ignoring case, spaces and dashes; O/I/L read as 0/1/1). Returns null if invalid. */
    public static function tryParse(string $code): ?self
    {
        $clean = strtr(strtoupper(str_replace(['-', ' '], '', $code)), ['O' => '0', 'I' => '1', 'L' => '1']);
        if (strlen($clean) !== self::CODE_LENGTH) {
            return null;
        }
        $first = strpos(self::ALPHABET, $clean[0]);
        if ($first === false || $first > 15) {
            return null;
        }
        $value = [0, $first];
        for ($i = 1; $i < self::CODE_LENGTH; $i++) {
            $digit = strpos(self::ALPHABET, $clean[$i]);
            if ($digit === false) {
                return null;
            }
            $value = U64::shl($value, 5);
            $value[1] |= $digit;
        }
        $layout = new self(self::unmix($value));
        $count = $layout->count();
        return $count >= self::MIN_ATOMS && $count <= self::MAX_ATOMS ? $layout : null;
    }

    /** The canonical 13-character code. */
    public function code(): string
    {
        $value = self::mix($this->mask);
        $chars = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $chars = self::ALPHABET[$value[1] & 31] . $chars;
            $value = U64::shr($value, 5);
        }
        return $chars;
    }

    public function count(): int
    {
        return count($this->atoms);
    }

    public function contains(int $col, int $row): bool
    {
        return self::onBoard($col, $row) && isset($this->atoms[$row * self::SIZE + $col]);
    }

    /** @return list<array{int, int}> atoms as (col, row), ordered by row then column */
    public function atoms(): array
    {
        $cells = [];
        foreach (array_keys($this->atoms) as $index) {
            $cells[] = [$index % self::SIZE, intdiv($index, self::SIZE)];
        }
        return $cells;
    }

    public static function onBoard(int $col, int $row): bool
    {
        return $col >= 0 && $col < self::SIZE && $row >= 0 && $row < self::SIZE;
    }

    /** "A1" (top-left) .. "H8" -> [col, row], or null. @return array{int, int}|null */
    public static function parseCell(string $name): ?array
    {
        if (!preg_match('/^([A-Ha-h])([1-8])$/', $name, $m)) {
            return null;
        }
        return [ord(strtoupper($m[1])) - ord('A'), (int)$m[2] - 1];
    }

    public static function cellName(int $col, int $row): string
    {
        return chr(ord('A') + $col) . ($row + 1);
    }

    /** @param array{int, int} $v @return array{int, int} */
    private static function mix(array $v): array
    {
        $v = U64::mul($v, U64::fromHex('9E3779B97F4A7C15'));
        $v = U64::rotl($v, 29);
        $v = U64::mul($v, U64::fromHex('BF58476D1CE4E5B9'));
        return U64::xor($v, U64::fromHex('5DEECE66D'));
    }

    /** @param array{int, int} $v @return array{int, int} */
    private static function unmix(array $v): array
    {
        static $invA = null, $invB = null;
        $invA ??= U64::modInverse(U64::fromHex('9E3779B97F4A7C15'));
        $invB ??= U64::modInverse(U64::fromHex('BF58476D1CE4E5B9'));
        $v = U64::xor($v, U64::fromHex('5DEECE66D'));
        $v = U64::mul($v, $invB);
        $v = U64::rotr($v, 29);
        return U64::mul($v, $invA);
    }
}
