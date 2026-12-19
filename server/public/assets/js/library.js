// Port of src/BlackBox.Core/Library/GameLibrary.cs and SavedGame.cs: every saved game with its play history,
// and the settings, kept in the browser (localStorage). Guests have one library; each signed-in user has their own.
import { SIZE, isBoardSize } from './core/board.js';
import { Layout, MIN_ATOMS, maxAtoms } from './core/layout.js';

// Puzzle: a premade puzzle from the server (web only, docs/plan-web-game.md).
export const GameOrigin = Object.freeze({ Created: 'Created', Random: 'Random', Imported: 'Imported', Legacy: 'Legacy', Online: 'Online', Puzzle: 'Puzzle' });
export const MAX_PLAYER_NAME = 40;
const VERSION = 1;

export function defaultSettings() {
    return {
        playerName: 'Player 1',
        players: [],
        randomAtomCount: 4,
        timeLimitMinutes: 0,
        soundEnabled: true,
        soundVolume: 0.7,
        leaderboardOrder: 'Points',
        musicEnabled: true,
        musicVolume: 0.3,
        sounds: {},  // effect -> { source: "builtin:Name" | "file:name" | "none", volume }
        // Web only (docs/plan-web-game.md): looks and tips.
        detourTheme: 'numbers',
        atomStyle: 'classic',
        showTips: true,
        tipIndex: -1,
        randomBoardSize: SIZE, // board for new random games (6..15)
        puzzleSize: SIZE, // board shown on the Puzzles page
    };
}

