// Black Box solver (web only, docs/plan-web-game.md phase 4): is a layout *fair* (only one layout with that many
// atoms gives every ray the same result), the fewest rays M that settle it, and the norm (the score to beat).
// Used by the admin page (Web Worker) and the puzzle maker (node); no DOM.
//
// A clue is { entry, exit }: exit 0 = hit, exit = entry for a reflection, another port for a detour. A *shot* is one
// ray the player fires; a detour shows both ends, so a layout's shots are its distinct rays (detours once).
//
// The search assigns cells lazily. Each clue's ray is traced over a board of atom / empty / unknown cells until it
// needs an unknown cell. A ray that would give the wrong result if every unknown cell were empty needs an atom on
// one of the unknown cells it looks at on that path; the search branches on the first cell of the ray with the
// fewest such cells, and gives up a branch when there are more rays with no such cell in common than atoms left.
// When every ray is settled, the unknown cells cannot change any clue, so the atoms left can go anywhere among them.
import { geometry } from './board.js';
import { Layout } from './layout.js';
import { RayOutcome, trace } from './raytracer.js';

/**
 * Bump when the solver or the norm formula changes, so stored norms show which version made them.
 * 2: difficulty steps per board size (M and the norm are the same as in 1).
 */
export const SOLVER_VERSION = 2;
/** Norm = ceil(M × NORM_SLACK). Calibrated on the 80 booklet games by dev/calibrate-norms.mjs. */
export const NORM_SLACK = 2.67;
/** Random removal orders tried for M. */
export const NORM_ORDERS = 20;
/** The first orders, always run to the end; their mean gives the difficulty. */
export const AVERAGE_ORDERS = 5;
/** Search nodes for the fairness check before giving up (the layout then counts as not fair). */
export const MAX_NODES = 2_000_000;
/** Search nodes per check while looking for M; a check that runs out keeps its shot (M can only come out higher). */
export const CHECK_NODES = 200_000;

// Directions as in board.js: Up, Right, Down, Left.
const DC = [0, 1, 0, -1];
const DR = [-1, 0, 1, 0];
const UNKNOWN = -1;
const EMPTY = 0;
const ATOM = 1;

/** The clue a ray gives: { entry, exit } (exit 0 = hit). */
export function clueOf(ray) {
    return { entry: ray.entry, exit: ray.outcome === RayOutcome.Hit ? 0 : ray.exit };
}

/** Every shot of a layout, in port order: one clue per distinct ray (a detour once, from its lower port). */
export function shotsOf(layout) {
    const shots = [];
    const seen = new Set();
    for (const port of layout.geometry.allPorts()) {
        if (seen.has(port)) continue;
        const clue = clueOf(trace(layout, port));
        seen.add(port);
        if (clue.exit > 0) seen.add(clue.exit);
        shots.push(clue);
    }
    return shots;
}

// A ray in progress is 4 numbers: col, row (its position, starting just outside the port), direction, and 1 while
// it is still outside at the start (an atom diagonally next to the entry cell reflects it there).
const RAY = 4;

/** The start of the ray from a port (board.js: edgeCell, inward, outside), written into `into` at `at`. */
function startRay(n, entry, into, at) {
    const side = Math.floor((entry - 1) / n);
    const offset = (entry - 1) % n;
    const last = n - 1;
    switch (side) {
        case 0: into[at] = -1; into[at + 1] = offset; into[at + 2] = 1; break;             // left, heading right
        case 1: into[at] = offset; into[at + 1] = n; into[at + 2] = 0; break;              // bottom, heading up
        case 2: into[at] = n; into[at + 1] = last - offset; into[at + 2] = 3; break;       // right, heading left
        default: into[at] = last - offset; into[at + 1] = -1; into[at + 2] = 2; break;     // top, heading down
    }
    into[at + 3] = 1;
}

/** board.js portFromOutside, for a position just outside an n×n board. */
function portAt(n, col, row) {
    const last = n - 1;
    if (col === -1) return 1 + row;
    if (row === n) return n + 1 + col;
    if (col === n) return 2 * n + 1 + (last - row);
    return 3 * n + 1 + (last - col);
}

/**
 * Moves a ray on over a partly known board, by the rules of raytracer.js. Unknown cells count as `rest` (EMPTY when
 * every atom is placed, ATOM when every unknown cell must be one, else UNKNOWN). The ray's 4 numbers in `ray` at
 * `at` are moved to the last point it reached, so it goes on from there once more cells are known.
 * @returns {number} the exit (0 = hit, entry = reflection) when it is settled, or -(cell + 1) for the first unknown
 *   cell the ray needs.
 */
