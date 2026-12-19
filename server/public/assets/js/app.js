// The BlackBox web game: start-up, the account strip, page navigation (like MainViewModel) and shared services.
import { Api } from './api.js';
import { SoundService } from './audio/sounds.js';
import { SoundEffect } from './audio/catalog.js';
import { Layout } from './core/layout.js';
import { Library } from './library.js';
import { OnlineService } from './online.js';
import { PuzzleService } from './puzzles.js';
import { accountPrompt, confirm, h, icon, toast } from './ui.js';
import { applyLooks } from './board-view.js';
import { editorPage } from './views/editor.js';
import { gamePage } from './views/game.js';
import { guidePage } from './views/guide.js';
import { homePage } from './views/home.js';
import { leaderboardsPage } from './views/leaderboards.js';
import { libraryPage } from './views/library.js';
import { lockedPage } from './views/locked.js';
import { puzzlesPage } from './views/puzzles.js';
import { rewardsPage } from './views/rewards.js';
import { settingsPage } from './views/settings.js';

const boot = JSON.parse(document.getElementById('bb-boot').textContent);
const base = boot.base;
const user = boot.user; // { userId, username, playerId } or null

const library = new Library(user ? `blackbox.library.user.${user.userId}` : 'blackbox.library.guest').load();
if (user) library.useAccount(user.username);
library.save();
applyLooks(library.settings);

const api = new Api(base, boot.csrf);
const online = new OnlineService(api, library, user, toast);
const puzzles = new PuzzleService(api, library);
const sounds = new SoundService(() => library.settings, `${base}/assets`, boot.musicTracks ?? []);

/** Everything a page needs. */
const app = {
    base, boot, user, library, api, online, sounds, puzzles,
    /** Not signed in (on a site with accounts): only random games. */
    isGuest: !!boot.accounts && !user,
    /** True when the player may use `what`; for a guest it shows the "needs a free account" dialog and returns false. */
    requireAccount(what) {
        if (!app.isGuest) return true;
        accountPrompt(base, what, !!boot.registrationOpen);
        return false;
    },
    save: () => library.save(),
    navigate,
    /** Starts a game. game: the saved game, or null for a new random layout. */
    play(layout, game, timeLimitMs) {
        pending = { layout, game, timeLimitMs };
        navigate('/play/game');
    },
    /** A new random layout with `atomCount` atoms on a `size`×`size` board (default 8×8). */
    playRandom(atomCount, timeLimitMs, size = 8) {
        app.play(Layout.random(atomCount, size), null, timeLimitMs);
    },
    url: (path) => base + path,
};

let pending = null;   // the game to start on /play
let current = null;   // { el, tryLeave?, onLeft? }
const main = document.getElementById('app');

const routes = [
    [/^\/play$/, () => homePage(app)],
    [/^\/play\/game$/, () => {
        if (!pending) return null;
        const { layout, game, timeLimitMs } = pending;
        pending = null;
        return gamePage(app, layout, game, timeLimitMs);
    }],
    [/^\/play\/([A-Za-z0-9-]{13,28})$/, (code) => {
        // A shared link: add the code to the library and play it.
        const layout = Layout.tryParse(code);
        if (!layout) return null;
        const game = library.import(layout);
        library.save();
        return gamePage(app, layout, game, timeFromSettings());
    }],
    [/^\/editor$/, () => (app.isGuest ? lockedEditor() : editorPage(app, null))],
    [/^\/editor\/([0-9a-f-]{36})$/, (id) => (app.isGuest ? lockedEditor() : library.find(id) ? editorPage(app, library.find(id)) : null)],
    [/^\/library$/, () => (app.isGuest ? lockedLibrary() : libraryPage(app, null))],
    [/^\/library\/([0-9a-f-]{36})$/, (id) => (app.isGuest ? lockedLibrary() : libraryPage(app, library.find(id)))],
    [/^\/leaderboards$/, () => leaderboardsPage(app, new URLSearchParams(location.search).get('online') !== '0')],
    [/^\/settings$/, () => settingsPage(app)],
    [/^\/guide$/, () => guidePage(app)],
    [/^\/rewards$/, () => rewardsPage(app)],
    [/^\/puzzles$/, () => puzzlesPage(app, Number(new URLSearchParams(location.search).get('size')) || null)],
];

