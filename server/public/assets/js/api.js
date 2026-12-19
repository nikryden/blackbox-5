// The JSON API (server/openapi.yaml) as the web game uses it: reading is public; changes send the session cookie
// and the X-CSRF-Token header. Port of the reading/writing parts of src/BlackBox.Core/Online/ApiClient.cs.

export class ApiError extends Error {
    constructor(status, problem) {
        super(problem?.detail || problem?.title || `HTTP ${status}`);
        this.status = status;
        this.problem = problem ?? {};
        this.errors = this.problem.errors ?? {};
    }
}

export class Api {
    /** @param {string} base site base path ('' at the root) @param {string} csrf */
    constructor(base, csrf) {
        this.base = base;
        this.csrf = csrf;
    }

    async request(method, path, body = undefined) {
        const headers = { Accept: 'application/json' };
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        if (method !== 'GET' && this.csrf) headers['X-CSRF-Token'] = this.csrf;
        let response;
        try {
            response = await fetch(`${this.base}/api/v1${path}`, {
                method, headers, credentials: 'same-origin', body: body === undefined ? undefined : JSON.stringify(body),
            });
        } catch {
            throw new ApiError(0, { title: 'Offline', detail: 'The server could not be reached.' });
        }
        if (response.status === 204) return null;
        let data = null;
        try {
            data = await response.json();
        } catch {
            data = null;
        }
        if (!response.ok) throw new ApiError(response.status, data);
        return data;
    }

    me() { return this.request('GET', '/auth/me'); }
    info() { return this.request('GET', ''); }

    /** size: only games on that board (web only; null = every size). */
    findGames({ q = '', sort = 'popular', page = 1, pageSize = 20, size = null } = {}) {
        const query = new URLSearchParams({ sort, page: String(page), pageSize: String(pageSize) });
        if (q.trim()) query.set('q', q.trim());
        if (size) query.set('size', String(size));
        return this.request('GET', `/games?${query}`);
    }

    leaderboard(code, byTime, limit = 10) {
        return this.request('GET', `/games/${encodeURIComponent(code)}/leaderboard?order=${byTime ? 'time' : 'points'}&limit=${limit}`);
    }

    standings(limit = 50) { return this.request('GET', `/leaderboard/players?limit=${limit}`); }
    /** The newest games, each with `leader` (best score by points, or null). */
    latestLeaders(limit = 5) { return this.request('GET', `/leaderboard/latest?limit=${limit}`); }

    /** Premade puzzles (web only): { sizes: [{ size, puzzles }], items } with every puzzle of `size` when given. */
    puzzles(size = null) { return this.request('GET', `/puzzles${size ? `?size=${size}` : ''}`); }

    // ----- rewards (badges) -----
    /** The signed-in user's badges, with `unseen` (not shown yet). */
    myAchievements() { return this.request('GET', '/achievements'); }
    /** Every badge, nothing unlocked (for guests). */
    achievementCatalog() { return this.request('GET', '/achievements/catalog'); }
    seenAchievements(ids) { return this.request('POST', '/achievements/seen', { ids }); }
    guideDone() { return this.request('POST', '/achievements/guide', {}); }

    sync(page = 1, pageSize = 100, mine = false) {
        return this.request('GET', `/sync?page=${page}&pageSize=${pageSize}${mine ? '&mine=1' : ''}`);
    }

    game(code) { return this.request('GET', `/games/${encodeURIComponent(code)}`); }
    uploadGame(code, name, type) { return this.request('POST', '/games', { code, name, type }); }
    renameGame(code, name) { return this.request('PATCH', `/games/${encodeURIComponent(code)}`, { name }); }
    deleteGame(code) { return this.request('DELETE', `/games/${encodeURIComponent(code)}`); }
    submitScore(code, score) { return this.request('POST', `/games/${encodeURIComponent(code)}/scores`, score); }

    /** Every page of /sync. */
    async downloadAll(mine = false) {
        const items = [];
        for (let page = 1; page < 10000; page++) {
            const result = await this.sync(page, 200, mine);
            items.push(...result.items);
            if (items.length >= result.total || result.items.length === 0) break;
        }
        return items;
    }
}