function moveRay(state, n, entry, ray, at, rest) {
    let col = ray[at], row = ray[at + 1], dir = ray[at + 2], outsideAtStart = ray[at + 3] === 1;
    let blocked = 0;
    for (let guard = n * n * 4 + 8; guard > 0; guard--) {
        const ac = col + DC[dir];
        const ar = row + DR[dir];
        if (ac >= 0 && ac < n && ar >= 0 && ar < n) {
            let ahead = state[ar * n + ac];
            if (ahead === UNKNOWN) ahead = rest;
            if (ahead === UNKNOWN) { blocked = -(ar * n + ac + 1); break; }
            if (ahead === ATOM) return 0;
            const l = (dir + 3) % 4;
            const r = (dir + 1) % 4;
            const lc = ac + DC[l], lr = ar + DR[l];
            const rc = ac + DC[r], rr = ar + DR[r];
            let left = lc >= 0 && lc < n && lr >= 0 && lr < n ? state[lr * n + lc] : EMPTY;
            let right = rc >= 0 && rc < n && rr >= 0 && rr < n ? state[rr * n + rc] : EMPTY;
            if (left === UNKNOWN) left = rest;
            if (right === UNKNOWN) right = rest;
            if (outsideAtStart && (left === ATOM || right === ATOM)) return entry;
            if (left === UNKNOWN) { blocked = -(lr * n + lc + 1); break; }
            if (right === UNKNOWN) { blocked = -(rr * n + rc + 1); break; }
            if (left === ATOM || right === ATOM) {
                dir = left === ATOM && right === ATOM ? (dir + 2) % 4 : left === ATOM ? r : l;
                continue;
            }
        }
        col = ac;
        row = ar;
        outsideAtStart = false;
        if (col < 0 || col >= n || row < 0 || row >= n) return portAt(n, col, row);
    }
    if (blocked === 0) throw new Error('Ray did not terminate.');
    ray[at] = col;
    ray[at + 1] = row;
    ray[at + 2] = dir;
    ray[at + 3] = outsideAtStart ? 1 : 0;
    return blocked;
}

let runEnd = 0;
/**
 * Runs a ray on from where it got to as if every unknown cell were empty, without moving it, and writes the unknown
 * cells it looks at into `seen` from index `from` (`runEnd` is set to where they end). If the ray gives the wrong
 * result like that, one of those cells must hold an atom: the ray follows that same path up to the first one that does.
 * @returns {number} the exit it gives
 */
function emptyRun(state, n, entry, ray, at, seen, from) {
    let col = ray[at], row = ray[at + 1], dir = ray[at + 2], outsideAtStart = ray[at + 3] === 1;
    let end = from;
    let exit = -1;
    for (let guard = n * n * 4 + 8; guard > 0 && exit < 0; guard--) {
        const ac = col + DC[dir];
        const ar = row + DR[dir];
        if (ac >= 0 && ac < n && ar >= 0 && ar < n) {
            const ahead = state[ar * n + ac];
            if (ahead === ATOM) { exit = 0; break; }
            if (ahead === UNKNOWN) seen[end++] = ar * n + ac;
            const l = (dir + 3) % 4;
            const r = (dir + 1) % 4;
            const lc = ac + DC[l], lr = ar + DR[l];
            const rc = ac + DC[r], rr = ar + DR[r];
            const left = lc >= 0 && lc < n && lr >= 0 && lr < n ? state[lr * n + lc] : EMPTY;
            const right = rc >= 0 && rc < n && rr >= 0 && rr < n ? state[rr * n + rc] : EMPTY;
            if (left === UNKNOWN) seen[end++] = lr * n + lc;
            if (right === UNKNOWN) seen[end++] = rr * n + rc;
            if (left === ATOM || right === ATOM) {
                if (outsideAtStart) { exit = entry; break; }
                dir = left === ATOM && right === ATOM ? (dir + 2) % 4 : left === ATOM ? r : l;
                continue;
            }
        }
        col = ac;
        row = ar;
        outsideAtStart = false;
        if (col < 0 || col >= n || row < 0 || row >= n) exit = portAt(n, col, row);
    }
    if (exit < 0) throw new Error('Ray did not terminate.');
    runEnd = end;
    return exit;
}

/**
 * Counts the layouts of `atoms` atoms on an n×n board that give every clue, up to `limit`.
 * With `differ` (a clue), only layouts whose ray from `differ.entry` does *not* end at `differ.exit` count.
 * @param {{entry:number, exit:number}[]} clues
 * @returns {{ count: number, complete: boolean, nodes: number }} complete is false when the node budget ran out
 *   (count is then a lower bound).
 */
