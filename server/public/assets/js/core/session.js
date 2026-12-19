// Port of src/BlackBox.Core/GameSession.cs: one play-through of a layout. Lower scores are better: every ray fired
// (a clue) costs 1, every wrong atom at a check costs 5 and the game goes on, and a game that ends unsolved
// (time out, give up) adds 5 per atom not found. A wrong check only says how many atoms were wrong, never which.
import { MIN_ATOMS } from './layout.js';
import { RayOutcome, trace } from './raytracer.js';

export const GameOutcome = Object.freeze({ Solved: 'Solved', Failed: 'Failed', TimedOut: 'TimedOut', GaveUp: 'GaveUp' });
export const MarkerKind = Object.freeze({ Hit: 'Hit', Reflection: 'Reflection', Detour: 'Detour' });

export const RAY_COST = 1;
export const WRONG_ATOM_COST = 5;
export const MISSED_ATOM_COST = 5;

export class GameSession {
    #markers = new Map();     // port number -> { port, kind, detourNumber }
    #guesses = new Set();     // cell indexes
    #firedPorts = [];
    #wrongChecks = [];        // cell index arrays, one per check with wrong atoms
    #finalDurationMs = null;
    #detourCount = 0;
    #start;
    #now;

    /**
     * @param {import('./layout.js').Layout} layout
     * @param {number|null} timeLimitMs
     * @param {() => number} now milliseconds (performance.now by default; tests pass a fake clock)
     */
    constructor(layout, timeLimitMs = null, now = () => performance.now()) {
        if (layout.count < MIN_ATOMS) throw new Error('A game needs at least one atom.');
        if (timeLimitMs !== null && timeLimitMs <= 0) throw new RangeError('timeLimit');
        this.layout = layout;
        this.timeLimitMs = timeLimitMs;
        this.#now = now;
        this.#start = now();
        this.rayScore = 0;
        this.penaltyScore = 0;
        this.raysFired = 0;
        this.result = null;
    }