function lockedLibrary() {
    return lockedPage(app, 'Game library', 'The game library keeps every game you play, make or download, with your results. It needs a free account.');
}

function lockedEditor() {
    return lockedPage(app, 'Create a game', 'Hide the atoms yourself and challenge everyone: making games needs a free account.');
}

function timeFromSettings() {
    const minutes = library.settings.timeLimitMinutes;
    return minutes ? minutes * 60000 : null;
}

function pathOf(url) {
    const path = new URL(url, location.href).pathname;
    return path.startsWith(base) ? path.slice(base.length) || '/' : path;
}

/** Shows a page. Leaving a page asks it first (a running game counts as given up). */
async function navigate(path, { replace = false, force = false } = {}) {
    if (!force && current?.tryLeave && !(await current.tryLeave())) return;
    const [pathname, search = ''] = path.split('?');
    if (replace) history.replaceState(null, '', base + path);
    else if (pathOf(location.href) + location.search !== path) history.pushState(null, '', base + path);
    render(pathname, search);
}

function render(pathname) {
    let page = null;
    for (const [pattern, make] of routes) {
        const m = pattern.exec(pathname);
        if (m) {
            page = make(...m.slice(1));
            break;
        }
    }
    if (!page) {
        history.replaceState(null, '', base + '/play');
        page = homePage(app);
    }
    current?.onLeft?.();
    library.save();
    current = page;
    main.replaceChildren(page.el);
    window.scrollTo(0, 0);
    sounds.setMusicWanted(!!page.wantsMusic);
    document.title = page.title ? `${page.title} · BlackBox` : 'BlackBox';
    page.onShown?.();
}

// New reward badges: a sound and a toast, and the page may show them too (the game's result card does).
online.addEventListener('unlocked', (e) => {
    const badges = e.detail;
    sounds.play(SoundEffect.Achievement);
    toast(badges.length === 1
        ? `🏅 Reward unlocked: ${badges[0].title}. ${badges[0].description}`
        : `🏅 ${badges.length} rewards unlocked: ${badges.map((b) => b.title).join(', ')}`);
    current?.onUnlocked?.(badges);
});

// Links inside the app navigate without reloading.
document.addEventListener('click', (e) => {
    const a = e.target.closest?.('a[data-link]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
    e.preventDefault();
    navigate(pathOf(a.href) + new URL(a.href).search);
});

let restoring = false;
window.addEventListener('popstate', async () => {
    if (restoring) {
        restoring = false;
        return;
    }
    if (current?.tryLeave && !(await current.tryLeave())) {
        restoring = true;
        history.forward();
        return;
    }
    render(pathOf(location.href));
});

// A running game counts as given up when the tab is closed (like closing the app).
window.addEventListener('pagehide', () => {
    current?.onUnload?.();
    library.save();
});

// ----- account strip -----

function accountBar() {
    const bar = document.getElementById('account');
    if (!boot.accounts) {
        bar.hidden = true;
        return;
    }
    if (user) {
        const logout = h('form', { method: 'post', action: `${base}/logout` },
            h('input', { type: 'hidden', name: '_csrf', value: boot.csrf }),
            h('button.btn.link.small', { type: 'submit' }, 'Sign out'));
        logout.addEventListener('submit', async (e) => {
            if (current?.tryLeave) {
                e.preventDefault();
                if (await current.tryLeave()) {
                    current = null;
                    logout.submit();
                }
            }
        });
        bar.replaceChildren(h('span.dot', { 'aria-hidden': 'true' }), h('span.who', user.username),
            h('a.btn.link.small', { href: `${base}/account` }, 'Account'), logout);
    } else {
        const next = encodeURIComponent(pathOf(location.href));
        bar.replaceChildren(icon('person'), h('span', 'Playing as a guest'),
            h('a.btn.link.small', { href: `${base}/login?next=${next}` }, 'Sign in'),
            boot.registrationOpen ? h('a.btn.small', { href: `${base}/register` }, 'Create account') : null);
    }
}

accountBar();
render(pathOf(location.href));
if (user) {
    online.syncMine();
    if (boot.twoFactorSetupRequired) {
        confirm('Two-factor authentication', 'This site requires two-factor authentication. Set it up now to share your scores?', 'Set up', 'Later')
            .then((yes) => yes && (location.href = `${base}/account/2fa`));
    }
}
