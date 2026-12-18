// The board as drawn by src/BlackBox/Themes/Board.xaml and ViewModels/BoardItems.cs: an (n+2)x(n+2) grid with
// numbered ports on the rim and the n×n box of cells inside (8×8 in the app; 6..15 on the web, docs/plan-web-game.md).
// Cell states: '', guess, atom, correct, wrong, missed.
import { SIZE, cell, geometry } from './core/board.js';
import { MarkerKind } from './core/session.js';
import { DEFAULT_ATOM_STYLE, DEFAULT_DETOUR_THEME, detourSymbol, rainbowHue } from './looks.js';
import { h } from './ui.js';

/** Detour colours, by detour number (DetourPalette in Board.xaml). */
export const DETOUR_COLORS = ['#4c8dff', '#b37feb', '#2ec4b6', '#ff8a3d', '#e86bb8', '#8bd346', '#5cc8f0', '#d9c34a', '#9e8cff', '#f0716b'];
export const detourColor = (n) => DETOUR_COLORS[((n > 0 ? n : 1) - 1) % DETOUR_COLORS.length];

let detourTheme = DEFAULT_DETOUR_THEME;

/** Applies the player's look settings (atom style on <html>, detour theme for boards drawn from now on). Web only. */
export function applyLooks(settings) {
    detourTheme = settings.detourTheme ?? DEFAULT_DETOUR_THEME;
    document.documentElement.dataset.atom = settings.atomStyle ?? DEFAULT_ATOM_STYLE;
}

/** The detour marker drawn inside a port label (also used by the settings preview). */
export function detourLabel(label, n, theme = detourTheme) {
    const symbol = detourSymbol(theme, n);
    label.classList.toggle('symbol', symbol.kind !== 'number');
    if (symbol.kind === 'shape') {
        const shape = h('span.shape');
        shape.style.clipPath = symbol.value;
        label.replaceChildren(shape);
    } else {
        label.replaceChildren(symbol.value);
    }
    return symbol.name;
}

/** Boards from this size up get a compact rim on narrow screens (app.css, `.board.large`). */
export const LARGE_BOARD = 10;

/**
 * size: the board is size×size (6..15, default 8). onMark (optional): right-click on a cell, to mark it as empty (web only).
 * @param {{ size?: number, onFire?: (port: number) => void, onCell?: (c: {col:number,row:number}) => void, onMark?: (c: {col:number,row:number}) => void }} handlers
 */
export function createBoard({ size = SIZE, onFire = () => {}, onCell = () => {}, onMark = null } = {}) {
    const { cellIndex, cellName, portFromOutside } = geometry(size);
    const ports = new Map();
    const cells = new Map();
    const grid = h('div.board-grid', { role: 'grid', 'aria-label': `Black box, ${size} by ${size}` });

    for (let row = -1; row <= size; row++) {
        for (let col = -1; col <= size; col++) {
            const rimRow = row === -1 || row === size;
            const rimCol = col === -1 || col === size;
            if (rimRow && rimCol) {
                grid.append(h('div.corner', { 'aria-hidden': 'true' }));
            } else if (rimRow || rimCol) {
                const number = portFromOutside(cell(col, row));
                const el = h('button.port', { type: 'button', 'aria-label': `Port ${number}`, title: `Port ${number}: click to fire a ray` },
                    h('span.disc'), h('span.label', String(number)));
                el.addEventListener('click', () => !el.disabled && onFire(number));
                ports.set(number, el);
                grid.append(el);
            } else {
                const c = cell(col, row);
                const el = h('button.cell', { type: 'button', 'aria-label': `Cell ${cellName(c)}`, title: cellName(c) },
                    h('span.atom'), h('span.ring'), h('span.cross'));
                el.addEventListener('click', () => !el.disabled && onCell(c));
                if (onMark) {
                    el.addEventListener('contextmenu', (e) => {
                        e.preventDefault();
                        if (!el.disabled) onMark(c);
                    });
                }
                // Rainbow atom style: a colour per cell, spread so neighbours differ.
                el.style.setProperty('--hue', String(rainbowHue(c.col, c.row)));
                cells.set(cellIndex(c), el);
                grid.append(el);
            }
        }
    }

    const el = h('div.board', h('div.board-box', grid));
    el.style.setProperty('--n', String(size));
    el.classList.toggle('large', size >= LARGE_BOARD);

    return {
        el,
        size,

        /** Shows markers (Map port -> {kind, detourNumber}); ports without one are cleared. */
        showMarkers(markers) {
            const ends = new Map();
            for (const m of markers.values()) {
                if (m.kind === MarkerKind.Detour) ends.set(m.detourNumber, [...(ends.get(m.detourNumber) ?? []), m.port]);
            }
            for (const [number, port] of ports) {
                const m = markers.get(number);
                const label = port.querySelector('.label');
                port.classList.remove('hit', 'reflection', 'detour');
                port.style.removeProperty('--detour');
                label.classList.remove('symbol');
                if (!m) {
                    label.textContent = String(number);
                    port.title = `Port ${number}: click to fire a ray`;
                } else if (m.kind === MarkerKind.Hit) {
                    port.classList.add('hit');
                    label.textContent = 'H';
                    port.title = `Port ${number}: hit - the ray was absorbed by an atom`;
                } else if (m.kind === MarkerKind.Reflection) {
                    port.classList.add('reflection');
                    label.textContent = 'R';
                    port.title = `Port ${number}: reflection - the ray came back out here`;
                } else {
                    const partner = (ends.get(m.detourNumber) ?? []).find((n) => n !== number) ?? 0;
                    port.classList.add('detour');
                    port.style.setProperty('--detour', detourColor(m.detourNumber));
                    const name = detourLabel(label, m.detourNumber);
                    const which = name === String(m.detourNumber) ? name : `${m.detourNumber} (${name})`;
                    port.title = `Port ${number}: detour ${which} - the ray came out at port ${partner}`;
                }
            }
        },

        setPortEnabled(number, enabled) {
            ports.get(number).disabled = !enabled;
        },

        setAllPortsEnabled(enabled) {
            for (const port of ports.values()) port.disabled = !enabled;
        },

        /** The port the how-to-play guide asks for (it pulses); null for none. */
        setTarget(number) {
            for (const [n, port] of ports) port.classList.toggle('target', n === number);
        },

        /** Highlights the cells a ray went through (empty to clear). */
        showPath(path) {
            const on = new Set(path.map(cellIndex));
            for (const [i, el] of cells) el.classList.toggle('path', on.has(i));
        },

        /**
         * @param {number} index cell index @param {''|'guess'|'atom'|'correct'|'wrong'|'missed'} state
         * @param {boolean} blocked enabled, but no guess can go here now (all atoms placed): no hover, plain cursor
         */
        setCell(index, state, enabled = true, blocked = false) {
            const el = cells.get(index);
            el.dataset.state = state;
            el.disabled = !enabled;
            el.classList.toggle('blocked', enabled && blocked);
        },

        /** A cell the player marked as empty (a note only; web only). */
        setMark(index, marked) {
            const el = cells.get(index);
            el.classList.toggle('marked', marked);
            el.title = marked ? `${el.getAttribute('aria-label').slice(5)}: marked empty` : el.getAttribute('aria-label').slice(5);
        },
    };
}