export function countSolutions(size, atoms, clues, { limit = 2, maxNodes = MAX_NODES, differ = null } = {}) {
    const n = size;
    geometry(n); // checks the size
    // The differ ray goes last; it settles like the others but must end elsewhere.
    const rays = differ ? [...clues, differ] : clues;
    const differIndex = differ ? clues.length : -1;
    const cells = n * n;
    const words = (cells + 31) >>> 5;
    const state = new Int8Array(cells).fill(UNKNOWN);
    const scratch = new Int32Array(3 * (cells * 4 + 8));
    const ray = new Int32Array(RAY);
    const union = new Uint32Array(words);
    let placed = 0;
    let unknown = cells;
    let nodes = 0;
    let complete = true;
    const wrong = (index, exit) => (exit !== rays[index].exit) !== (index === differIndex);

    /**
     * Moves ray `index` on from `progress` (a new one when null). Returns the exit when it settles, else the pending
     * ray: where it got to, the exit it gives if no more atoms come near it, and the unknown cells it looks at on
     * that way (`bits`, `size` of them, `first` = the cell it waits for). Pending rays never change, so nodes share
     * them; setting a cell only remakes the rays whose `bits` hold it.
     */
    function moveOn(index, progress) {
        const entry = rays[index].entry;
        if (progress) ray.set(progress);
        else startRay(n, entry, ray, 0);
        const got = moveRay(state, n, entry, ray, 0, UNKNOWN);
        if (got >= 0) return got;
        const exit = emptyRun(state, n, entry, ray, 0, scratch, 0);
        const bits = new Uint32Array(words);
        let count = 0;
        for (let j = 0; j < runEnd; j++) {
            const c = scratch[j];
            const bit = 1 << (c & 31);
            if ((bits[c >>> 5] & bit) === 0) {
                bits[c >>> 5] |= bit;
                count++;
            }
        }
        return { index, progress: ray.slice(), exit, bits, size: count, first: scratch[0] };
    }

    /**
     * The rays after `changed` was set, or null when one settles with the wrong result. A ray that looks at a cell
     * that turns out empty keeps its way and its exit (it already took the cell as empty); only a new atom remakes it.
     */
    function update(pending, changed) {
        const next = [];
        const word = changed >>> 5, bit = 1 << (changed & 31);
        const empty = state[changed] === EMPTY;
        for (const r of pending) {
            if ((r.bits[word] & bit) === 0) {
                next.push(r);
                continue;
            }
            if (empty) {
                const bits = r.bits.slice();
                bits[word] &= ~bit;
                if (r.first !== changed) {
                    next.push({ ...r, bits, size: r.size - 1 });
                    continue;
                }
                // It waited for this cell: move it on to the next unknown cell on the same way, or to its end.
                ray.set(r.progress);
                const got = moveRay(state, n, rays[r.index].entry, ray, 0, UNKNOWN);
                if (got >= 0) {
                    if (wrong(r.index, got)) return null;
                } else {
                    next.push({ index: r.index, progress: ray.slice(), exit: r.exit, bits, size: r.size - 1, first: -got - 1 });
                }
                continue;
            }
            const moved = moveOn(r.index, r.progress);
            if (typeof moved === 'number') {
                if (wrong(r.index, moved)) return null;
            } else {
                next.push(moved);
            }
        }
        return next;
    }

    function search(pending) {
        if (placed > atoms || placed + unknown < atoms) return 0;
        if (++nodes > maxNodes) {
            complete = false;
            return 0;
        }
        const left = atoms - placed;
        if (left === unknown) {
            // Every unknown cell holds an atom: one layout, if the rays agree.
            for (const r of pending) {
                ray.set(r.progress);
                if (wrong(r.index, moveRay(state, n, rays[r.index].entry, ray, 0, ATOM))) return 0;
            }
            return 1;
        }

        // Rays that need an atom: they give the wrong result if no more atoms come near them.
        const failing = [];
        let shortest = null;
        for (const r of pending) {
            if (!wrong(r.index, r.exit)) continue;
            if (r.size === 0) return 0;
            if (!shortest || r.size < shortest.size) shortest = r;
            failing.push(r);
        }
        if (left === 0) return failing.length === 0 ? 1 : 0;

        if (failing.length === 0) {
            // Leaving every cell the rays look at empty works: the atoms left can go on any other unknown cell, so
            // there are at least that many layouts (exactly that many when no ray is pending).
            union.fill(0);
            for (const r of pending) for (let w = 0; w < words; w++) union[w] |= r.bits[w];
            let looked = 0;
            for (let w = 0; w < words; w++) looked += popcount(union[w]);
            const ways = binomial(unknown - looked, left);
            if (ways >= limit) return limit;
            if (pending.length === 0) return ways;
        } else if (failing.length > left) {
            // Rays that look at no cell in common need an atom each.
            failing.sort((a, b) => a.size - b.size);
            union.fill(0);
            let needed = 0;
            for (const r of failing) {
                let free = true;
                for (let w = 0; w < words && free; w++) free = (union[w] & r.bits[w]) === 0;
                if (!free) continue;
                for (let w = 0; w < words; w++) union[w] |= r.bits[w];
                if (++needed > left) return 0;
            }
        }

        // Branch on the cell waited for by the ray that needs an atom among the fewest cells (or, when none needs
        // one, by the first pending ray).
        const branch = (shortest ?? pending[0]).first;
        let found = 0;
        unknown--;
        state[branch] = ATOM;
        placed++;
        let next = update(pending, branch);
        if (next) found += search(next);
        placed--;
        if (found < limit && complete) {
            state[branch] = EMPTY;
            next = update(pending, branch);
            if (next) found += search(next);
        }
        state[branch] = UNKNOWN;
        unknown++;
        return Math.min(found, limit);
    }

    const root = [];
    for (let i = 0; i < rays.length; i++) {
        const r = moveOn(i, null);
        if (typeof r !== 'number') root.push(r);
        else if (wrong(i, r)) return { count: 0, complete: true, nodes: 0 };
    }
    const count = search(root);
    return { count, complete, nodes };
}

