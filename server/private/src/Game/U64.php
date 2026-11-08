<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

/**
 * Unsigned 64-bit arithmetic (mod 2^64) without GMP. PHP integers are signed and overflow to float,
 * so values are kept as two 32-bit halves [hi, lo]; multiplication works on 16-bit limbs.
 */
final class U64
{
    /** @return array{int, int} */
    public static function fromHex(string $hex): array
    {
        $hex = str_pad(strtolower($hex), 16, '0', STR_PAD_LEFT);
        return [(int)hexdec(substr($hex, 0, 8)), (int)hexdec(substr($hex, 8, 8))];
    }

    /** @param array{int, int} $v */
    public static function toHex(array $v): string
    {
        return sprintf('%08x%08x', $v[0], $v[1]);
    }

    /** @param array{int, int} $a @param array{int, int} $b @return array{int, int} */
    public static function xor(array $a, array $b): array
    {
        return [$a[0] ^ $b[0], $a[1] ^ $b[1]];
    }

    /** @param array{int, int} $a @param array{int, int} $b @return array{int, int} */
    public static function add(array $a, array $b): array
    {
        $lo = $a[1] + $b[1];
        $hi = ($a[0] + $b[0] + ($lo >> 32)) & 0xFFFFFFFF;
        return [$hi, $lo & 0xFFFFFFFF];
    }

    /** Two's complement negation. @param array{int, int} $a @return array{int, int} */
    public static function neg(array $a): array
    {
        return self::add([~$a[0] & 0xFFFFFFFF, ~$a[1] & 0xFFFFFFFF], [0, 1]);
    }

    /** @param array{int, int} $a @param array{int, int} $b @return array{int, int} */
    public static function mul(array $a, array $b): array
    {
        $x = [$a[1] & 0xFFFF, $a[1] >> 16, $a[0] & 0xFFFF, $a[0] >> 16];
        $y = [$b[1] & 0xFFFF, $b[1] >> 16, $b[0] & 0xFFFF, $b[0] >> 16];
        $r = [0, 0, 0, 0];
        for ($i = 0; $i < 4; $i++) {
            $carry = 0;
            for ($j = 0; $i + $j < 4; $j++) {
                $t = $r[$i + $j] + $x[$i] * $y[$j] + $carry;
                $r[$i + $j] = $t & 0xFFFF;
                $carry = $t >> 16;
            }
        }
        return [($r[3] << 16) | $r[2], ($r[1] << 16) | $r[0]];
    }

    /** @param array{int, int} $v @return array{int, int} */
    public static function rotl(array $v, int $n): array
    {
        $n &= 63;
        [$hi, $lo] = $v;
        if ($n >= 32) {
            [$hi, $lo] = [$lo, $hi];
            $n -= 32;
        }
        if ($n === 0) {
            return [$hi, $lo];
        }
        return [
            (($hi << $n) | ($lo >> (32 - $n))) & 0xFFFFFFFF,
            (($lo << $n) | ($hi >> (32 - $n))) & 0xFFFFFFFF,
        ];
    }

    /** @param array{int, int} $v @return array{int, int} */
    public static function rotr(array $v, int $n): array
    {
        return self::rotl($v, 64 - ($n & 63));
    }

    /** @param array{int, int} $v @return array{int, int} */
    public static function shl(array $v, int $n): array
    {
        if ($n >= 32) {
            return [($v[1] << ($n - 32)) & 0xFFFFFFFF, 0];
        }
        return [(($v[0] << $n) | ($v[1] >> (32 - $n))) & 0xFFFFFFFF, ($v[1] << $n) & 0xFFFFFFFF];
    }

    /** @param array{int, int} $v @return array{int, int} */
    public static function shr(array $v, int $n): array
    {
        if ($n >= 32) {
            return [0, $v[0] >> ($n - 32)];
        }
        return [$v[0] >> $n, (($v[1] >> $n) | ($v[0] << (32 - $n))) & 0xFFFFFFFF];
    }

    /** @param array{int, int} $v */
    public static function bit(array $v, int $index): bool
    {
        return $index >= 32 ? (($v[0] >> ($index - 32)) & 1) === 1 : (($v[1] >> $index) & 1) === 1;
    }

    /** Inverse of an odd number modulo 2^64 (Newton's method). @param array{int, int} $odd @return array{int, int} */
    public static function modInverse(array $odd): array
    {
        $x = $odd;
        for ($i = 0; $i < 6; $i++) {
            $x = self::mul($x, self::add([0, 2], self::neg(self::mul($odd, $x))));
        }
        return $x;
    }
}
