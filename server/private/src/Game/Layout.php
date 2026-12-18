<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

/**
 * The atoms of a game, decoded from its game code exactly like BlackBox.Core.Layout and the web game's layout.js.
 * Cells are 0-based (col, row); cell index = row * size + col.
 *
 * Classic 8x8 boards (the app's): the code is the 64-bit atom mask, scrambled with a reversible mix, 13 characters.
 * Other sizes, 6x6 to 15x15 (web only, docs/plan-web-game.md), have a longer code the app rejects:
 * size, atom count, payload (the atoms' rank among all sets of that many cells, scrambled), check character.
 * server/public/assets/js/core/layout.js makes the same codes; private/tests/fixtures-sizes.json checks both.
 */
final class Layout
{
    /** The classic board, the only size the app plays. */
    public const SIZE = 8;
    public const MIN_SIZE = 6;
    public const MAX_SIZE = 15;
    public const MIN_ATOMS = 1;
    /** Most atoms on the classic 8x8 board (the app's limit too). */
    public const MAX_ATOMS = 12;
    /** Most atoms on any board. */
    public const MAX_ATOMS_ANY = 20;
    /** Longest code (15x15 with 20 atoms): sized codes are 14-22 characters. */
    public const MAX_CODE_LENGTH = 22;
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; // Crockford base32
    private const CODE_LENGTH = 13;
    private const MIN_PAYLOAD = 11; // sized codes: 2 + 11 + 1 = 14 characters or more

    /** @var array<int, true> cell index => true, in index order */
    private array $atoms = [];

    /** @param list<int> $indexes cell indexes on an n x n board */
    private function __construct(private readonly int $size, array $indexes)
    {
        sort($indexes);
        foreach ($indexes as $index) {
            $this->atoms[$index] = true;
        }
    }

    public static function isBoardSize(int $n): bool
    {
        return $n >= self::MIN_SIZE && $n <= self::MAX_SIZE;
    }

    /** Most atoms an n x n game may have: a fifth of the cells, at most 20 (12 on 8x8). */
    public static function maxAtoms(int $n = self::SIZE): int
    {
        return min(self::MAX_ATOMS_ANY, intdiv($n * $n, 5));
    }

    /** @param list<array{int, int}> $cells (col, row) */
    public static function fromCells(array $cells, int $size = self::SIZE): self
    {
        if (!self::isBoardSize($size)) {
            throw new \InvalidArgumentException("Board size $size is not supported.");
        }
        $indexes = [];
        foreach ($cells as [$col, $row]) {
            if (!self::onBoard($col, $row, $size)) {
                throw new \InvalidArgumentException('Atom outside the board.');
            }
            $indexes[$row * $size + $col] = $row * $size + $col;
        }
        return new self($size, array_values($indexes));
    }

    /** Parses a code (ignoring case, spaces and dashes; O/I/L read as 0/1/1). Returns null if invalid. */
    public static function tryParse(string $code): ?self
    {
        $clean = strtr(strtoupper(str_replace(['-', ' '], '', $code)), ['O' => '0', 'I' => '1', 'L' => '1']);
        if (strlen($clean) > self::CODE_LENGTH) {
            return self::parseSized($clean);
        }
        if (strlen($clean) !== self::CODE_LENGTH) {
            return null;
        }
        // The first character only carries the top 64 - 12*5 = 4 bits.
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
        $mask = self::unmix($value);
        $indexes = [];
        for ($i = 0; $i < 64; $i++) {
            if (U64::bit($mask, $i)) {
                $indexes[] = $i;
            }
        }
        $count = count($indexes);
        return $count >= self::MIN_ATOMS && $count <= self::MAX_ATOMS ? new self(self::SIZE, $indexes) : null;
    }

