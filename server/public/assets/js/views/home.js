// Start page (HomeViewModel / HomeView.xaml): new random game, menu, player, recently played and the rules.
import { Layout } from '../core/layout.js';
import { atomCount, best, lastPlayedHere, playCount, solvedCount } from '../library.js';
import {
    ATOM_COUNTS, TIME_OPTIONS, atomsText, button, duration, field, h, icon, minutesToMs, originText, plural, prompt, relative, select,
} from '../ui.js';

export function homePage(app) {
    const { library } = app;
    const s = library.settings;
    let atoms = Math.min(8, Math.max(3, s.randomAtomCount));
    let minutes = TIME_OPTIONS.some((o) => o.value === s.timeLimitMinutes) ? s.timeLimitMinutes : 0;

    const playRandom = () => app.playRandom(atoms, minutesToMs(minutes));

    // ----- left: start playing -----
    const newGame = h('section.card',
        h('h2.section-title', 'New random game'),
        h('div.grid2',
            field('Atoms', select(ATOM_COUNTS.map((n) => ({ label: String(n), value: n })), atoms, (v) => { atoms = v; s.randomAtomCount = v; app.save(); }, { 'aria-label': 'Atoms' })),
            field('Time mode', select(TIME_OPTIONS, minutes, (v) => { minutes = v; s.timeLimitMinutes = v; app.save(); }, { 'aria-label': 'Time mode' }))),
        button('Play', playRandom, 'accent big block', { class: 'mt16' }),
        h('p.muted.small.mt10', 'Finished random games are saved in your library so you can replay them.'),
        h('a.guide-link', { href: app.url('/guide'), 'data-link': '' }, 'New to BlackBox? Learn how to play ›'));

    const menu = h('div.menu-grid',
        h('a.btn', { href: app.url('/library'), 'data-link': '' }, 'Game library'),
        h('a.btn', { href: app.url('/leaderboards'), 'data-link': '' }, 'Leaderboards'),
        h('a.btn', { href: app.url('/editor'), 'data-link': '' }, 'Create a game'),
        button('Play a code', async () => {
            const code = await prompt('Play a game code', 'Enter a game code someone shared with you, for example K3M9-7TQ2-ZX4PA.', '',
                (text) => (Layout.tryParse(text) ? null : 'That is not a valid game code.'), 20);
            if (!code) return;
            const game = library.import(Layout.parse(code));
            app.save();
            app.play(Layout.parse(game.code), game, minutesToMs(minutes));
        }));

    const settingsLink = h('a.btn', { href: app.url('/settings'), 'data-link': '', 'aria-label': 'Settings' }, icon('settings'), 'Settings');
    let player;
    if (app.user) {
        player = h('section.card.compact.player-card',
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
        player = h('section.card.compact',
            h('div.player-card',
                h('div.grow', h('span.muted.small', 'Playing as'), players),
                add, settingsLink),
            app.boot.accounts ? h('p.muted.small.mt10',
                'Playing as a guest: scores stay in this browser. ',
                h('a', { href: app.url('/login?next=%2Fplay') }, 'Sign in'),
                app.boot.registrationOpen ? [' or ', h('a', { href: app.url('/register') }, 'create an account')] : null,
                ' to put them on the online leaderboards.') : null);
    }

    // ----- right: recent games and rules -----
    const games = library.games;
    const recent = games.filter((g) => lastPlayedHere(g)).sort((a, b) => Date.parse(lastPlayedHere(b)) - Date.parse(lastPlayedHere(a))).slice(0, 5);
    const plays = games.reduce((n, g) => n + playCount(g), 0);
    const solved = games.reduce((n, g) => n + solvedCount(g), 0);
    const summary = games.length === 0
        ? 'No saved games yet. Finished random games and games you create are saved here.'
        : `${plural(games.length, 'game')} · ${plural(plays, 'play')} · ${solved} solved`;

    const recentCard = h('section.card',
        h('div.row.head-row', h('h2.section-title.grow.m0', 'Recently played'),
            h('a.btn.link.small', { href: app.url('/library'), 'data-link': '' }, 'Open library')),
        h('p.muted', summary),
        recent.map((g) => {
            const b = best(g);
            return h('div.recent',
                h('div.grow',
                    h('div.strong.ellipsis', g.name),
                    h('div.muted.small', `${atomsText(atomCount(g))} · ${originText(g.origin)} · ${relative(lastPlayedHere(g))}`),
                    h('div.muted.small', b ? `Best ${b.score} pts · ${duration(b.durationMs)}${b.player ? ` · ${b.player}` : ''}` : 'Not solved yet')),
                button('Replay', () => app.play(Layout.parse(g.code), g, minutesToMs(minutes)), 'small'));
        }));

    const legend = (cls, label, text) => h('div.legend', h(`span.legend-dot.${cls}`, label), h('span.muted', text));
    const rules = h('section.card',
        h('div.row.head-row', h('h2.section-title.grow.m0', 'How rays behave'),
            h('a.btn.link.small', { href: app.url('/guide'), 'data-link': '' }, 'Interactive guide')),
        legend('hit', 'H', 'Hit: the ray ran straight into an atom. Costs 1 point.'),
        legend('reflection', 'R', 'Reflection: the ray came back where it entered. Costs 1 point.'),
        legend('detour', '1', 'Detour: the ray came out somewhere else. Both ends get the same number and colour. Costs 1 point.'),
        h('p.muted.mt10', 'An atom diagonally ahead turns a ray 90° away from it. Every ray costs 1 point. When every atom is marked, check: each atom in the wrong place costs 5 points and you play on. Lowest score wins.'));

    const el = h('div.page',
        h('header.home-title',
            h('h1.brand-title', 'BLACKBOX'),
            h('p.muted.lead-text', 'Atoms are hidden in the box. Fire rays from the edges, read where they come out, and work out where the atoms are.')),
        h('div.cols',
            h('div.stack', newGame, menu, player),
            h('div.stack', recentCard, rules)));

    return {
        el,
        title: '',
        onShown() {
            el.querySelector('.btn.accent')?.focus({ preventScroll: true });
        },
    };
}
