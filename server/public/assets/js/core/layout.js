// Port of src/BlackBox.Core/Layout.cs: an immutable set of hidden atoms with a shareable code.
// Classic 8×8 boards: the code is the 64-bit atom mask, scrambled with a reversible mix, 13 characters; BigInt keeps it
// bit-for-bit equal to C# and PHP.
// Other sizes (web only, docs/plan-web-game.md) use a longer code, always 14+ characters so the app never mistakes one:
//   size, atom count, payload (the atoms' rank among all sets of that many cells, scrambled), check character.
// server/private/src/Game/Layout.php must produce the same codes.
import { SIZE, geometry, isBoardSize } from './board.js';

export const MIN_ATOMS = 1;
/** Most atoms on the classic 8×8 board (the app's limit too). */
export const MAX_ATOMS = 12;
/** Most atoms on any board. */
export const MAX_ATOMS_ANY = 20;

/** Most atoms an n×n game may have: a fifth of the cells, at most 20 (12 on 8×8). */
export const maxAtoms = (n = SIZE) => Math.min(MAX_ATOMS_ANY, Math.floor((n * n) / 5));

/** Atoms offered for random games on an n×n board. */
const RANDOM_ATOMS = Object.freeze({
    6: [2, 5], 7: [2, 6], 8: [3, 8], 9: [3, 9], 10: [4, 10], 11: [4, 12], 12: [5, 14], 13: [5, 15], 14: [6, 16], 15: [6, 18],
});
export const randomAtomRange = (n = SIZE) => RANDOM_ATOMS[n] ?? RANDOM_ATOMS[SIZE];
/** Every atom count offered for random games on an n×n board, smallest first. */
export function randomAtomChoices(n = SIZE) {
    const [lo, hi] = randomAtomRange(n);
    return Array.from({ length: hi - lo + 1 }, (_, i) => lo + i);
}
/** `k` moved into the random-game range of an n×n board (the nearest end when outside, the low end when not a number). */
export function clampRandomAtoms(k, n = SIZE) {
    const [lo, hi] = randomAtomRange(n);
    return Number.isInteger(k) ? Math.min(hi, Math.max(lo, k)) : lo;
}

const MASK64 = (1n << 64n) - 1n;
const MIX_A = 0x9E3779B97F4A7C15n;
const MIX_B = 0xBF58476D1CE4E5B9n;
const XOR = 0x5DEECE66Dn;
const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; // Crockford base32
const CODE_LENGTH = 13;
const MIN_PAYLOAD = 11; // sized codes: 2 + 11 + 1 = 14 characters or more

const mul = (a, b) => (a * b) & MASK64;
const rotl = (v, n) => ((v << BigInt(n)) | (v >> BigInt(64 - n))) & MASK64;
const rotr = (v, n) => ((v >> BigInt(n)) | (v << BigInt(64 - n))) & MASK64;

/** Inverse of an odd number modulo 2^64 (Newton's method). */
function modInverse(odd) {
    let x = odd;
    for (let i = 0; i < 6; i++) {
        x = mul(x, (2n - mul(odd, x)) & MASK64);
    }
    return x;
}

const INV_A = modInverse(MIX_A);
const INV_B = modInverse(MIX_B);

function mix(v) {
    v = mul(v, MIX_A);
    v = rotl(v, 29);
    v = mul(v, MIX_B);
    return v ^ XOR;
}

function unmix(v) {
    v ^= XOR;
    v = mul(v, INV_B);
    v = rotr(v, 29);
    return mul(v, INV_A);
}

// ----- sized codes -----

const binomials = new Map();
/** n choose k as a BigInt (memoised). */
export function choose(n, k) {
    if (k < 0 || k > n) return 0n;
    const key = n * 64 + k;
    let v = binomials.get(key);
    if (v === undefined) {
        v = 1n;
        for (let i = 1; i <= k; i++) v = (v * BigInt(n - k + i)) / BigInt(i);
        binomials.set(key, v);
    }
    return v;
}

/** Rank of a sorted set of cell indexes among all sets of the same size (combinatorial number system). */
function rank(indexes) {
    return indexes.reduce((sum, c, i) => sum + choose(c, i + 1), 0n);
}

