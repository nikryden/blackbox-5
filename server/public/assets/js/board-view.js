// The board as drawn by src/BlackBox/Themes/Board.xaml and ViewModels/BoardItems.cs: a 10x10 grid with
// numbered ports on the rim and the 8x8 box of cells inside. Cell states: '', guess, atom, correct, wrong, missed.
import { SIZE, cell, cellIndex, cellName, portFromOutside } from './core/board.js';
import { MarkerKind } from './core/session.js';
import { h } from './ui.js';

/** Detour colours, by detour number (DetourPalette in Board.xaml). */
export const DETOUR_COLORS = ['#4c8dff', '#b37feb', '#2ec4b6', '#ff8a3d', '#e86bb8', '#8bd346', '#5cc8f0', '#d9c34a', '#9e8cff', '#f0716b'];
export const detourColor = (n) => DETOUR_COLORS[((n > 0 ? n : 1) - 1) % DETOUR_COLORS.length];

/**
 * @param {{ onFire?: (port: number) => void, onCell?: (c: {col:number,row:number}) => void }} handlers
 */
export function createBoard({ onFire = () => {}, onCell = () => {} } = {}) {
    const ports = new Map();
    const cells = new Map();
    const grid = h('div.board-grid', { role: 'grid', 'aria-label': 'Black box' });

    for (let row = -1; row <= SIZE; row++) {
        for (let col = -1; col <= SIZE; col++) {
            const rimRow = row === -1 || row === SIZE;
            const rimCol = col === -1 || col === SIZE;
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
                cells.set(cellIndex(c), el);
                grid.append(el);
            }
        }
    }

    const el = h('div.board', h('div.board-box', grid));

    return {
        el,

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
                    label.textContent = String(m.detourNumber);
                    port.title = `Port ${number}: detour ${m.detourNumber} - the ray came out at port ${partner}`;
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

        /** @param {number} index cell index @param {''|'guess'|'atom'|'correct'|'wrong'|'missed'} state */
        setCell(index, state, enabled = true) {
            const el = cells.get(index);
            el.dataset.state = state;
            el.disabled = !enabled;
        },
    };
}
