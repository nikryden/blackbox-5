// Start page (HomeViewModel / HomeView.xaml): a hero with a live demo board and the main play button, the big
// menu buttons, the newest games with their leaders, the player, the rules and a folding "New random game".
import { cellIndex, parseCell } from '../core/board.js';
import { Layout, clampRandomAtoms } from '../core/layout.js';
import { GameSession } from '../core/session.js';
import { createBoard } from '../board-view.js';
import { leaderboard, solvedCount } from '../library.js';
import { GROUP_MEDALS } from './rewards.js';
import {
    SIZE_OPTIONS, TIME_OPTIONS, atomOptions, atomsText, button, duration, field, fill, h, icon, minutesToMs, plural, prompt, select,
    sizeTag,
} from '../ui.js';

/** The demo board's atoms and the rays it fires, in turn (a hit, reflections and detours). */
const DEMO_ATOMS = ['C3', 'F4', 'D7'];
const DEMO_PORTS = [3, 1, 12, 27, 6, 20, 17, 30, 9, 24];
const DEMO_STEP_MS = 1400;

export function homePage(app) {
    const { library, api } = app;
    const s = library.settings;
    const signedIn = !!app.user;
    let size = s.randomBoardSize;
    let atoms = clampRandomAtoms(s.randomAtomCount, size);
    let minutes = TIME_OPTIONS.some((o) => o.value === s.timeLimitMinutes) ? s.timeLimitMinutes : 0;
    const player = library.currentPlayer;

    const playRandom = () => app.playRandom(atoms, minutesToMs(minutes), size);

    // ----- New random game (folds open; at the bottom) -----
    const atomField = h('div');
    const renderAtoms = () => fill(atomField, field('Atoms',
        select(atomOptions(size), atoms, (v) => { atoms = v; s.randomAtomCount = v; app.save(); }, { 'aria-label': 'Atoms' })));
    renderAtoms();
    const randomSection = h('details.card.random-fold',
        h('summary.section-title', 'New random game'),
        h('div.grid3.mt12',
            field('Board', select(SIZE_OPTIONS, size, (v) => {
                size = v;
                atoms = clampRandomAtoms(atoms, size);
                s.randomBoardSize = size;
                s.randomAtomCount = atoms;
                app.save();
                renderAtoms();
            }, { 'aria-label': 'Board size' })),
            atomField,
            field('Time mode', select(TIME_OPTIONS, minutes, (v) => { minutes = v; s.timeLimitMinutes = v; app.save(); }, { 'aria-label': 'Time mode' }))),
        h('p.muted.small.mt8', 'Bigger boards hide more atoms. Only 8×8 games can be played in the desktop app.'),
        button('Play', playRandom, 'accent big block', { class: 'mt16' }),
        h('p.muted.small.mt10', 'Finished random games are saved in your library so you can replay them.'));
    randomSection.open = s.homeRandomOpen ?? !signedIn;
    randomSection.addEventListener('toggle', () => { s.homeRandomOpen = randomSection.open; app.save(); });

    // ----- hero -----
    let heroButton;
    let heroHint = null;
    if (signedIn) {
        const next = library.randomToPlay(player);
        heroButton = button([icon('play'), 'Play a random game'], () => {
            const game = library.randomToPlay(player);
            if (game) app.play(Layout.parse(game.code), game, minutesToMs(minutes));
        }, 'accent hero-play', { disabled: !next });
        heroHint = h('p.muted.small.mt8', next
            ? 'A game from the library you have not played yet, or not solved yet.'
            : library.playableGames().length
                ? 'You have solved every game in your library. Try a new random game below, or create one.'
                : 'No games in your library yet: open the library to download the online games.');
    } else {
        // Not signed in: a new random game with the atoms and time mode chosen under "New random game".
        heroButton = button([icon('play'), 'Play now'], playRandom, 'accent hero-play');
    }
    const demo = demoBoard();
    const hero = h('section.hero',
        h('div.hero-text',
            h('h1.brand-title.hero-title', 'BLACKBOX'),
            h('p.hero-lead', 'Atoms are hidden in the box. Fire rays from the edges, read where they come out, and work out where the atoms are.'),
            heroButton,
            heroHint,
            h('a.guide-link', { href: app.url('/guide'), 'data-link': '' }, 'New to BlackBox? Learn how to play ›')),
        h('div.hero-board', { 'aria-hidden': 'true' }, demo.el));

    // ----- menu (guests: locked, with a "needs a free account" dialog) -----
    const guard = (what) => (e) => {
        if (app.requireAccount(what)) return;
        e.preventDefault();
        e.stopPropagation();
    };
    const lockTag = () => (app.isGuest ? h('span.lock-tag', '🔒 Free account') : null);
    const playable = library.playableGames();
    const solvedGames = playable.filter((g) => solvedCount(g) > 0).length;
    const menu = h('div.big-menu',
        h('a.btn.big-tile', { href: app.url('/puzzles'), 'data-link': '' },
            icon('star'), h('span.tile-text', h('span.tile-title', 'Puzzles'),
                h('span.tile-sub', 'Thousands of puzzles with one answer each, 6×6 to 15×15. Beat the norm for ★★★'))),
        h('a.btn.big-tile', { href: app.url('/library'), 'data-link': '', onclick: guard('The game library') },
            icon('library'), h('span.tile-text', h('span.tile-title', 'Game library'),
                h('span.tile-sub', library.games.length && !app.isGuest ? `${plural(library.games.length, 'game')} · ${solvedGames} solved` : 'Every game you play, make or download')),
            lockTag()),
        h('a.btn.big-tile', { href: app.url('/editor'), 'data-link': '', onclick: guard('Creating games') },
            icon('edit'), h('span.tile-text', h('span.tile-title', 'Create a game'),
                h('span.tile-sub', 'Hide the atoms yourself and challenge everyone')),
            lockTag()),
        h('div.menu-grid',
            h('a.btn', { href: app.url('/leaderboards'), 'data-link': '' }, 'Leaderboards'),
            button(app.isGuest ? '🔒 Play a code' : 'Play a code', async () => {
                if (!app.requireAccount('Playing a game code')) return;
                const code = await prompt('Play a game code', 'Enter a game code someone shared with you, for example K3M9-7TQ2-ZX4PA.', '',
                    (text) => (Layout.tryParse(text) ? null : 'That is not a valid game code.'), 28);
                if (!code) return;
                const game = library.import(Layout.parse(code));
                app.save();
                app.play(Layout.parse(game.code), game, minutesToMs(minutes));
            })));

    // ----- player -----
    const settingsLink = h('a.btn', { href: app.url('/settings'), 'data-link': '', 'aria-label': 'Settings' }, icon('settings'), 'Settings');
    let playerCard;
    if (signedIn) {
        playerCard = h('section.card.compact.player-card',
            h('div.grow',
                h('span.muted.small', 'Playing as'),
                h('div.player-name', h('span.dot', { 'aria-hidden': 'true' }), app.user.username),
                h('span.muted.small', 'Signed in: your scores and games are shared online.')),
            settingsLink);
    } else {
        const players = select(library.players.map((p) => ({ label: p, value: p })), library.currentPlayer,
            (v) => { library.selectPlayer(v); app.save(); }, { 'aria-label': 'Player', class: 'strong' });
        const add = button([icon('add'), 'Add'], async () => {
            const name = await prompt('Add player', 'Name of the new player:', '', (t) => library.validatePlayerName(t), 40);
            if (!name) return;
            library.addPlayer(name);
            app.save();
            app.navigate('/play', { replace: true, force: true });
        }, '', { title: 'Add a player', 'aria-label': 'Add player' });
        playerCard = h('section.card.compact',
            h('div.player-card',
                h('div.grow', h('span.muted.small', 'Playing as'), players),
                add, settingsLink),
            app.boot.accounts ? h('p.muted.small.mt10',
                'Playing as a guest: scores stay in this browser. ',
                h('a', { href: app.url('/login?next=%2Fplay') }, 'Sign in'),
                app.boot.registrationOpen ? [' or ', h('a', { href: app.url('/register') }, 'create an account')] : null,
                ' to put them on the online leaderboards.') : null);
    }

    // ----- newest games and their leaders -----
    const latestList = h('div.latest-list', h('p.muted', 'Loading…'));
    const latestCard = h('section.card',
        h('h2.section-title', 'Latest games'),
        h('p.muted.small.m0', 'The newest games and who leads them.'),
        latestList,
        h('a.btn.block.mt12', { href: app.url('/leaderboards'), 'data-link': '' }, 'Go to leaderboards'));

    function latestRow(info) {
        const leader = info.leader;
        return h('button.latest-row', { type: 'button', title: `Play ${info.name}`, onclick: () => playByCode(info.code, info.name) },
            h('span.grow',
                h('span.strong.ellipsis.block', info.name),
                h('span.muted.small', atomsText(info.atoms), sizeTag(info.size))),
            leader
                ? h('span.latest-leader', h('span.trophy', { 'aria-hidden': 'true' }, '🏆'),
                    h('span', h('span.strong', leader.player || '-'), h('span.muted.small.block', `${leader.score} pts · ${duration(leader.durationMs)}`)))
                : h('span.muted.small', 'Not solved yet: be the first!'));
    }

    function playByCode(code, name) {
        if (!app.requireAccount('Playing the games other players made')) return;
        const layout = Layout.tryParse(code);
        if (!layout) return;
        const game = library.findByLayout(layout) ?? library.import(layout, name);
        app.save();
        app.play(layout, game, minutesToMs(minutes));
    }

    /** Without the server: the newest games in the library and their local leaders. */
    function localLatest() {
        return [...playable].reverse().slice(0, 5).map((g) => {
            const top = leaderboard(g)[0];
            const layout = Layout.parse(g.code);
            return { code: g.code, name: g.name, atoms: layout.count, size: layout.size,
                leader: top ? { player: top.player, score: top.score, durationMs: top.durationMs } : null };
        });
    }

    function showLatest(items) {
        latestList.replaceChildren(...(items.length
            ? items.map(latestRow)
            : [h('p.muted', 'No games yet. Create one and be the first on its leaderboard!')]));
    }

    api.latestLeaders(5).then(
        (result) => showLatest(result.items.map((g) => ({
            code: g.code, name: g.name, atoms: g.atoms, size: g.size ?? 8,
            leader: g.leader ? { player: g.leader.playerName, score: g.leader.score, durationMs: g.leader.gameTimeMs } : null,
        }))),
        () => showLatest(localLatest()));

    // ----- rewards -----
    const rewardsBody = h('div.rewards-strip-body', h('span.muted', signedIn ? 'Loading…' : 'Sign in to earn reward badges for your games, wins and records.'));
    const rewardsStrip = h('section.card.compact.rewards-strip',
        h('div.row.head-row', h('h2.section-title.grow.m0', '🏅 Rewards'),
            h('a.btn.link.small', { href: app.url('/rewards'), 'data-link': '' }, 'See all ›')),
        rewardsBody);
    if (signedIn) {
        app.online.checkRewards().then((result) => {
            if (!result) {
                rewardsBody.replaceChildren(h('span.muted', 'The rewards could not be loaded.'));
                return;
            }
            const latest = result.items.filter((i) => i.unlocked)
                .sort((a, b) => Date.parse(b.unlockedAt ?? 0) - Date.parse(a.unlockedAt ?? 0)).slice(0, 3);
            rewardsBody.replaceChildren(
                h('div.strong', `${result.unlocked} of ${result.total} unlocked`),
                latest.length
                    ? h('div.row.mt8', latest.map((b) => h('span.reward-chip', { title: b.description }, GROUP_MEDALS[b.group] ?? '🏅', ' ', b.title)))
                    : h('p.muted.small.m0.mt4', 'Solve your first game to unlock your first badge.'));
        });
    }

    // ----- rules -----
    const legend = (cls, label, text) => h('div.legend', h(`span.legend-dot.${cls}`, label), h('span.muted', text));
    const rules = h('section.card',
        h('div.row.head-row', h('h2.section-title.grow.m0', 'How rays behave'),
            h('a.btn.link.small', { href: app.url('/guide'), 'data-link': '' }, 'Interactive guide')),
        legend('hit', 'H', 'Hit: the ray ran straight into an atom. Costs 1 point.'),
        legend('reflection', 'R', 'Reflection: the ray came back where it entered. Costs 1 point.'),
        legend('detour', '1', 'Detour: the ray came out somewhere else. Both ends get the same number (or symbol, see Settings) and colour. Costs 1 point.'),
        h('p.muted.mt10', 'An atom diagonally ahead turns a ray 90° away from it. Every ray costs 1 point. When every atom is marked, check: each atom in the wrong place costs 5 points and you play on. Lowest score wins.'));

    const el = h('div.page.home',
        hero,
        h('div.cols.mt24',
            h('div.stack', menu, rewardsStrip, playerCard),
            h('div.stack', latestCard, rules)),
        h('div.mt24', randomSection));

    return {
        el,
        title: '',
        onShown() {
            demo.start();
            el.querySelector('.hero-play')?.focus({ preventScroll: true });
        },
        onLeft() {
            demo.stop();
        },
    };
}