function unrank(value, k, cells) {
    const indexes = [];
    let c = cells - 1;
    for (let i = k; i >= 1; i--) {
        while (choose(c, i) > value) c--;
        indexes.push(c);
        value -= choose(c, i);
        c--;
    }
    return indexes.reverse();
}

/** Payload characters for k atoms on an n×n board. */
function payloadLength(n, k) {
    const bits = (choose(n * n, k) - 1n).toString(2).length;
    return Math.max(MIN_PAYLOAD, Math.ceil(bits / 5));
}

/** 2·length 5-bit values from xorshift32, seeded by size and atom count (PHP does the same). */
function stream(n, k, length) {
    let x = (Math.imul(n * 64 + k, 0x9E3779B1) >>> 0) || 1;
    const out = [];
    for (let i = 0; i < 2 * length; i++) {
        x ^= x << 13; x >>>= 0;
        x ^= x >>> 17;
        x ^= x << 5; x >>>= 0;
        out.push(x & 31);
    }
    return out;
}

/** Spreads every change over all digits: a forward and a backward running sum, each with its own stream. */
function scramble(digits, s) {
    const p = digits.length;
    const d = [...digits];
    for (let i = 0, prev = 0; i < p; i++) prev = d[i] = (d[i] + prev + s[i]) & 31;
    for (let i = p - 1, prev = 0; i >= 0; i--) prev = d[i] = (d[i] + prev + s[p + i]) & 31;
    return d;
}

function unscramble(digits, s) {
    const p = digits.length;
    const d = [...digits];
    for (let i = 0; i < p; i++) d[i] = (d[i] - (i + 1 < p ? digits[i + 1] : 0) - s[p + i]) & 31;
    const mid = [...d];
    for (let i = 0; i < p; i++) d[i] = (mid[i] - (i > 0 ? mid[i - 1] : 0) - s[i]) & 31;
    return d;
}

/** Check character over the values before it; odd weights catch any single wrong character. */
const checkDigit = (values) => values.reduce((sum, v, i) => sum + (2 * i + 1) * v, 0) & 31;

function sizedCode(n, indexes) {
    const k = indexes.length;
    const p = payloadLength(n, k);
    let value = rank(indexes);
    const digits = new Array(p);
    for (let i = p - 1; i >= 0; i--) {
        digits[i] = Number(value & 31n);
        value >>= 5n;
    }
    const values = [n, k, ...scramble(digits, stream(n, k, p))];
    values.push(checkDigit(values));
    return values.map((v) => ALPHABET[v]).join('');
}

/** Parses a cleaned sized code; null if invalid. */
function parseSized(clean) {
    const values = [...clean].map((ch) => ALPHABET.indexOf(ch));
    if (values.some((v) => v < 0)) return null;
    const [n, k] = values;
    if (!isBoardSize(n) || n === SIZE || k < MIN_ATOMS || k > maxAtoms(n)) return null;
    const p = payloadLength(n, k);
    if (values.length !== p + 3 || checkDigit(values.slice(0, -1)) !== values.at(-1)) return null;
    const digits = unscramble(values.slice(2, -1), stream(n, k, p));
    const value = digits.reduce((v, d) => (v << 5n) | BigInt(d), 0n);
    if (value >= choose(n * n, k)) return null;
    const g = geometry(n);
    return Layout.from(unrank(value, k, n * n).map(g.cellFromIndex), n);
}

export class Layout {
    #mask;

