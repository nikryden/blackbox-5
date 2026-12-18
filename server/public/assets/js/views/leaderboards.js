// Every game's leaderboard and an overall ranking of the players (LeaderboardsViewModel / LeaderboardsView.xaml),
// from the online service (public: no sign-in needed) or from this browser's library.
import { Layout } from '../core/layout.js';
import { atomCount, boardSize, lastPlayed, playCount, solvedCount, topPlays } from '../library.js';
import {
    SIZE_OPTIONS, atomsText, button, dateTime, fill, h, icon, leaderList, minutesToMs, originText, plural, select, sizeTag, sizeText,
    sortSwitch, timeLimitText,
} from '../ui.js';
import { syncBar } from './syncbar.js';

const ONLINE_PAGE_SIZE = 12;

export function leaderboardsPage(app, startOnline) {
    const { library, api, online } = app;
    const settings = library.settings;
    let showOnline = startOnline;
    let search = '';
    let onlyToBeat = false;
    let size = null; // only games on this board (web only)
    let allBoards = [];
    let standings = [];
    let loadVersion = 0;
    let loading = false;
    let searchTimer = null;
    const me = library.currentPlayer;
    const byTime = () => settings.leaderboardOrder === 'Time';
    const timeLimit = () => minutesToMs(settings.timeLimitMinutes);

    // ----- header -----
    const summary = h('p.muted.m0');
    const localButton = h('button', { type: 'button' }, 'In this browser');
    const onlineButton = h('button', { type: 'button' }, icon('globe'), 'Online');
    localButton.addEventListener('click', () => setMode(false));
    onlineButton.addEventListener('click', () => setMode(true));
    const header = h('div.page-head',
        h('div.grow',
            h('a.btn.link.back-link', { href: app.url('/play'), 'data-link': '' }, '‹ Menu'),
            h('h1.page-title', 'Leaderboards'), summary),
        h('div.row',
            h('div.segment.big', localButton, onlineButton),
            online.isSignedIn ? syncBar(app, () => !showOnline && loadLocal()) : null,
            h('a.btn', { href: app.url('/library'), 'data-link': '' }, 'Game library')));

    // ----- players -----
    const standingsBody = h('div');
    const playersCard = h('section.card.players-card',
        h('h2.section-title', 'Players'),
        h('p.muted.small', 'Ranked by the number of games they lead, then by how many games they have solved.'),
        standingsBody);

    // ----- per game -----
    const searchInput = h('input.input', { type: 'search', placeholder: 'Search game or player', 'aria-label': 'Search leaderboards' });
    searchInput.addEventListener('input', () => {
        search = searchInput.value;
        if (showOnline) {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(loadOnline, 450);
        } else {
            filter();
        }
    });
    const toBeat = h('input', { type: 'checkbox' });
    toBeat.addEventListener('change', () => { onlyToBeat = toBeat.checked; filter(); });
    const sortHolder = h('span');
    const renderSort = () => fill(sortHolder, sortSwitch(byTime(), (t) => {
        settings.leaderboardOrder = t ? 'Time' : 'Points';
        app.save();
        renderSort();
        if (showOnline) loadOnline();
        else buildLocalBoards();
    }));
    renderSort();
    const sizeSelect = select([{ label: 'Any board size', value: null }, ...SIZE_OPTIONS], size, (v) => {
        size = v;
        if (showOnline) loadOnline();
        else filter();
    }, { 'aria-label': 'Board size', class: 'size-filter' });
    const toolbar = h('div.board-tools',
        h('div.grow', searchInput),
        sizeSelect,
        h('label.check', toBeat, h('span', 'Only games ', h('strong', me), " doesn't lead")),
        h('div.row', h('span.muted', 'Best'), sortHolder));
    const noMatch = h('p.muted', { hidden: true }, 'No games match.');
    const progress = h('div.progress', { hidden: true, role: 'progressbar', 'aria-label': 'Loading' });
    const boardsEl = h('div.boards');

    const el = h('div.page.wide', header,
        h('div.leader-layout', playersCard, h('div', toolbar, noMatch, progress, boardsEl)));

    function setMode(onlineMode) {
        showOnline = onlineMode;
        search = '';
        searchInput.value = '';
        history.replaceState(null, '', app.url(`/leaderboards${onlineMode ? '' : '?online=0'}`));
        if (onlineMode) loadOnline();
        else {
            loadVersion++;
            loading = false;
            loadLocal();
        }
    }

    function renderMode() {
        localButton.setAttribute('aria-pressed', String(!showOnline));
        onlineButton.setAttribute('aria-pressed', String(showOnline));
        progress.hidden = !loading;
    }

    // ----- this browser -----
    function loadLocal() {
        standings = library.standings().map((s, i) => ({ rank: i + 1, ...s, isCurrentPlayer: s.player.toLowerCase() === me.toLowerCase() }));
        buildLocalBoards();
        const unsolved = library.games.filter((g) => solvedCount(g) === 0).length;
        summary.textContent = allBoards.length === 0
            ? 'No game has been solved yet. Solve a game to get on its leaderboard.'
            : `${plural(allBoards.length, 'game')} with results · ${plural(standings.length, 'player')}${unsolved > 0 ? ` · ${unsolved} not solved by anyone yet` : ''}`;
        renderStandings();
        renderMode();
    }

    function buildLocalBoards() {
        const order = settings.leaderboardOrder;
        allBoards = library.games
            .filter((g) => solvedCount(g) > 0)
            .sort((a, b) => solvedCount(b) - solvedCount(a) || Date.parse(lastPlayed(b) ?? 0) - Date.parse(lastPlayed(a) ?? 0))
            .map((g) => ({
                name: g.name,
                size: boardSize(g),
                details: `${atomsText(atomCount(g))} · ${originText(g.origin)} · ${plural(playCount(g), 'play')}`,
                rows: topPlays(g, order, 10).map((p, i) => ({
                    rank: i + 1, player: p.player, score: p.score, durationMs: p.durationMs,
                    isCurrentPlayer: String(p.player).toLowerCase() === me.toLowerCase(),
                    title: `Played ${dateTime(p.playedAt)} · ${timeLimitText(p.timeLimitMs)} · ${p.raysFired} rays`,
                })),
                play: () => app.requireAccount('Playing games from the leaderboards') && app.play(Layout.parse(g.code), g, timeLimit()),
            }));
        filter();
    }

    // ----- online -----
    async function loadOnline() {
        const version = ++loadVersion;
        loading = true;
        summary.textContent = 'Loading…';
        renderMode();
        try {
            const time = byTime();
            const myId = app.user?.playerId ?? null;
            const standingsTask = api.standings(50);
            const page = await api.findGames({ q: search, sort: 'popular', pageSize: ONLINE_PAGE_SIZE, size });
            const boards = await Promise.all(page.items.map(async (game) => {
                const top = game.solved > 0 ? (await api.leaderboard(game.code, time)).items : [];
                const creator = game.createdBy?.name ? ` · by ${game.createdBy.name}` : '';
                return {
                    name: game.name,
                    size: game.size ?? 8,
                    details: `${atomsText(game.atoms)} · ${game.type}${creator} · ${plural(game.plays, 'play')}`,
                    rows: top.map((s) => ({
                        rank: s.rank, player: s.playerName, score: s.score, durationMs: s.gameTimeMs,
                        isCurrentPlayer: myId !== null && s.playerId === myId,
                        title: `Played ${dateTime(s.addedAt)} · ${timeLimitText(s.timeLimitSeconds ? s.timeLimitSeconds * 1000 : null)} · ${s.raysFired} rays`,
                    })),
                    play: () => app.requireAccount('Playing games from the leaderboards') && playOnlineGame(game),
                };
            }));
            const list = (await standingsTask).items.map((s) => ({
                rank: s.rank, player: s.playerName, firstPlaces: s.firstPlaces, gamesSolved: s.gamesSolved, plays: s.plays, rewards: s.rewards,
                isCurrentPlayer: myId !== null && s.playerId === myId,
            }));
            if (version !== loadVersion) return; // a newer search started meanwhile
            standings = list;
            allBoards = boards;
            filter();
            renderStandings();
            summary.textContent = page.total === 0
                ? (search.trim() || size ? 'No online games match.' : 'No games online yet.')
                : `${plural(page.total, size ? `${sizeText(size)} game` : 'game')} online${page.total > page.items.length ? ` · showing the ${page.items.length} most played` : ''} · ${plural(list.length, 'player')}`;
        } catch (e) {
            if (version === loadVersion) {
                summary.textContent = e.status ? `The server said: ${e.message}` : 'The server could not be reached.';
                allBoards = [];
                filter();
            }
        } finally {
            if (version === loadVersion) {
                loading = false;
                renderMode();
                filter();
            }
        }
    }

    /** Adds an online game to the library (if needed) and plays it. */
    function playOnlineGame(info) {
        const layout = Layout.tryParse(info.code);
        if (!layout) return;
        const game = library.findByLayout(layout) ?? library.import(layout, info.name);
        app.save();
        app.play(layout, game, timeLimit());
    }

    // ----- shared -----
    function filter() {
        const s = showOnline ? '' : search.trim().toLowerCase(); // online searches on the server
        const boards = allBoards
            .filter((b) => showOnline || !size || b.size === size) // online, the server filters by size
            .filter((b) => !s || b.name.toLowerCase().includes(s) || b.rows.some((r) => String(r.player).toLowerCase().includes(s)))
            .filter((b) => !onlyToBeat || b.rows.length === 0 || !b.rows[0].isCurrentPlayer);
        fill(boardsEl, boards.map((b) => h('section.card.board-card',
            h('div.row.head-row.top',
                h('div.grow', h('div.strong.ellipsis.board-name', b.name, sizeTag(b.size)), h('div.muted.small', b.details)),
                button(app.isGuest ? '🔒 Play' : 'Play', b.play, 'small', { 'aria-label': `Play ${b.name}` })),
            b.rows.length ? leaderList(b.rows, byTime()) : h('p.muted.mt8', 'Not solved yet. Be the first!'))));
        noMatch.hidden = !(boards.length === 0 && !loading && (allBoards.length > 0 || (showOnline && (search.trim() || size))));
    }

    function renderStandings() {
        if (standings.length === 0) {
            fill(standingsBody, h('p.muted', 'Nobody has solved a game yet.'));
            return;
        }
        // Online, the ranking also shows reward badges (only signed-in players earn them).
        const rewards = standings.some((s) => s.rewards !== undefined);
        const cls = rewards ? 'div.standing.with-rewards' : 'div.standing';
        fill(standingsBody,
            h(`${cls}.head`, h('span'), h('span'),
                h('span.field-label.num', { title: 'Games where this player is first' }, 'Leads'),
                h('span.field-label.num', { title: 'Different games solved' }, 'Solved'),
                h('span.field-label.num', 'Plays'),
                rewards ? h('span.field-label.num', { title: 'Reward badges' }, '🏅') : null),
            standings.map((s) => h(cls, { class: [`rank-${s.rank}`, s.isCurrentPlayer && 'me'].filter(Boolean).join(' ') },
                h('span.badge', String(s.rank)), h('span.name', s.player), h('span.num.strong', String(s.firstPlaces)),
                h('span.num', String(s.gamesSolved)), h('span.num.muted', String(s.plays)),
                rewards ? h('span.num', String(s.rewards ?? 0)) : null)));
    }

    if (showOnline) loadOnline();
    else loadLocal();
    renderMode();

    return {
        el,
        title: 'Leaderboards',
        onLeft() {
            clearTimeout(searchTimer);
            loadVersion++;
        },
    };
}