/** A random GUID (crypto.randomUUID only exists on HTTPS pages; this works everywhere). */
export function uuid() {
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const hex = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
/** A game's norm (the score to beat) and difficulty (1-4) from the server, null when it has none. Web only. */
const normOf = (g) => ({
    norm: Number.isInteger(g?.norm) && g.norm > 0 ? g.norm : null,
    difficulty: Number.isInteger(g?.difficulty) && g.difficulty >= 1 && g.difficulty <= 4 ? g.difficulty : null,
});
const eq = (a, b) => String(a ?? '').toLowerCase() === String(b ?? '').toLowerCase();
const time = (iso) => (iso ? Date.parse(iso) : 0);

// ----- one game (SavedGame) -----

export const atomCount = (game) => Layout.parse(game.code).count;
/** The game's board size (8 for classic games). */
export const boardSize = (game) => Layout.sizeOfCode(game.code) ?? SIZE;
export const displayCode = (game) => Layout.formatCode(game.code);
export const playCount = (game) => game.plays.length;
export const solvedCount = (game) => game.plays.filter((p) => p.outcome === 'Solved').length;
export const isSolved = (play) => play.outcome === 'Solved';
/** Whether this player has played the game (solved or not). */
export const hasPlayed = (game, player) => game.plays.some((p) => eq(p.player, player));
/** Whether this player has solved the game. */
export const hasSolved = (game, player) => game.plays.some((p) => isSolved(p) && eq(p.player, player));
const byScore = (a, b) => a.score - b.score || a.durationMs - b.durationMs;
const byTime = (a, b) => a.durationMs - b.durationMs || a.score - b.score;

/** The best solved play: lowest score, then fastest. */
export function best(game) {
    return game.plays.filter(isSolved).sort(byScore)[0] ?? null;
}

/** One player's best solved play of this game. */
export function bestFor(game, player) {
    return game.plays.filter((p) => isSolved(p) && eq(p.player, player)).sort(byScore)[0] ?? null;
}

/** The best solved plays (several can be by the same player), best first. */
export function topPlays(game, order = 'Points', count = 10) {
    const sorted = game.plays.filter(isSolved).sort((a, b) => (order === 'Time' ? byTime(a, b) : byScore(a, b)) || time(a.playedAt) - time(b.playedAt));
    return sorted.slice(0, count);
}

/** Each player's best solved play, best first. */
export function leaderboard(game) {
    const bestByPlayer = new Map();
    for (const p of game.plays.filter(isSolved)) {
        const key = String(p.player).toLowerCase();
        const current = bestByPlayer.get(key);
        if (!current || byScore(p, current) < 0) bestByPlayer.set(key, p);
    }
    return [...bestByPlayer.values()].sort(byScore);
}

export function bestTime(game) {
    const times = game.plays.filter(isSolved).map((p) => p.durationMs);
    return times.length ? Math.min(...times) : null;
}

export function lastPlayed(game) {
    return game.plays.length ? game.plays.reduce((m, p) => (time(p.playedAt) > time(m) ? p.playedAt : m), game.plays[0].playedAt) : null;
}

/** When this game was last played in this browser (downloaded plays don't count). */
export function lastPlayedHere(game) {
    const own = game.plays.filter((p) => !p.fromOnline);
    return own.length ? own.reduce((m, p) => (time(p.playedAt) > time(m) ? p.playedAt : m), own[0].playedAt) : null;
}

export class LibraryError extends Error {}

export class Library {
    /** @param {string|null} key localStorage key, or null for a library that is not saved (tests) */
    constructor(key) {
        this.key = key;
        this.settings = defaultSettings();
        this.games = [];
    }

    load() {
        let data = null;
        if (this.key) {
            try {
                data = JSON.parse(localStorage.getItem(this.key) ?? 'null');
            } catch {
                data = null; // damaged or blocked storage: start fresh
            }
        }
        this.settings = { ...defaultSettings(), ...(data?.settings ?? {}) };
        if (!isBoardSize(this.settings.randomBoardSize)) this.settings.randomBoardSize = SIZE;
        if (!isBoardSize(this.settings.puzzleSize)) this.settings.puzzleSize = SIZE;
        this.games = (data?.games ?? []).filter((g) => g && Layout.tryParse(g.code)).map((g) => ({
            id: g.id ?? uuid(), name: String(g.name ?? ''), code: g.code, origin: g.origin ?? GameOrigin.Imported,
            createdAt: g.createdAt ?? new Date().toISOString(), author: g.author ?? '', plays: Array.isArray(g.plays) ? g.plays : [],
            onServer: !!g.onServer, ...normOf(g),
        }));
        this.#normalizePlayers();
        return this;
    }

    save() {
        if (!this.key) return;
        try {
            localStorage.setItem(this.key, JSON.stringify({ version: VERSION, settings: this.settings, games: this.games }));
        } catch {
            // Storage full or blocked (private window): the library lives on until the page is closed.
        }
    }

    find(id) {
        return this.games.find((g) => g.id === id) ?? null;
    }

    findByLayout(layout) {
        const code = layout.code;
        return this.games.find((g) => g.code === code) ?? null;
    }

    nameExists(name, except = null) {
        return this.games.some((g) => g !== except && eq(g.name, String(name).trim()));
    }

    /** An error message for an invalid name, or null when the name can be used. */
    validateName(name, except = null) {
        if (!name || !String(name).trim()) return 'Enter a name.';
        if (String(name).trim().length > 60) return 'Use at most 60 characters.';
        if (this.nameExists(name, except)) return `A game called "${String(name).trim()}" already exists.`;
        return null;
    }

    /** An error message if this layout can't be saved as a new game, or null when it can. */
    validateLayout(layout, except = null) {
        if (layout.count < MIN_ATOMS) return 'Place at least one atom.';
        if (layout.count > maxAtoms(layout.size)) return `Use at most ${maxAtoms(layout.size)} atoms.`;
        const existing = this.findByLayout(layout);
        if (existing && existing !== except) return `This layout is already saved as "${existing.name}".`;
        return null;
    }

    uniqueName(baseName) {
        if (!this.nameExists(baseName)) return baseName;
        for (let i = 2; ; i++) {
            const candidate = `${baseName} (${i})`;
            if (!this.nameExists(candidate)) return candidate;
        }
    }

    addCreated(name, layout) {
        return this.#add(name, layout, GameOrigin.Created);
    }

    /** Adds a game from a shared code. If the layout is already saved, returns the existing game. */
    import(layout, name = null) {
        return this.findByLayout(layout) ?? this.#add(this.uniqueName(name && name.trim() ? name.trim() : 'Imported game'), layout, GameOrigin.Imported);
    }

    /**
     * The saved game for a premade puzzle (an item of GET /puzzles), added if it is new. A game already saved with
     * these atoms becomes the puzzle (it keeps its name and plays) and gets the puzzle's norm.
     */
    addPuzzle(puzzle) {
        const layout = Layout.parse(puzzle.code);
        let game = this.findByLayout(layout);
        if (!game) {
            game = { id: uuid(), name: this.uniqueName(puzzle.name), code: layout.code, origin: GameOrigin.Puzzle,
                createdAt: new Date().toISOString(), author: '', plays: [], onServer: true, ...normOf(puzzle) };
            this.games.push(game);
            return game;
        }
        if (game.origin !== GameOrigin.Created) game.origin = GameOrigin.Puzzle;
        game.onServer = true;
        Object.assign(game, normOf(puzzle));
        return game;
    }

    /** The saved game for a random layout, added as "Random #n" if it is new. */
    getOrAddRandom(layout) {
        const existing = this.findByLayout(layout);
        if (existing) return existing;
        const next = this.games.filter((g) => g.origin === GameOrigin.Random).length + 1;
        return this.#add(this.uniqueName(`Random #${next}`), layout, GameOrigin.Random);
    }

    rename(game, newName) {
        const error = this.validateName(newName, game);
        if (error) throw new LibraryError(error);
        game.name = newName.trim();
    }

    /** Changes the atoms of a game. Its play history no longer applies, so it is cleared. */
    changeLayout(game, layout) {
        const error = this.validateLayout(layout, game);
        if (error) throw new LibraryError(error);
        if (game.code === layout.code) return;
        game.code = layout.code;
        game.plays = [];
        game.onServer = false;
        game.norm = null; // the norm was for the old atoms
        game.difficulty = null;
    }

    delete(game) {
        this.games = this.games.filter((g) => g !== game);
    }

    /** Records a finished play; gives it its own id for the online service. */
    recordPlay(game, play) {
        if (!this.games.includes(game)) throw new Error('Game is not in this library.');
        const record = { scoreId: uuid(), onlineId: null, fromOnline: false, ...play };
        game.plays.push(record);
        return record;
    }

    topPlays(game, order, count) {
        return topPlays(game, order, count);
    }

    /** Players ordered by how many games they lead, then by how many different games they have solved. */
    /** The games "Play next game" and "Play a random game" choose from: every game except random ones, oldest first. */
    playableGames() {
        return this.games.filter((g) => g.origin !== GameOrigin.Random)
            .sort((a, b) => time(a.createdAt) - time(b.createdAt) || (a.name < b.name ? -1 : a.name > b.name ? 1 : 0));
    }

    /**
     * The game to play after `current`: the next one (going round) this player has not played, else the next one
     * they have not solved. Never `current` itself; null when there is none. Like GameLibrary.NextToPlay.
     */
    nextToPlay(current, player) {
        const games = this.playableGames();
        const start = games.indexOf(current) + 1; // 0 when current is null or a random game
        const round = [...games.slice(start), ...games.slice(0, start)].filter((g) => g !== current);
        return round.find((g) => !hasPlayed(g, player)) ?? round.find((g) => !hasSolved(g, player)) ?? null;
    }

    /** A random game this player has not played, else one they have not solved; never `except`. Null when there is none. */
    randomToPlay(player, random = Math.random, except = null) {
        const games = this.playableGames().filter((g) => g !== except);
        let pool = games.filter((g) => !hasPlayed(g, player));
        if (pool.length === 0) pool = games.filter((g) => !hasSolved(g, player));
        return pool.length ? pool[Math.floor(random() * pool.length)] : null;
    }

    standings() {
        const names = [];
        for (const g of this.games) for (const p of g.plays) {
            if (p.player && p.player.trim() && !names.some((n) => eq(n, p.player))) names.push(p.player);
        }
        return names.map((name) => ({
            player: name,
            firstPlaces: this.games.filter((g) => { const top = leaderboard(g)[0]; return top && eq(top.player, name); }).length,
            gamesSolved: this.games.filter((g) => bestFor(g, name) !== null).length,
            plays: this.games.reduce((sum, g) => sum + g.plays.filter((p) => eq(p.player, name)).length, 0),
        })).sort((a, b) => b.firstPlaces - a.firstPlaces || b.gamesSolved - a.gamesSolved || a.plays - b.plays
            || a.player.localeCompare(b.player, undefined, { sensitivity: 'base' }));
    }

    // ----- online -----

    /**
     * Merges a download from the online service: new games are added (origin Online), every play from the server
     * becomes a play here (this browser's own plays are recognised by their id and not added twice), and plays and
     * games deleted on the server are removed again. Games made or played here are never removed.
     * @param {Array} serverGames items from GET /api/v1/sync
     * @param {boolean} complete true when serverGames is everything on the server (not just "mine")
     */
    mergeOnline(serverGames, complete = true) {
        let gamesAdded = 0, gamesRemoved = 0, playsAdded = 0, playsRemoved = 0;
        const onServer = new Set();
        for (const remote of serverGames) {
            const layout = Layout.tryParse(remote.code);
            if (!layout) continue;
            onServer.add(layout.code);
            let game = this.findByLayout(layout);
            let remoteName = (remote.name ?? '').trim() || 'Online game';
            if (remoteName.length > 60) remoteName = remoteName.slice(0, 60);
            if (!game) {
                game = { id: uuid(), name: this.uniqueName(remoteName), code: layout.code,
                    origin: remote.type === 'Puzzle' ? GameOrigin.Puzzle : GameOrigin.Online,
                    createdAt: remote.createdAt ?? new Date().toISOString(), author: remote.createdBy?.name ?? '', plays: [], onServer: true };
                this.games.push(game);
                gamesAdded++;
            } else if (game.origin === GameOrigin.Online || game.origin === GameOrigin.Puzzle) {
                // Someone else's game: follow renames on the server.
                if (game.name !== remoteName && !this.nameExists(remoteName, game)) game.name = remoteName;
                game.author = remote.createdBy?.name ?? game.author;
            }
            if ('norm' in remote) Object.assign(game, normOf(remote));
            const serverIds = new Set((remote.scores ?? []).map((s) => s.id));
            const before = game.plays.length;
            game.plays = game.plays.filter((p) => !(p.fromOnline && p.onlineId != null && !serverIds.has(p.onlineId)));
            playsRemoved += before - game.plays.length;
            for (const score of remote.scores ?? []) {
                const known = game.plays.find((p) => p.onlineId === score.id);
                if (known) {
                    if (known.fromOnline && score.playerName) known.player = score.playerName; // the player was renamed
                    continue;
                }
                const own = game.plays.find((p) => !p.fromOnline && p.onlineId == null && p.scoreId && p.scoreId === score.scoreId);
                if (own) {
                    own.onlineId = score.id;
                    continue;
                }
                if (!['Solved', 'Failed', 'TimedOut', 'GaveUp'].includes(score.outcome)) continue;
                game.plays.push({
                    fromOnline: true, onlineId: score.id, scoreId: score.scoreId ?? null, player: score.playerName ?? '',
                    outcome: score.outcome, score: score.score, durationMs: score.gameTimeMs,
                    timeLimitMs: score.timeLimitSeconds != null ? score.timeLimitSeconds * 1000 : null,
                    raysFired: score.raysFired, playedAt: score.playedAt ?? score.addedAt,
                });
                playsAdded++;
            }
        }
        for (const game of this.games) {
            if (onServer.has(game.code)) game.onServer = true;
            else if (complete) game.onServer = false;
        }
        if (complete) {
            // Someone else's games that are gone from the server (and were never played here) go too.
            const fromServer = (g) => g.origin === GameOrigin.Online || g.origin === GameOrigin.Puzzle;
            for (const game of this.games.filter((g) => fromServer(g) && !onServer.has(g.code))) {
                const before = game.plays.length;
                game.plays = game.plays.filter((p) => !p.fromOnline);
                playsRemoved += before - game.plays.length;
                if (game.plays.length === 0) {
                    this.games = this.games.filter((g) => g !== game);
                    gamesRemoved++;
                }
            }
        }
        return { gamesAdded, gamesRemoved, playsAdded, playsRemoved, gamesOnServer: onServer.size };
    }

    // ----- players -----

    get players() {
        return this.settings.players;
    }

    get currentPlayer() {
        return this.settings.playerName;
    }

    validatePlayerName(name, except = null) {
        if (!name || !String(name).trim()) return 'Enter a name.';
        if (String(name).trim().length > MAX_PLAYER_NAME) return `Use at most ${MAX_PLAYER_NAME} characters.`;
        if (this.settings.players.some((p) => p !== except && eq(p, String(name).trim()))) return `There is already a player called "${String(name).trim()}".`;
        return null;
    }

    /** Adds a player and makes them the current player. */
    addPlayer(name) {
        const error = this.validatePlayerName(name);
        if (error) throw new LibraryError(error);
        name = name.trim();
        this.settings.players.push(name);
        this.settings.playerName = name;
        return name;
    }

    selectPlayer(name) {
        const player = this.settings.players.find((p) => eq(p, name));
        if (!player) throw new LibraryError(`There is no player called "${name}".`);
        this.settings.playerName = player;
    }

    /** Renames a player. Their plays and the games they made move to the new name. */
    renamePlayer(oldName, newName) {
        const index = this.settings.players.indexOf(oldName);
        if (index < 0) throw new LibraryError(`There is no player called "${oldName}".`);
        const error = this.validatePlayerName(newName, oldName);
        if (error) throw new LibraryError(error);
        newName = newName.trim();
        this.settings.players[index] = newName;
        if (this.settings.playerName === oldName) this.settings.playerName = newName;
        for (const game of this.games) {
            if (game.author === oldName) game.author = newName;
            for (const play of game.plays) if (play.player === oldName) play.player = newName;
        }
    }

    /** Removes a player from the list. Their plays stay in the history. */
    removePlayer(name) {
        if (this.settings.players.length <= 1) throw new LibraryError('There must be at least one player.');
        this.settings.players = this.settings.players.filter((p) => p !== name);
        if (this.settings.playerName === name) this.settings.playerName = this.settings.players[0];
    }

    /** A signed-in user always plays under their username (no other players). */
    useAccount(username) {
        this.settings.players = [username];
        this.settings.playerName = username;
    }

    #normalizePlayers() {
        const clean = [];
        for (const raw of [...(this.settings.players ?? []), this.settings.playerName]) {
            const name = String(raw ?? '').trim();
            if (name.length > 0 && name.length <= MAX_PLAYER_NAME && !clean.some((p) => eq(p, name))) clean.push(name);
        }
        if (clean.length === 0) clean.push('Player 1');
        this.settings.players = clean;
        this.settings.playerName = clean.find((p) => eq(p, this.settings.playerName)) ?? clean[0];
    }

    #add(name, layout, origin) {
        const nameError = this.validateName(name);
        if (nameError) throw new LibraryError(nameError);
        const layoutError = this.validateLayout(layout);
        if (layoutError) throw new LibraryError(layoutError);
        const game = { id: uuid(), name: name.trim(), code: layout.code, origin, createdAt: new Date().toISOString(),
            author: this.settings.playerName, plays: [], onServer: false, norm: null, difficulty: null };
        this.games.push(game);
        return game;
    }
}