    get markers() { return this.#markers; }
    /** Cell indexes of the guesses. */
    get guesses() { return this.#guesses; }
    /** Ports in the order they were fired (the online service replays them to check the score). */
    get firedPorts() { return this.#firedPorts; }
    get isOver() { return this.result !== null; }
    /** The score so far. */
    get score() { return this.rayScore + this.penaltyScore; }
    /** The guesses of every check that had wrong atoms, as cell names (the online service replays them). */
    wrongCheckNames() {
        const { cellName, cellFromIndex } = this.layout.geometry;
        return this.#wrongChecks.map((check) => check.map((i) => cellName(cellFromIndex(i))));
    }

    get elapsedMs() {
        if (this.#finalDurationMs !== null) return this.#finalDurationMs;
        const elapsed = this.#now() - this.#start;
        return this.timeLimitMs !== null && elapsed > this.timeLimitMs ? this.timeLimitMs : elapsed;
    }

    get remainingMs() {
        return this.timeLimitMs === null ? null : this.timeLimitMs - this.elapsedMs;
    }

    canFire(port) {
        return !this.isOver && this.layout.geometry.isPort(port) && !this.#markers.has(port);
    }

    /** Fires a ray. Returns null if the game is over, time ran out, or the port was already used. */
    fire(port) {
        if (this.updateClock() || !this.canFire(port)) return null;
        const ray = trace(this.layout, port);
        this.raysFired++;
        this.rayScore += RAY_COST;
        this.#firedPorts.push(port);
        switch (ray.outcome) {
            case RayOutcome.Hit:
                this.#markers.set(port, { port, kind: MarkerKind.Hit, detourNumber: 0 });
                break;
            case RayOutcome.Reflection:
                this.#markers.set(port, { port, kind: MarkerKind.Reflection, detourNumber: 0 });
                break;
            default:
                this.#detourCount++;
                this.#markers.set(port, { port, kind: MarkerKind.Detour, detourNumber: this.#detourCount });
                this.#markers.set(ray.exit, { port: ray.exit, kind: MarkerKind.Detour, detourNumber: this.#detourCount });
        }
        return ray;
    }

    canGuess(c) {
        const { contains, cellIndex } = this.layout.geometry;
        return !this.isOver && contains(c) && (this.#guesses.has(cellIndex(c)) || this.#guesses.size < this.layout.count);
    }

    /** Places or removes a guess. At most as many guesses as there are atoms. */
    toggleGuess(c) {
        if (this.updateClock() || !this.canGuess(c)) return false;
        const i = this.layout.geometry.cellIndex(c);
        if (!this.#guesses.delete(i)) this.#guesses.add(i);
        return true;
    }

    /** True when every atom has a guess and the guesses changed since the last wrong check. */
    get canCheck() {
        if (this.isOver || this.#guesses.size !== this.layout.count) return false;
        const last = this.#wrongChecks.at(-1);
        return !last || last.some((i) => !this.#guesses.has(i));
    }

    /**
     * Checks the guesses. All right: the game is solved and over. Otherwise each wrong atom costs WRONG_ATOM_COST
     * and the game goes on. Returns { wrongCount, penalty, result } (result is null while the game goes on).
     */
    check() {
        if (this.updateClock()) return { wrongCount: 0, penalty: 0, result: this.result };
        if (!this.canCheck) throw new Error('Place one guess per atom, and change them after a wrong check, before checking.');
        const { cellFromIndex } = this.layout.geometry;
        const wrongCount = [...this.#guesses].filter((i) => !this.layout.contains(cellFromIndex(i))).length;
        if (wrongCount === 0) return { wrongCount: 0, penalty: 0, result: this.#end(GameOutcome.Solved) };
        const penalty = WRONG_ATOM_COST * wrongCount;
        this.penaltyScore += penalty;
        this.#wrongChecks.push([...this.#guesses].sort((a, b) => a - b));
        return { wrongCount, penalty, result: null };
    }

    giveUp() {
        return this.result ?? this.#end(GameOutcome.GaveUp);
    }

    /** Call regularly in timed games. Returns true if the game is over because time ran out. */
    updateClock() {
        if (this.result !== null) return this.result.outcome === GameOutcome.TimedOut;
        if (this.timeLimitMs !== null && this.#now() - this.#start >= this.timeLimitMs) {
            this.#end(GameOutcome.TimedOut);
            return true;
        }
        return false;
    }

    /** Guesses as cell names ("B2"), for the online service. */
    guessNames() {
        const { cellName, cellFromIndex } = this.layout.geometry;
        return [...this.#guesses].map((i) => cellName(cellFromIndex(i)));
    }

    #end(outcome) {
        this.#finalDurationMs = Math.round(this.elapsedMs);
        const { cellIndex, cellFromIndex } = this.layout.geometry;
        const guesses = [...this.#guesses].map(cellFromIndex);
        const correct = guesses.filter((c) => this.layout.contains(c));
        const wrong = guesses.filter((c) => !this.layout.contains(c));
        const missed = this.layout.atoms.filter((a) => !this.#guesses.has(cellIndex(a)));
        const score = this.score + MISSED_ATOM_COST * missed.length;
        this.result = {
            outcome,
            score,
            durationMs: this.#finalDurationMs,
            raysFired: this.raysFired,
            correct: new Set(correct.map(cellIndex)),
            wrong: new Set(wrong.map(cellIndex)),
            missed: new Set(missed.map(cellIndex)),
            isSolved: outcome === GameOutcome.Solved,
        };
        return this.result;
    }
}

/** Traces every port for a layout, numbering detours in port order. Used by the editor preview. */
export function traceAll(layout) {
    const markers = new Map();
    if (layout.count === 0) return markers;
    let detour = 0;
    for (let port = 1; port <= layout.geometry.portCount; port++) {
        if (markers.has(port)) continue;
        const ray = trace(layout, port);
        if (ray.outcome === RayOutcome.Hit) markers.set(port, { port, kind: MarkerKind.Hit, detourNumber: 0 });
        else if (ray.outcome === RayOutcome.Reflection) markers.set(port, { port, kind: MarkerKind.Reflection, detourNumber: 0 });
        else {
            detour++;
            markers.set(port, { port, kind: MarkerKind.Detour, detourNumber: detour });
            markers.set(ray.exit, { port: ray.exit, kind: MarkerKind.Detour, detourNumber: detour });
        }
    }
    return markers;
}