    /**
     * @param {bigint} mask bit i = cell index i (row by row)
     * @param {number} size board size (8 = classic)
     */
    constructor(mask, size = SIZE) {
        const g = geometry(size);
        this.size = size;
        this.#mask = mask & ((1n << BigInt(size * size)) - 1n);
        /** Atoms ordered by row, then column. */
        this.atoms = [...g.allCells()].filter((c) => (this.#mask & (1n << BigInt(g.cellIndex(c)))) !== 0n);
        Object.freeze(this.atoms);
        Object.freeze(this);
    }

    static empty = new Layout(0n);

    /** An empty layout of any size. */
    static emptyOf(size = SIZE) {
        return size === SIZE ? Layout.empty : new Layout(0n, size);
    }

    /** Cells, ports and names of this layout's board. */
    get geometry() {
        return geometry(this.size);
    }

    /** True for the classic 8×8 board (the app can play it). */
    get isClassic() {
        return this.size === SIZE;
    }

    get count() {
        return this.atoms.length;
    }

    #bit(c) {
        return 1n << BigInt(this.geometry.cellIndex(c));
    }

    contains(c) {
        return this.geometry.contains(c) && (this.#mask & this.#bit(c)) !== 0n;
    }

    toggle(c) {
        if (!this.geometry.contains(c)) throw new RangeError('cell');
        return new Layout(this.#mask ^ this.#bit(c), this.size);
    }

    equals(other) {
        return other instanceof Layout && other.size === this.size && other.#mask === this.#mask;
    }

    static from(cells, size = SIZE) {
        const g = geometry(size);
        let mask = 0n;
        for (const c of cells) {
            if (!g.contains(c)) throw new RangeError('Atom is outside the board.');
            mask |= 1n << BigInt(g.cellIndex(c));
        }
        return new Layout(mask, size);
    }

    /** Random atoms (crypto-quality randomness). */
    static random(atomCount, size = SIZE) {
        const g = geometry(size);
        if (atomCount < MIN_ATOMS || atomCount > maxAtoms(size)) throw new RangeError('atomCount');
        const picked = new Set();
        const buffer = new Uint32Array(1);
        while (picked.size < atomCount) {
            crypto.getRandomValues(buffer);
            picked.add(buffer[0] % (size * size));
        }
        return Layout.from([...picked].map(g.cellFromIndex), size);
    }

    /** The code without separators, used for storage: 13 characters on 8×8, 14 or more on other sizes. */
    get code() {
        if (this.size !== SIZE) return sizedCode(this.size, this.atoms.map(this.geometry.cellIndex));
        let value = mix(this.#mask);
        const chars = new Array(CODE_LENGTH);
        for (let i = CODE_LENGTH - 1; i >= 0; i--) {
            chars[i] = ALPHABET[Number(value & 31n)];
            value >>= 5n;
        }
        return chars.join('');
    }

    /** Code grouped for reading, e.g. "K3M9-7TQ2-ZX4PA", or "A8-K3M9-7TQ2-ZX4P-Q" for a 10×10 board. */
    get displayCode() {
        return Layout.formatCode(this.code);
    }

    static formatCode(code) {
        if (code.length === CODE_LENGTH) return `${code.slice(0, 4)}-${code.slice(4, 8)}-${code.slice(8)}`;
        if (code.length > CODE_LENGTH) return [code.slice(0, 2), ...code.slice(2).match(/.{1,4}/g)].join('-');
        return code;
    }

    /** The board size a code is for (8 for classic codes), or null if it is not a code. Cheap: does not check it. */
    static sizeOfCode(code) {
        if (typeof code !== 'string') return null;
        if (code.length === CODE_LENGTH) return SIZE;
        const n = ALPHABET.indexOf(code[0]?.toUpperCase());
        return code.length > CODE_LENGTH && isBoardSize(n) ? n : null;
    }

    /** Parses a code, ignoring case, spaces and dashes (and accepting O/I/L for 0/1/1). Returns null if invalid. */
    static tryParse(code) {
        if (typeof code !== 'string' || code.trim() === '') return null;
        let clean = '';
        for (const raw of code) {
            const c = raw.toUpperCase();
            if (c === '-' || c === ' ') continue;
            clean += c === 'O' ? '0' : c === 'I' || c === 'L' ? '1' : c;
        }
        if (clean.length > CODE_LENGTH) return parseSized(clean);
        if (clean.length !== CODE_LENGTH) return null;
        // The first character only carries the top 64 - 12*5 = 4 bits.
        const first = ALPHABET.indexOf(clean[0]);
        if (first < 0 || first > 15) return null;
        let value = BigInt(first);
        for (let i = 1; i < CODE_LENGTH; i++) {
            const digit = ALPHABET.indexOf(clean[i]);
            if (digit < 0) return null;
            value = (value << 5n) | BigInt(digit);
        }
        const parsed = new Layout(unmix(value));
        return parsed.count < MIN_ATOMS || parsed.count > MAX_ATOMS ? null : parsed;
    }

    static parse(code) {
        const layout = Layout.tryParse(code);
        if (!layout) throw new Error(`'${code}' is not a valid game code.`);
        return layout;
    }
}
