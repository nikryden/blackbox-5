// Overview of every saved game (LibraryViewModel / LibraryView.xaml): filters, a sortable table, details with
// Top 10 and history, and play / edit / rename / delete.
import { Layout } from '../core/layout.js';
import {
    GameOrigin, atomCount, best, bestTime, boardSize, displayCode, lastPlayed, playCount, solvedCount, topPlays,
} from '../library.js';
import {
    TIME_OPTIONS, atomsText, button, confirm, copyText, date, dateTime, duration, field, fill, h, info, leaderList, minutesToMs,
    originText, outcomeText, prompt, relative, select, sizeText, sortSwitch, timeLimitText,
} from '../ui.js';
import { syncBar } from './syncbar.js';

export function libraryPage(app, selectGame) {
    const { library, online } = app;
    const settings = library.settings;
    let search = '';
    let origin = null;
    let atoms = null;
    let size = null;
    let played = 'All';
    let sort = { key: 'sortDate', desc: true };
    let selected = selectGame ?? null;

    const time = (iso) => (iso ? Date.parse(iso) : 0);
    const rowsOf = () => library.games.map((g) => ({
        game: g, name: g.name, origin: originText(g.origin), size: boardSize(g), atoms: atomCount(g), plays: playCount(g), solved: solvedCount(g),
        best: best(g)?.score ?? null, bestTime: bestTime(g), lastPlayed: lastPlayed(g),
        sortDate: time(lastPlayed(g) ?? g.createdAt),
        fromWeb: g.origin === GameOrigin.Online, onWeb: g.onServer || g.origin === GameOrigin.Online,
    }));

    function matches(r) {
        const g = r.game;
        const s = search.trim().toLowerCase();
        if (s && !g.name.toLowerCase().includes(s) && !String(g.author).toLowerCase().includes(s)
            && !displayCode(g).toLowerCase().includes(s) && !g.code.toLowerCase().includes(s)
            && !g.plays.some((p) => String(p.player).toLowerCase().includes(s))) return false;
        if (origin && g.origin !== origin) return false;
        if (size && r.size !== size) return false;
        if (atoms && r.atoms !== atoms) return false;
        if (played === 'NeverPlayed') return r.plays === 0;
        if (played === 'NotSolved') return r.solved === 0;
        if (played === 'Solved') return r.solved > 0;
        return true;
    }

    // ----- header -----
    const summary = h('p.muted.m0');
    const header = h('div.page-head',
        h('div.grow',
            h('a.btn.link.back-link', { href: app.url('/play'), 'data-link': '' }, '‹ Menu'),
            h('h1.page-title', 'Game library'), summary),
        h('div.row',
            online.isSignedIn ? syncBar(app, () => { renderFilters(); render(); }) : null,
            h('a.btn', { href: app.url('/leaderboards'), 'data-link': '' }, 'Leaderboards'),
            button('Add a game code', importCode),
            h('a.btn', { href: app.url('/editor'), 'data-link': '' }, 'Create a game')));

    // ----- filters -----
    const searchInput = h('input.input', { type: 'search', placeholder: 'Search name, player or code', 'aria-label': 'Search', title: 'Search by name, author or game code' });
    searchInput.addEventListener('input', () => { search = searchInput.value; render(); });
    const originSelect = () => select([{ label: 'All types', value: null },
        ...Object.values(GameOrigin).filter((o) => library.games.some((g) => g.origin === o)).map((o) => ({ label: originText(o), value: o }))],
    origin, (v) => { origin = v; render(); }, { 'aria-label': 'Type' });
    const atomSelect = () => select([{ label: 'Any number of atoms', value: null },
        ...[...new Set(library.games.map(atomCount))].sort((a, b) => a - b).map((n) => ({ label: atomsText(n), value: n }))],
    atoms, (v) => { atoms = v; render(); }, { 'aria-label': 'Atoms' });
    const sizeSelect = () => select([{ label: 'Any board size', value: null },
        ...[...new Set(library.games.map(boardSize))].sort((a, b) => a - b).map((n) => ({ label: sizeText(n), value: n }))],
    size, (v) => { size = v; render(); }, { 'aria-label': 'Board size' });
    const playedSelect = () => select([
        { label: 'Played or not', value: 'All' }, { label: 'Never played', value: 'NeverPlayed' },
        { label: 'Not solved yet', value: 'NotSolved' }, { label: 'Solved', value: 'Solved' },
    ], played, (v) => { played = v; render(); }, { 'aria-label': 'Played' });
    const filterRow = h('div.filters');
    const renderFilters = () => fill(filterRow, searchInput, originSelect(), sizeSelect(), atomSelect(), playedSelect(),
        button('Clear filters', () => {
            search = '';
            searchInput.value = '';
            origin = atoms = size = null;
            played = 'All';
            renderFilters();
            render();
        }, 'link'));
    renderFilters();

    // ----- table -----
    const columns = [
        ['name', 'Name'], ['web', 'Web'], ['origin', 'Type'], ['size', 'Board', 'num'], ['atoms', 'Atoms', 'num'], ['plays', 'Plays', 'num'],
        ['best', 'Best', 'num'], ['bestTime', 'Best time', 'num'], ['lastPlayed', 'Last played'],
    ];
    const tbody = h('tbody');
    const thead = h('thead', h('tr', columns.map(([key, label, cls]) => {
        const th = h('th', { class: cls ?? '', scope: 'col' }, h('button.sort', { type: 'button' }, label));
        th.firstChild.addEventListener('click', () => {
            sort = { key: key === 'web' ? 'webStatus' : key, desc: sort.key === key ? !sort.desc : false };
            render();
        });
        return th;
    })));
    const table = h('table.grid.games', thead, tbody);
    const empty = h('div.empty-state', h('h2.section-title', 'Your library is empty'),
        h('p.muted', 'Finish a random game, create your own, or add a code someone shared with you.'));
    const shown = h('span.muted.small');
    const legend = h('span.web-legend.small.muted',
        h('span.webdot.from'), 'Downloaded from the web', h('span.webdot.on'), 'On the web', h('span.webdot'), 'Not on the web');

    // ----- details -----
    const details = h('section.card.details');
    let minutes = settings.timeLimitMinutes;

    function renderDetails() {
        const g = selected && library.games.includes(selected) ? selected : null;
        if (!g) {
            fill(details, h('p.muted', 'Select a game to see its details.'));
            return;
        }
        const b = best(g);
        const order = settings.leaderboardOrder;
        const top = topPlays(g, order, 10).map((p, i) => ({
            rank: i + 1, player: p.player, score: p.score, durationMs: p.durationMs,
            isCurrentPlayer: String(p.player).toLowerCase() === library.currentPlayer.toLowerCase(),
            title: `Played ${dateTime(p.playedAt)} · ${timeLimitText(p.timeLimitMs)} · ${p.raysFired} rays`,
        }));
        const history = [...g.plays].sort((a, c) => Date.parse(c.playedAt) - Date.parse(a.playedAt));
        fill(details,
            h('h2.detail-title', g.name),
            h('p.muted.m0', `${originText(g.origin)} · ${sizeText(boardSize(g))} · ${atomsText(atomCount(g))} · by ${g.author || '-'}`),
            h('p.muted.m0', `Added ${date(g.createdAt)}`),
            h('div.stats3.mt12',
                h('div', h('span.field-label', 'Plays'), h('div.big-value', String(playCount(g)))),
                h('div', h('span.field-label', 'Best score'), h('div.big-value', b ? String(b.score) : '-')),
                h('div', h('span.field-label', 'Best time'), h('div.big-value', duration(bestTime(g))))),
            h('span.field-label.mt12', 'Game code'),
            h('div.row', h('code.code-big.grow', displayCode(g)), button('Copy', () => copyText(displayCode(g)), 'small')),
            h('div.mt16', field('Time mode', select(TIME_OPTIONS, minutes, (v) => { minutes = v; settings.timeLimitMinutes = v; app.save(); }, { 'aria-label': 'Time mode' }))),
            button('Play', () => app.play(Layout.parse(g.code), g, minutesToMs(minutes)), 'accent block'),
            h('div.grid3.mt8',
                h('a.btn', { href: app.url(`/editor/${g.id}`), 'data-link': '' }, 'Edit'),
                button('Rename', () => rename(g)),
                button('Delete', () => remove(g), 'danger')),
            top.length ? [
                h('div.row.head-row.mt16', h('h3.section-title.grow.m0', 'Top 10'), sortSwitch(order === 'Time', (t) => {
                    settings.leaderboardOrder = t ? 'Time' : 'Points';
                    app.save();
                    renderDetails();
                })),
                leaderList(top, order === 'Time'),
            ] : null,
            h('h3.section-title.mt16', 'History'),
            history.length === 0 ? h('p.muted', 'Not played yet.') : h('div.history', history.map((p) => h('div.history-row',
                h('div.grow',
                    h('div', h(`span.strong.${p.outcome === 'Solved' ? 'success-text' : 'warning-text'}`, outcomeText(p.outcome)), ` · ${p.player || '-'}`),
                    h('div.muted.small', `${dateTime(p.playedAt)} · ${timeLimitText(p.timeLimitMs)} · ${p.raysFired} rays`)),
                h('div.right', h('div.strong', `${p.score} pts`), h('div.muted.small', duration(p.durationMs)))))));
    }

    function render() {
        const all = rowsOf();
        const rows = all.filter(matches);
        const key = sort.key;
        const value = (r) => (key === 'webStatus' ? (r.fromWeb ? 2 : r.onWeb ? 1 : 0) : key === 'lastPlayed' ? time(r.lastPlayed) : r[key]);
        rows.sort((a, b) => {
            const va = value(a);
            const vb = value(b);
            const cmp = va === null ? 1 : vb === null ? -1 : typeof va === 'string' ? va.localeCompare(vb, undefined, { sensitivity: 'base' }) : va - vb;
            return sort.desc ? -cmp : cmp;
        });
        if (selected && !library.games.includes(selected)) selected = null;
        if (!selected) selected = rows[0]?.game ?? null;

        fill(tbody, rows.map((r) => {
            const webTitle = r.fromWeb ? 'Downloaded from the web' : r.onWeb ? 'Made here · on the web' : 'Only on this browser';
            const tr = h('tr.clickable', { class: r.game === selected ? 'selected' : '', tabIndex: 0, 'aria-selected': String(r.game === selected) },
                h('td', r.name),
                h('td.webcell', { title: webTitle, 'aria-label': webTitle }, h(`span.webdot${r.fromWeb ? '.from' : ''}`), h(`span.webdot${r.onWeb ? '.on' : ''}`)),
                h('td', r.origin), h('td.num', sizeText(r.size)), h('td.num', String(r.atoms)), h('td.num', String(r.plays)),
                h('td.num', r.best ?? '-'), h('td.num', duration(r.bestTime)), h('td', relative(r.lastPlayed)));
            tr.addEventListener('click', () => { selected = r.game; render(); });
            tr.addEventListener('dblclick', () => app.play(Layout.parse(r.game.code), r.game, minutesToMs(minutes)));
            tr.addEventListener('keydown', (e) => e.key === 'Enter' && app.play(Layout.parse(r.game.code), r.game, minutesToMs(minutes)));
            return tr;
        }));
        for (const [i, [key]] of columns.entries()) {
            const k = key === 'web' ? 'webStatus' : key;
            thead.querySelectorAll('th')[i].setAttribute('aria-sort', sort.key === k ? (sort.desc ? 'descending' : 'ascending') : 'none');
        }
        table.hidden = all.length === 0;
        empty.hidden = all.length !== 0;
        shown.textContent = rows.length === all.length ? `Showing all ${rows.length}` : `Showing ${rows.length} of ${all.length}`;

        const plays = library.games.reduce((n, g) => n + playCount(g), 0);
        const solved = library.games.reduce((n, g) => n + solvedCount(g), 0);
        const solvedGames = library.games.filter((g) => solvedCount(g) > 0).length;
        summary.textContent = library.games.length === 0 ? 'No games yet'
            : `${library.games.length} games · ${solvedGames} solved at least once · ${plays} plays · ${plays === 0 ? 0 : Math.floor((100 * solved) / plays)}% success rate`;
        renderDetails();
    }

    async function rename(g) {
        const name = await prompt('Rename game', 'New name for this game:', g.name, (t) => library.validateName(t, g));
        if (!name) return;
        library.rename(g, name);
        app.save();
        online.gameRenamed(g);
        render();
    }

    async function remove(g) {
        const plays = g.plays.length > 0 ? ` and its ${g.plays.length} recorded plays` : '';
        if (!(await confirm('Delete game', `Delete "${g.name}"${plays}? This can't be undone.`))) return;
        // The creator may also remove the game (and everyone's scores for it) from the online service.
        const alsoOnline = online.isLocalCreator(g) && g.onServer
            && (await confirm('Delete online too?', `"${g.name}" was made by ${g.author}. Also delete it from the online service, with everyone's scores for it?`));
        library.delete(g);
        app.save();
        if (alsoOnline) online.gameDeletedOnline(g);
        selected = null;
        renderFilters();
        render();
    }

    async function importCode() {
        const code = await prompt('Add a game code', 'Enter a game code someone shared with you:', '',
            (t) => (Layout.tryParse(t) ? null : 'That is not a valid game code.'), 28);
        if (!code) return;
        const layout = Layout.parse(code);
        const existing = library.findByLayout(layout);
        if (existing) {
            await info('Already saved', `This game is already in your library as "${existing.name}".`);
            selected = existing;
            render();
            return;
        }
        const name = await prompt('Name the game', 'Name for the imported game:', library.uniqueName('Imported game'), (t) => library.validateName(t));
        if (!name) return;
        selected = library.import(layout, name);
        app.save();
        search = '';
        searchInput.value = '';
        origin = atoms = size = null;
        played = 'All';
        renderFilters();
        render();
    }

    const el = h('div.page.wide',
        header, filterRow,
        h('div.library-layout',
            h('div',
                h('div.table-wrap', table, empty),
                h('div.row.table-foot', shown, h('span.grow'), legend)),
            details));

    render();
    // Opening the library syncs it (at most once a minute); the new games and results then show.
    online.syncIfDue().then((result) => {
        if (!result) return;
        renderFilters();
        render();
    });
    return { el, title: 'Game library' };
}