    /** The board size a code is for (8 for classic codes), or null if it cannot be a code. Cheap: does not check it. */
    public static function sizeOfCode(string $code): ?int
    {
        if (strlen($code) === self::CODE_LENGTH) {
            return self::SIZE;
        }
        $n = $code === '' ? false : strpos(self::ALPHABET, strtoupper($code[0]));
        return strlen($code) > self::CODE_LENGTH && $n !== false && self::isBoardSize($n) ? $n : null;
    }

    /** The canonical code without separators: 13 characters on 8x8, 14-22 on other sizes. */
    public function code(): string
    {
        if ($this->size !== self::SIZE) {
            return $this->sizedCode();
        }
        $mask = [0, 0];
        foreach (array_keys($this->atoms) as $index) {
            $mask = U64::xor($mask, U64::shl([0, 1], $index));
        }
        $value = self::mix($mask);
        $chars = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $chars = self::ALPHABET[$value[1] & 31] . $chars;
            $value = U64::shr($value, 5);
        }
        return $chars;
    }

    public function size(): int
    {
        return $this->size;
    }

    /** True for the classic 8x8 board (the app can play it). */
    public function isClassic(): bool
    {
        return $this->size === self::SIZE;
    }

    public function count(): int
    {
        return count($this->atoms);
    }

    public function contains(int $col, int $row): bool
    {
        return self::onBoard($col, $row, $this->size) && isset($this->atoms[$row * $this->size + $col]);
    }

    /** @return list<array{int, int}> atoms as (col, row), ordered by row then column */
    public function atoms(): array
    {
        $cells = [];
        foreach (array_keys($this->atoms) as $index) {
            $cells[] = [$index % $this->size, intdiv($index, $this->size)];
        }
        return $cells;
    }

    public static function onBoard(int $col, int $row, int $size = self::SIZE): bool
    {
        return $col >= 0 && $col < $size && $row >= 0 && $row < $size;
    }

    /** "A1" (top-left) .. "H8" on 8x8, .. "O15" on 15x15 -> [col, row], or null. @return array{int, int}|null */
    public static function parseCell(string $name, int $size = self::SIZE): ?array
    {
        if (!preg_match('/^([A-Za-z])([1-9][0-9]?)$/', $name, $m)) {
            return null;
        }
        $cell = [ord(strtoupper($m[1])) - ord('A'), (int)$m[2] - 1];
        return self::onBoard($cell[0], $cell[1], $size) ? $cell : null;
    }

    public static function cellName(int $col, int $row): string
    {
        return chr(ord('A') + $col) . ($row + 1);
    }

    // ----- sized codes (see layout.js, which they must match) -----

    /** n choose k (memoised). */
    public static function choose(int $n, int $k): BigNat
    {
        static $memo = [];
        if ($k < 0 || $k > $n) {
            return BigNat::of(0);
        }
        $key = $n * 64 + $k;
        if (!isset($memo[$key])) {
            $v = BigNat::of(1);
            for ($i = 1; $i <= $k; $i++) {
                $v = $v->mulSmall($n - $k + $i)->divSmall($i)[0];
            }
            $memo[$key] = $v;
        }
        return $memo[$key];
    }

    private function sizedCode(): string
    {
        $n = $this->size;
        $k = $this->count();
        $p = self::payloadLength($n, $k);
        // Rank of the sorted cell indexes among all sets of k cells (combinatorial number system).
        $value = BigNat::of(0);
        foreach (array_keys($this->atoms) as $i => $index) {
            $value = $value->add(self::choose($index, $i + 1));
        }
        $digits = array_fill(0, $p, 0);
        for ($i = $p - 1; $i >= 0; $i--) {
            [$value, $digits[$i]] = $value->divSmall(32);
        }
        $values = [$n, $k, ...self::scramble($digits, self::stream($n, $k, $p))];
        $values[] = self::checkDigit($values);
        return implode('', array_map(fn(int $v) => self::ALPHABET[$v], $values));
    }

    private static function parseSized(string $clean): ?self
    {
        $values = [];
        foreach (str_split($clean) as $ch) {
            $v = strpos(self::ALPHABET, $ch);
            if ($v === false) {
                return null;
            }
            $values[] = $v;
        }
        [$n, $k] = $values;
        if (!self::isBoardSize($n) || $n === self::SIZE || $k < self::MIN_ATOMS || $k > self::maxAtoms($n)) {
            return null;
        }
        $p = self::payloadLength($n, $k);
        if (count($values) !== $p + 3 || self::checkDigit(array_slice($values, 0, -1)) !== $values[$p + 2]) {
            return null;
        }
        $value = BigNat::of(0);
        foreach (self::unscramble(array_slice($values, 2, $p), self::stream($n, $k, $p)) as $digit) {
            $value = $value->mulSmall(32)->addSmall($digit);
        }
        $cells = $n * $n;
        if ($value->compare(self::choose($cells, $k)) >= 0) {
            return null;
        }
        // Unrank: the largest c with C(c, i) <= value, for i = k .. 1.
        $indexes = [];
        $c = $cells - 1;
        for ($i = $k; $i >= 1; $i--) {
            while (self::choose($c, $i)->compare($value) > 0) {
                $c--;
            }
            $indexes[] = $c;
            $value = $value->sub(self::choose($c, $i));
            $c--;
        }
        return new self($n, $indexes);
    }

    /** Payload characters for k atoms on an n x n board. */
    private static function payloadLength(int $n, int $k): int
    {
        $bits = self::choose($n * $n, $k)->sub(BigNat::of(1))->bitLength();
        return max(self::MIN_PAYLOAD, intdiv($bits + 4, 5));
    }

    /** 2 * length 5-bit values from xorshift32, seeded by size and atom count. @return list<int> */
    private static function stream(int $n, int $k, int $length): array
    {
        $x = (($n * 64 + $k) * 0x9E3779B1) & 0xFFFFFFFF;
        if ($x === 0) {
            $x = 1;
        }
        $out = [];
        for ($i = 0; $i < 2 * $length; $i++) {
            $x ^= ($x << 13) & 0xFFFFFFFF;
            $x ^= $x >> 17;
            $x ^= ($x << 5) & 0xFFFFFFFF;
            $out[] = $x & 31;
        }
        return $out;
    }

    /**
     * Spreads every change over all digits: a forward and a backward running sum, each with its own stream.
     * @param list<int> $digits @param list<int> $s @return list<int>
     */
    private static function scramble(array $digits, array $s): array
    {
        $p = count($digits);
        $d = $digits;
        for ($i = 0, $prev = 0; $i < $p; $i++) {
            $prev = $d[$i] = ($d[$i] + $prev + $s[$i]) & 31;
        }
        for ($i = $p - 1, $prev = 0; $i >= 0; $i--) {
            $prev = $d[$i] = ($d[$i] + $prev + $s[$p + $i]) & 31;
        }
        return $d;
    }

    /** @param list<int> $digits @param list<int> $s @return list<int> */
    private static function unscramble(array $digits, array $s): array
    {
        $p = count($digits);
        $mid = [];
        for ($i = 0; $i < $p; $i++) {
            $mid[$i] = ($digits[$i] - ($i + 1 < $p ? $digits[$i + 1] : 0) - $s[$p + $i]) & 31;
        }
        $d = [];
        for ($i = 0; $i < $p; $i++) {
            $d[$i] = ($mid[$i] - ($i > 0 ? $mid[$i - 1] : 0) - $s[$i]) & 31;
        }
        return $d;
    }

    /** Check character over the values before it; odd weights catch any single wrong character. @param list<int> $values */
    private static function checkDigit(array $values): int
    {
        $sum = 0;
        foreach ($values as $i => $v) {
            $sum += (2 * $i + 1) * $v;
        }
        return $sum & 31;
    }

    // ----- classic codes -----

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
