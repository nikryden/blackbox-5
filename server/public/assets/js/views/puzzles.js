// Puzzles page (web only, docs/plan-web-game.md): the premade puzzles of one board size, easy to hard, with the
// player's stars. Every puzzle is fair (one answer) and has a norm: ★ solved · ★★ at or under the norm · ★★★ well
// under it. Guests play them too (their stars stay in this browser); the leaderboards and rewards need an account.
import { SIZE } from '../core/board.js';
import { Layout } from '../core/layout.js';
import { MAX_STARS, threeStarScore } from '../core/stars.js';
import {
    DIFFICULTIES, SIZE_OPTIONS, atomsText, button, difficultyText, field, fill, h, plural, select, sizeText, starsTag,
} from '../ui.js';

const PAGE = 120; // tiles shown at first, and added by "Show more"
const SHOW_OPTIONS = [
    { label: 'All puzzles', value: 'all' },
    { label: 'Not solved', value: 'unsolved' },
    { label: 'Under three stars', value: 'under3' },
];

export function puzzlesPage(app, sizeFromUrl = null) {
    const { library, puzzles } = app;
    const s = library.settings;
    let size = SIZE_OPTIONS.some((o) => o.value === sizeFromUrl) ? sizeFromUrl : s.puzzleSize;
    let difficulty = 0;
    let show = 'all';
    let shown = PAGE;
    let list = puzzles.cached(size);
    let loadVersion = 0;

    const summary = h('p.muted.m0', 'Loading…');
    const sizeField = h('div');
    const nextBox = h('div');
    const grid = h('div.puzzle-grid');
    const more = button('Show more', () => { shown += PAGE; render(); }, 'block', { class: 'mt12', hidden: true });
    const empty = h('p.muted.mt12', { hidden: true }, 'No puzzle matches.');
    const status = h('p.muted.mt12', { hidden: true });

    const renderSizes = (sizes) => fill(sizeField, field('Board', select(
        sizes ? sizes.map((x) => ({ label: `${sizeText(x.size)} · ${x.puzzles}`, value: x.size })) : SIZE_OPTIONS,
        size, (v) => {
            size = v;
            s.puzzleSize = v;
            app.save();
            history.replaceState(null, '', app.url(`/puzzles?size=${v}`));
            shown = PAGE;
            list = puzzles.cached(size);
            render();
            load();
        }, { 'aria-label': 'Board size' })));
    renderSizes(null);

    const el = h('div.page.wide',
        h('div.page-head',
            h('div.grow',
                h('a.btn.link.back-link', { href: app.url('/play'), 'data-link': '' }, '‹ Menu'),
                h('h1.page-title', 'Puzzles'), summary)),
        h('section.card.compact',
            h('p.m0', 'Every puzzle has exactly one answer and a norm, the score to beat. Use as few rays as you can: ',
                starsTag(1), ' solved · ', starsTag(2), ' at or under the norm · ', starsTag(3),
                ' at 75% of the norm or better (at least 3 points under it).'),
            app.isGuest ? h('p.muted.small.mt8.m0', 'Playing as a guest: your stars stay in this browser. ',
                h('a', { href: app.url(`/login?next=${encodeURIComponent('/puzzles')}`) }, 'Sign in'),
                app.boot.registrationOpen ? [' or ', h('a', { href: app.url('/register') }, 'create a free account')] : null,
                ' to be on the leaderboards and earn rewards.') : null,
            h('div.puzzle-filters.mt12',
                sizeField,
                field('Difficulty', select([{ label: 'Every difficulty', value: 0 }, ...DIFFICULTIES.map((d, i) => ({ label: d, value: i + 1 }))],
                    difficulty, (v) => { difficulty = v; shown = PAGE; render(); }, { 'aria-label': 'Difficulty' })),
                field('Show', select(SHOW_OPTIONS, show, (v) => { show = v; shown = PAGE; render(); }, { 'aria-label': 'Show' }))),
            h('p.muted.small.mt8.difficulty-legend', 'Colour on the left: ', DIFFICULTIES.map((d, i) => h(`span.diff-key.d${i + 1}`, d))),
            nextBox),
        status, grid, empty, more);

    function play(puzzle) {
        app.play(Layout.parse(puzzle.code), puzzles.gameOf(puzzle), null);
    }

    function filtered() {
        return (list ?? []).filter((p) => (!difficulty || p.difficulty === difficulty)
            && (show === 'all' || (show === 'unsolved' ? p.stars === 0 : p.stars < MAX_STARS)));
    }

    function tile(p) {
        const title = `${p.name} · ${atomsText(p.atoms)} · ${difficultyText(p.difficulty)} · norm ${p.norm}`
            + ` (★★★ at ${threeStarScore(p.norm)})${p.best != null ? ` · your best: ${p.best} points` : ''}`
            + ` · solved by ${plural(p.solvers, 'player')}`;
        return h(`button.puzzle-tile.d${p.difficulty ?? 0}${p.stars ? '.solved' : ''}`, { type: 'button', title, 'aria-label': title, onclick: () => play(p) },
            h('span.puzzle-no', `#${p.number ?? '?'}`),
            starsTag(p.stars),
            h('span.puzzle-meta', `Norm ${p.norm}`));
    }

    function render() {
        if (!list) {
            fill(grid);
            fill(nextBox);
            more.hidden = true;
            empty.hidden = true;
            return;
        }
        const solved = list.filter((p) => p.stars > 0).length;
        const stars = list.reduce((sum, p) => sum + p.stars, 0);
        summary.textContent = list.length === 0
            ? `No ${sizeText(size)} puzzles yet.`
            : `${sizeText(size)}: ${solved} of ${plural(list.length, 'puzzle')} solved · ${stars} of ${list.length * MAX_STARS} stars`;
        const items = filtered();
        const next = items.find((p) => p.stars === 0) ?? items.find((p) => p.stars < MAX_STARS);
        fill(nextBox, next
            ? h('div.row.mt16',
                button('Play next puzzle ›', () => play(next), 'accent big'),
                h('span.muted', `${next.name} · ${difficultyText(next.difficulty)} · norm ${next.norm}`))
            : items.length ? h('p.success-text.strong.mt16.m0', `Three stars on every puzzle here!`) : null);
        fill(grid, items.slice(0, shown).map(tile));
        more.hidden = items.length <= shown;
        more.textContent = `Show more (${items.length - shown} left)`;
        empty.hidden = !(items.length === 0 && list.length > 0);
    }

    async function load() {
        const version = ++loadVersion;
        status.hidden = true;
        try {
            const items = await puzzles.list(size, { fresh: true });
            if (version !== loadVersion) return;
            list = items;
            renderSizes(await puzzles.sizes());
        } catch (e) {
            if (version !== loadVersion) return;
            status.hidden = false;
            status.textContent = e.status ? `The server said: ${e.message}` : 'The puzzles could not be loaded. Check the connection and try again.';
            if (!list) summary.textContent = '';
        }
        render();
    }

    render();
    load();
    return {
        el,
        title: 'Puzzles',
        onLeft() {
            loadVersion++;
        },
    };
}