const binomials = [];
/** n choose k as a float (exact while below 2^53, which is all the search compares: counts up to `limit`). */
function binomial(n, k) {
    if (k < 0 || k > n) return 0;
    const key = n * 64 + k;
    let v = binomials[key];
    if (v === undefined) {
        v = 1;
        for (let i = 1; i <= k; i++) v = (v * (n - k + i)) / i;
        v = Math.round(v);
        binomials[key] = v;
    }
    return v;
}

function popcount(v) {
    v -= (v >>> 1) & 0x55555555;
    v = (v & 0x33333333) + ((v >>> 2) & 0x33333333);
    return Math.imul((v + (v >>> 4)) & 0x0F0F0F0F, 0x01010101) >>> 24;
}

/** True when the clues leave exactly one layout (null when the search ran out of nodes). */
export function isUnique(size, atoms, clues, options = {}) {
    const { count, complete } = countSolutions(size, atoms, clues, { ...options, limit: 2 });
    if (count >= 2) return false;
    return complete ? count === 1 : null;
}

/** Fair: firing every ray leaves only this layout. Null when the search ran out of nodes. */
export function isFair(layout, options = {}) {
    return isUnique(layout.size, layout.count, shotsOf(layout), options);
}

/** A small seeded random generator (mulberry32), so a layout's norm is the same every time. */
export function seededRandom(seed) {
    let a = seed >>> 0;
    return () => {
        a = (a + 0x6D2B79F5) >>> 0;
        let t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/** A 32-bit seed from a game code (FNV-1a). */
export function seedOf(text) {
    let h = 0x811C9DC5;
    for (const ch of String(text)) h = Math.imul(h ^ ch.charCodeAt(0), 0x01000193) >>> 0;
    return h;
}

/**
 * The fewest shots found that still settle the layout: greedy removal (drop a shot when the rest still leave one
 * layout) over `orders` random orders, best kept. Seeded by the game code, so the same layout always gets the same M.
 * The first AVERAGE_ORDERS orders always run to the end: their mean (`average`) is how many rays a random order of
 * firing ends with. A later order stops as soon as it has kept as many shots as the best so far (it cannot do better).
 * @returns {{ fair: boolean|null, rays: number|null, shots: {entry:number, exit:number}[]|null, allShots: number,
 *   average?: number }}
 */
export function minimalRays(layout, { orders = NORM_ORDERS, random = seededRandom(seedOf(layout.code)), maxNodes = MAX_NODES, checkNodes = CHECK_NODES } = {}) {
    const all = shotsOf(layout);
    const fair = isUnique(layout.size, layout.count, all, { maxNodes });
    if (fair !== true) return { fair, rays: null, shots: null, allShots: all.length };

    // Sets of shots as bit masks. A set that holds a unique set is unique too, and one inside a set that is not
    // unique is not unique either, so some checks are answered from these lists.
    const uniqueSets = [];
    const openSets = [];
    // `mask` is a unique set without shot `removed`: another layout fits it only if that layout's ray `removed`
    // ends elsewhere, so the search only looks for those (and stops at the first).
    const unique = (mask, removed) => {
        if (uniqueSets.some((u) => (u & ~mask) === 0n)) return true;
        if (openSets.some((o) => (mask & ~o) === 0n)) return false;
        const clues = all.filter((_, i) => (mask >> BigInt(i)) & 1n);
        const { count, complete } = countSolutions(layout.size, layout.count, clues, { limit: 1, maxNodes: checkNodes, differ: all[removed] });
        const result = count === 0 && complete;
        if (result) uniqueSets.push(mask);
        else if (complete) openSets.push(mask);
        return result;
    };

    const everything = (1n << BigInt(all.length)) - 1n;
    let best = everything;
    let bestCount = all.length;
    let total = 0;
    const averaged = Math.min(orders, AVERAGE_ORDERS);
    for (let o = 0; o < orders; o++) {
        const order = all.map((_, i) => i);
        for (let i = order.length - 1; i > 0; i--) {
            const j = Math.floor(random() * (i + 1));
            [order[i], order[j]] = [order[j], order[i]];
        }
        let kept = everything;
        let count = all.length;
        let stuck = 0; // shots this order keeps for good
        for (const i of order) {
            if (o >= averaged && stuck >= bestCount) break;
            const without = kept & ~(1n << BigInt(i));
            if (unique(without, i)) {
                kept = without;
                count--;
            } else {
                stuck++;
            }
        }
        if (o < averaged) total += count;
        if (count < bestCount) {
            best = kept;
            bestCount = count;
        }
    }
    const shots = all.filter((_, i) => (best >> BigInt(i)) & 1n);
    return { fair: true, rays: shots.length, shots, allShots: all.length, average: averaged > 0 ? total / averaged : all.length };
}

/** Norm (the score to beat) for M rays. */
export const normFor = (rays, slack = NORM_SLACK) => Math.ceil(rays * slack - 1e-9);

/**
 * Where difficulty 2, 3 and 4 start on 8×8, in rays per atom that a random firing order ends with (the `average` of
 * minimalRays): the quarters of the booklet games. Set by dev/calibrate-norms.mjs.
 */
export const DIFFICULTY_STEPS = Object.freeze([1.2, 1.35, 1.5]);

/**
 * The same steps for the other board sizes: a bigger board needs more rays per atom, so each size has its own
 * quarters, from the premade puzzles of that size (dev/make-puzzles.mjs prints them). A size not listed uses 8×8's.
 */
export const DIFFICULTY_STEPS_BY_SIZE = Object.freeze({
    6: Object.freeze([1.2, 1.35, 1.48]),
    7: Object.freeze([1.2, 1.333, 1.466]),
    8: DIFFICULTY_STEPS,
    9: Object.freeze([1.2, 1.333, 1.45]),
    10: Object.freeze([1.2, 1.333, 1.457]),
    11: Object.freeze([1.22, 1.35, 1.5]),
    12: Object.freeze([1.285, 1.4, 1.599]),
    13: Object.freeze([1.3, 1.475, 1.7]),
    14: Object.freeze([1.457, 1.666, 1.933]),
    15: Object.freeze([1.566, 1.822, 2.16]),
});

/** The difficulty steps of an n×n board. */
export const difficultySteps = (size = 8) => DIFFICULTY_STEPS_BY_SIZE[size] ?? DIFFICULTY_STEPS;

/** Difficulty 1 (easy) to 4 (hard) from the rays per atom a random firing order needs, with the steps given. */
export function levelFor(perAtom, steps) {
    let level = 1;
    for (const step of steps) if (perAtom >= step) level++;
    return level;
}

/** Difficulty 1 (easy) to 4 (hard) from the rays a random firing order needs (`average`), the atoms and the board. */
export function difficultyFor(averageRays, atoms, size = 8) {
    return levelFor(averageRays / atoms, difficultySteps(size));
}

/**
 * Everything the server stores for a game: { fair, normRays, norm, difficulty, version }. norm, normRays and
 * difficulty are null when the layout is not fair (or the search ran out of nodes: fair is then null).
 */
export function computeNorm(layout, options = {}) {
    const { fair, rays, average } = minimalRays(layout, options);
    if (fair !== true) return { fair, normRays: null, norm: null, difficulty: null, version: SOLVER_VERSION };
    return {
        fair: true,
        normRays: rays,
        norm: normFor(rays, options.slack ?? NORM_SLACK),
        difficulty: difficultyFor(average, layout.count, layout.size),
        version: SOLVER_VERSION,
    };
}

/** computeNorm for a game code. */
export function computeNormOfCode(code, options = {}) {
    return computeNorm(Layout.parse(code), options);
}
