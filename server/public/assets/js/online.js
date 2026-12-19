// Port of src/BlackBox/Services/OnlineService.cs for the web: when a user is signed in, their finished plays and
// their games go to the server. Changes wait in an outbox (localStorage) until the server has them, so a network
// hiccup loses nothing. Guests never upload.
import { ApiError } from './api.js';
import { GameOrigin } from './library.js';

export class OnlineService extends EventTarget {
    #busy = false;
    #shownBadges = new Set();

    /**
     * @param {import('./api.js').Api} api
     * @param {import('./library.js').Library} library
     * @param {{userId: string, username: string, playerId: string}|null} user
     * @param {(message: string) => void} notice shows a message to the player
     */
    constructor(api, library, user, notice) {
        super();
        this.api = api;
        this.library = library;
        this.user = user;
        this.notice = notice;
        this.lastError = null;
        this.lastSync = null;
        this.isSyncing = false;
        this.outboxKey = user ? `blackbox.outbox.${user.userId}` : null;
        this.outbox = this.#loadOutbox();
    }

    get isSignedIn() {
        return this.user !== null;
    }

    get waiting() {
        return this.outbox.length;
    }

    /** True when this user made the game (so they may rename or delete it online). */
    isLocalCreator(game) {
        return this.isSignedIn && (game.origin === GameOrigin.Created || game.origin === GameOrigin.Random)
            && String(game.author).toLowerCase() === this.user.username.toLowerCase();
    }