/**
 * A small board that plays itself: the atoms are shown and a ray is fired every DEMO_STEP_MS, its path lit,
 * until every demo port has been used; then it starts over. Still (one ray shown) when the user prefers less motion.
 */
function demoBoard() {
    const layout = Layout.from(DEMO_ATOMS.map(parseCell));
    const board = createBoard();
    board.setAllPortsEnabled(false);
    const atomCells = new Set(layout.atoms.map(cellIndex));
    for (let i = 0; i < 64; i++) board.setCell(i, atomCells.has(i) ? 'atom' : '', false);
    board.el.classList.add('demo');

    let session;
    let index = 0;
    let timer = null;
    const reset = () => {
        session = new GameSession(layout, null);
        index = 0;
        board.showMarkers(session.markers);
        board.showPath([]);
    };
    const step = () => {
        if (index >= DEMO_PORTS.length) {
            reset();
            return;
        }
        const ray = session.fire(DEMO_PORTS[index++]);
        board.showMarkers(session.markers);
        board.showPath(ray?.path ?? []);
    };
    reset();
    step();

    return {
        el: board.el,
        start() {
            if (timer || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            timer = setInterval(step, DEMO_STEP_MS);
        },
        stop() {
            clearInterval(timer);
            timer = null;
        },
    };
}
