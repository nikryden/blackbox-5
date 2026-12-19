// Creates a game or edits a saved one (EditorViewModel / EditorView.xaml), with a live preview of every ray.
import { SoundEffect } from '../audio/catalog.js';
import { Layout, clampRandomAtoms, maxAtoms } from '../core/layout.js';
import { MarkerKind, traceAll } from '../core/session.js';
import { GameOrigin, LibraryError } from '../library.js';
import { createBoard } from '../board-view.js';
import { SIZE_OPTIONS, atomsText, button, confirm, field, h, minutesToMs, select } from '../ui.js';

export function editorPage(app, editing) {
    const { library, sounds, online } = app;
    let layout = editing ? Layout.parse(editing.code) : Layout.empty; // new games start on the classic 8×8 board
    let dirty = false;
    let showRays = true;

    let board = makeBoard();

    const nameInput = h('input.input', { value: editing?.name ?? library.uniqueName('My game'), maxLength: 60, 'aria-label': 'Name' });
    nameInput.addEventListener('input', () => { dirty = true; validate(); });
    const atomText = h('div.big-value.mt16');
    const raySummary = h('p.muted.m0');
    const rays = h('input', { type: 'checkbox', checked: true });
    rays.addEventListener('change', () => { showRays = rays.checked; refresh(); });
    const problem = h('p.danger-text.mt12', { hidden: true });
    const saveAndPlay = button('Save and play', () => save(true), 'accent big block', { class: 'mt16' });
    const saveOnly = button('Save to library', () => save(false), 'block', { class: 'mt8' });
    const historyWarning = editing && editing.plays.length > 0
        ? h('p.warning-text.mt12', `This game has ${editing.plays.length} recorded plays. Changing the atoms clears its history.`)
        : null;

    const side = h('aside.side',
        h('a.btn.link.back-link', { href: app.url(editing ? `/library/${editing.id}` : '/play'), 'data-link': '' }, '‹ Back'),
        h('h1.page-title', editing ? `Edit "${editing.name}"` : 'Create a game'),
        h('p.muted.mt4', 'Click cells to place or remove atoms. The rim shows what each ray would reveal, so you can check the puzzle is fair.'),
        h('section.card.mt16',
            h('span.field-label', 'Name'), nameInput,
            h('div.mt10', field('Board', select(SIZE_OPTIONS, layout.size, resize, { 'aria-label': 'Board size' }), h('span.muted.small',
                'Only 8×8 games can be played in the desktop app.'))),
            atomText, raySummary,
            h('label.check.mt10', rays, 'Show ray preview on the rim'),
            h('div.grid2.mt12',
                button('Random atoms', () => {
                    layout = Layout.random(clampRandomAtoms(layout.count, layout.size), layout.size);
                    dirty = true;
                    refresh();
                }),
                button('Clear', () => { layout = Layout.emptyOf(layout.size); dirty = true; refresh(); }))),
        historyWarning, problem, saveAndPlay, saveOnly);

    const el = h('div.play-page', board.el, side);

    function makeBoard() {
        const b = createBoard({ size: layout.size, onCell: toggleAtom });
        b.setAllPortsEnabled(false);
        return b;
    }

    /** A new board size: the atoms that still fit stay (at most as many as the new size allows). */
    function resize(size) {
        if (size === layout.size) return;
        const kept = layout.atoms.filter((c) => c.col < size && c.row < size).slice(0, maxAtoms(size));
        layout = Layout.from(kept, size);
        const old = board.el;
        board = makeBoard();
        old.replaceWith(board.el);
        dirty = true;
        refresh();
    }

    function toggleAtom(c) {
        const most = maxAtoms(layout.size);
        if (!layout.contains(c) && layout.count >= most) {
            setProblem(`A ${layout.size}×${layout.size} game can have at most ${most} atoms.`);
            return;
        }
        layout = layout.toggle(c);
        sounds.play(layout.contains(c) ? SoundEffect.PlaceAtom : SoundEffect.RemoveAtom);
        dirty = true;
        refresh();
    }

    function refresh() {
        const { cellFromIndex } = layout.geometry;
        for (let i = 0; i < layout.size * layout.size; i++) board.setCell(i, layout.contains(cellFromIndex(i)) ? 'atom' : '', true);
        const markers = traceAll(layout);
        board.showMarkers(showRays ? markers : new Map());
        const all = [...markers.values()];
        const hits = all.filter((m) => m.kind === MarkerKind.Hit).length;
        const reflections = all.filter((m) => m.kind === MarkerKind.Reflection).length;
        const detours = new Set(all.filter((m) => m.kind === MarkerKind.Detour).map((m) => m.detourNumber)).size;
        raySummary.textContent = layout.count === 0 ? '' : `${hits} hits · ${reflections} reflections · ${detours} detours`;
        atomText.textContent = layout.count === 0 ? 'Click cells to place atoms' : atomsText(layout.count);
        validate();
    }

    function setProblem(text) {
        problem.textContent = text ?? '';
        problem.hidden = !text;
    }

    function validate() {
        const error = library.validateLayout(layout, editing) ?? library.validateName(nameInput.value, editing);
        setProblem(error);
        saveAndPlay.disabled = saveOnly.disabled = !!error;
    }

    async function save(play) {
        let game;
        let share = false;
        let renamed = false;
        try {
            if (!editing) {
                game = library.addCreated(nameInput.value, layout);
                share = true;
            } else {
                const layoutChanged = editing.code !== layout.code;
                if (layoutChanged && editing.plays.length > 0
                    && !(await confirm('Change atoms', `"${editing.name}" has ${editing.plays.length} recorded plays. Changing the atoms deletes them. Continue?`))) {
                    return;
                }
                renamed = editing.name !== nameInput.value.trim();
                library.rename(editing, nameInput.value);
                if (layoutChanged) {
                    library.changeLayout(editing, layout);
                    editing.origin = GameOrigin.Created; // it is no longer the random/imported layout
                    share = true; // new atoms = a new game online
                }
                game = editing;
            }
        } catch (e) {
            if (e instanceof LibraryError) {
                setProblem(e.message);
                return;
            }
            throw e;
        }
        dirty = false;
        app.save();
        if (share) online.gameCreated(game);
        else if (renamed) online.gameRenamed(game);
        if (play) app.play(Layout.parse(game.code), game, minutesToMs(library.settings.timeLimitMinutes));
        else app.navigate(`/library/${game.id}`);
    }

    refresh();

    return {
        el,
        title: editing ? `Edit ${editing.name}` : 'Create a game',
        async tryLeave() {
            return !dirty || confirm('Discard changes', 'Leave without saving this game?');
        },
    };
}