    /**
     * A play was finished: share it (and its game, if the server doesn't have it yet).
     * Like the app, random games stay in this browser unless the same game is already online.
     */
    scoreFinished(game, play, rays, guesses, checks = []) {
        if (!this.isSignedIn || (game.origin === GameOrigin.Random && !game.onServer)) return;
        this.#queueGame(game);
        this.#push({
            kind: 'score', code: game.code, scoreId: play.scoreId,
            body: {
                scoreId: play.scoreId, outcome: play.outcome, rays, guesses, checks, gameTimeMs: Math.max(1, Math.round(play.durationMs)),
                timeLimitSeconds: play.timeLimitMs != null ? Math.round(play.timeLimitMs / 1000) : null,
                playedAt: play.playedAt, score: play.score,
            },
        });
        this.flush();
    }

    /** A game made in the editor is shared, unless the same atoms are online already (then the player is told). */
    async gameCreated(game) {
        if (!this.isSignedIn || game.origin === GameOrigin.Random) return;
        try {
            const existing = await this.api.game(game.code);
            game.onServer = true;
            this.library.save();
            this.notice(`This game already exists online as "${existing.name}"${existing.createdBy?.name ? ` by ${existing.createdBy.name}` : ''}. It was saved here but not uploaded.`);
            this.#changed();
            return;
        } catch {
            // Not online yet (404), or offline: queue it. The server never makes a second copy of the same atoms.
        }
        this.#queueGame(game, true);
        this.flush();
    }

    gameRenamed(game) {
        if (!this.isSignedIn || !game.onServer || !this.isLocalCreator(game)) return;
        this.#push({ kind: 'rename', code: game.code, name: game.name });
        this.flush();
    }

    gameDeletedOnline(game) {
        if (!this.isSignedIn) return;
        this.outbox = this.outbox.filter((item) => item.code !== game.code);
        this.#push({ kind: 'delete', code: game.code });
        this.flush();
    }

    /** Sends everything waiting. Errors leave items in the outbox (except ones the server will never accept). */
    async flush() {
        if (!this.isSignedIn || this.#busy || this.outbox.length === 0) {
            this.#changed();
            return;
        }
        this.#busy = true;
        try {
            while (this.outbox.length > 0) {
                const item = this.outbox[0];
                try {
                    await this.#send(item);
                    this.lastError = null;
                } catch (e) {
                    if (!(e instanceof ApiError)) throw e;
                    if (e.status === 0 || e.status >= 500 || e.status === 429) {
                        this.lastError = e.message;
                        break; // try again later
                    }
                    if (e.status === 401 || e.errors.userStatus === 'paused' || e.errors.twoFactor === 'setup_required') {
                        this.lastError = e.message;
                        this.notice(e.message);
                        break; // keep it: it can go once the user may upload again
                    }
                    // Refused for good (impossible play, game deleted, banned, ...): drop it.
                    this.lastError = e.message;
                }
                this.outbox.shift();
                this.#saveOutbox();
            }
            if (this.outbox.length === 0) this.lastSync = new Date();
        } finally {
            this.#busy = false;
            this.library.save();
            this.#changed();
        }
    }

    /** Sends what is waiting and downloads every online game with all plays into the library. */
    async syncAll() {
        if (!this.isSignedIn || this.isSyncing) return null;
        this.isSyncing = true;
        this.#changed();
        try {
            await this.flush();
            const games = await this.api.downloadAll(false);
            const result = this.library.mergeOnline(games, true);
            this.library.save();
            this.lastSync = new Date();
            this.lastError = null;
            return result;
        } catch (e) {
            this.lastError = e instanceof ApiError ? e.message : 'The server could not be reached.';
            return null;
        } finally {
            this.isSyncing = false;
            this.#changed();
        }
    }

    /**
     * Syncs when the library is opened, unless one was started less than a minute ago (like
     * OnlineService.SyncIfDueAsync). Returns the merge result, or null when nothing was downloaded.
     */
    async syncIfDue() {
        const now = Date.now();
        const last = Math.max(this.#lastAutoSync, this.lastSync?.getTime() ?? 0);
        if (!this.isSignedIn || this.isSyncing || now - last < 60000) return null;
        this.#lastAutoSync = now;
        return this.syncAll();
    }

    #lastAutoSync = 0;

    /** The signed-in user's badges (null for guests or offline); new ones are announced. */
    async checkRewards() {
        if (!this.isSignedIn) return null;
        try {
            const result = await this.api.myAchievements();
            this.#unlocked(result.unseen);
            return result;
        } catch {
            return null;
        }
    }

    /** The how-to-play guide was finished: the "Learner" badge. */
    async guideFinished() {
        if (!this.isSignedIn) return;
        try {
            this.#unlocked((await this.api.guideDone()).unlocked);
        } catch {
            // Offline: it is earned the next time.
        }
    }

    /**
     * Badges the server says were unlocked and not shown yet: raises "unlocked" (app.js shows them) once per badge
     * and tells the server they were shown.
     */
    #unlocked(list) {
        const fresh = (list ?? []).filter((b) => !this.#shownBadges.has(b.id));
        if (fresh.length === 0) return;
        fresh.forEach((b) => this.#shownBadges.add(b.id));
        this.dispatchEvent(new CustomEvent('unlocked', { detail: fresh }));
        this.api.seenAchievements(fresh.map((b) => b.id)).catch(() => {});
    }

    /** At sign-in: get this user's own games and plays from other browsers and the app. */
    async syncMine() {
        if (!this.isSignedIn) return;
        try {
            const games = await this.api.downloadAll(true);
            this.library.mergeOnline(games, false);
            this.library.save();
            this.#changed();
        } catch {
            // Offline: the library works without it.
        }
        await this.flush();
    }

    async #send(item) {
        const game = this.library.games.find((g) => g.code === item.code);
        switch (item.kind) {
            case 'game': {
                const result = await this.api.uploadGame(item.code, game?.name ?? item.name, item.type);
                if (game) game.onServer = true;
                this.#unlocked(result?.unlocked);
                return result;
            }
            case 'score': {
                const saved = await this.api.submitScore(item.code, item.body);
                const play = game?.plays.find((p) => p.scoreId === item.scoreId);
                if (play) play.onlineId = saved.id;
                this.#unlocked(saved?.unlocked);
                return saved;
            }
            case 'rename':
                return this.api.renameGame(item.code, item.name);
            case 'delete':
                try {
                    return await this.api.deleteGame(item.code);
                } catch (e) {
                    if (e instanceof ApiError && e.status === 404) return null;
                    throw e;
                }
            default:
                return null;
        }
    }

    #queueGame(game, force = false) {
        // Puzzles are on the server already (a play of one never uploads the game).
        if (game.origin === GameOrigin.Puzzle || (game.onServer && !force) || this.outbox.some((item) => item.kind === 'game' && item.code === game.code)) return;
        this.#push({ kind: 'game', code: game.code, name: game.name, type: game.origin === GameOrigin.Random ? 'Random' : 'Created' });
    }

    #push(item) {
        this.outbox.push(item);
        this.#saveOutbox();
    }

    #loadOutbox() {
        if (!this.outboxKey) return [];
        try {
            const items = JSON.parse(localStorage.getItem(this.outboxKey) ?? '[]');
            return Array.isArray(items) ? items : [];
        } catch {
            return [];
        }
    }

    #saveOutbox() {
        if (!this.outboxKey) return;
        try {
            localStorage.setItem(this.outboxKey, JSON.stringify(this.outbox));
        } catch {
            // storage blocked: the outbox lives on until the page closes
        }
    }

    #changed() {
        this.dispatchEvent(new Event('changed'));
    }
}
