// The premade puzzles (web only, docs/plan-web-game.md): the list per board size from GET /puzzles, with the
// player's stars. Stars come from the best solve on the server (signed in: every browser and the app) and in this
// browser's library, whichever is better.
import { SIZE } from './core/board.js';
import { starsFor } from './core/stars.js';
import { bestFor } from './library.js';

export class PuzzleService {
    #lists = new Map(); // size -> raw items from the server
    #sizes = null;

    /** @param {import('./api.js').Api} api @param {import('./library.js').Library} library */
    constructor(api, library) {
        this.api = api;
        this.library = library;
    }

    /** [{ size, puzzles }] for the sizes that have puzzles. */
    async sizes() {
        this.#sizes ??= (await this.api.puzzles()).sizes;
        return this.#sizes;
    }

    /**
     * Every puzzle of an n×n board, easy to hard: { code, name, number, atoms, norm, difficulty, solvers, best, stars }.
     * `fresh` asks the server again (after a play, the server's best may have changed).
     */
    async list(size = SIZE, { fresh = false } = {}) {
        if (fresh || !this.#lists.has(size)) {
            const result = await this.api.puzzles(size);
            this.#sizes = result.sizes;
            this.#lists.set(size, result.items);
        }
        return this.#withStars(this.#lists.get(size));
    }

    /** The list as far as it is known without the server (null when it was never loaded). */
    cached(size) {
        return this.#lists.has(size) ? this.#withStars(this.#lists.get(size)) : null;
    }

    /**
     * The puzzle to play after `code`: the next one in the list (going round) the player has not solved, else the
     * next one under three stars. Null when every puzzle has three stars.
     */
    async next(size, code = null) {
        const list = await this.list(size);
        const start = list.findIndex((p) => p.code === code) + 1;
        const round = [...list.slice(start), ...list.slice(0, start)].filter((p) => p.code !== code);
        return round.find((p) => p.stars === 0) ?? round.find((p) => p.stars < 3) ?? null;
    }

    /** The library game for a puzzle (added if new). */
    gameOf(puzzle) {
        const game = this.library.addPuzzle(puzzle);
        this.library.save();
        return game;
    }

    #withStars(items) {
        const player = this.library.currentPlayer;
        const games = new Map(this.library.games.map((g) => [g.code, g]));
        return items.map((p) => {
            const game = games.get(p.code);
            const local = game ? bestFor(game, player)?.score ?? null : null;
            const best = p.best == null ? local : local == null ? p.best : Math.min(p.best, local);
            return { ...p, number: numberOf(p.name), best, stars: starsFor(best, p.norm) };
        });
    }
}

/** "Puzzle 8×8 #12" → 12 (null for another name). */
export function numberOf(name) {
    const m = /#(\d+)$/.exec(String(name ?? ''));
    return m ? Number(m[1]) : null;
}
