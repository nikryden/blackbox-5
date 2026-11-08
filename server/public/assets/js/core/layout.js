// Port of src/BlackBox.Core/Layout.cs: an immutable set of hidden atoms with a shareable 13-character code.
// The code is the 64-bit atom mask, scrambled with a reversible mix; BigInt keeps it bit-for-bit equal to C#.
import { SIZE, allCells, cell, cellIndex, contains } from './board.js';

export const MIN_ATOMS = 1;
export const MAX_ATOMS = 12;

const MASK64 = (1n << 64n) - 1n;
const MIX_A = 0x9E3779B97F4A7C15n;
const MIX_B = 0xBF58476D1CE4E5B9n;
const XOR = 0x5DEECE66Dn;
const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; // Crockford base32
const CODE_LENGTH = 13;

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

const bit = (c) => 1n << BigInt(cellIndex(c));

export class Layout {
    #mask;

    /** @param {bigint} mask */
    constructor(mask) {
        this.#mask = mask & MASK64;
        /** Atoms ordered by row, then column. */
        this.atoms = [...allCells()].filter((c) => (this.#mask & bit(c)) !== 0n);
        Object.freeze(this.atoms);
        Object.freeze(this);
    }

    static empty = new Layout(0n);

    get count() {
        return this.atoms.length;
    }

    contains(c) {
        return contains(c) && (this.#mask & bit(c)) !== 0n;
    }

    toggle(c) {
        if (!contains(c)) throw new RangeError('cell');
        return new Layout(this.#mask ^ bit(c));
    }

    equals(other) {
        return other instanceof Layout && other.#mask === this.#mask;
    }

    static from(cells) {
        let mask = 0n;
        for (const c of cells) {
            if (!contains(c)) throw new RangeError('Atom is outside the board.');
            mask |= bit(c);
        }
        return new Layout(mask);
    }

    /** Random atoms (crypto-quality randomness). */
    static random(atomCount) {
        if (atomCount < MIN_ATOMS || atomCount > MAX_ATOMS) throw new RangeError('atomCount');
        const picked = new Set();
        const buffer = new Uint32Array(1);
        while (picked.size < atomCount) {
            crypto.getRandomValues(buffer);
            picked.add(buffer[0] % (SIZE * SIZE));
        }
        return Layout.from([...picked].map((i) => cell(i % SIZE, Math.floor(i / SIZE))));
    }

    /** 13-character code without separators, used for storage. */
    get code() {
        let value = mix(this.#mask);
        const chars = new Array(CODE_LENGTH);
        for (let i = CODE_LENGTH - 1; i >= 0; i--) {
            chars[i] = ALPHABET[Number(value & 31n)];
            value >>= 5n;
        }
        return chars.join('');
    }

    /** Code grouped for reading, e.g. "K3M9-7TQ2-ZX4PA". */
    get displayCode() {
        return Layout.formatCode(this.code);
    }

    static formatCode(code) {
        return code.length === CODE_LENGTH ? `${code.slice(0, 4)}-${code.slice(4, 8)}-${code.slice(8)}` : code;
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
