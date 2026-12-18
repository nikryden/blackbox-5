// Port of src/BlackBox.Core/Board.cs: board constants, cells, directions and the numbered ports.
// Cells are { col, row } with (0,0) top-left; ports are numbered counter-clockwise like the original game:
// left 1..n (top to bottom), bottom n+1..2n (left to right), right 2n+1..3n (bottom to top), top 3n+1..4n (right to left).
// The web game also has other board sizes (docs/plan-web-game.md): geometry(n) gives the same functions for an
// n×n board. The module-level exports are the classic 8×8 board, which the app (C#) and the PHP server share.

export const SIZE = 8;
export const PORT_COUNT = SIZE * 4;
export const MIN_SIZE = 6;
export const MAX_SIZE = 15;

export const Direction = Object.freeze({ Up: 0, Right: 1, Down: 2, Left: 3 });
export const Side = Object.freeze({ Left: 0, Bottom: 1, Right: 2, Top: 3 });

export const turnLeft = (d) => (d + 3) % 4;
export const turnRight = (d) => (d + 1) % 4;
export const reverse = (d) => (d + 2) % 4;

export function cell(col, row) {
    return { col, row };
}

export function step(c, direction) {
    switch (direction) {
        case Direction.Up: return cell(c.col, c.row - 1);
        case Direction.Right: return cell(c.col + 1, c.row);
        case Direction.Down: return cell(c.col, c.row + 1);
        case Direction.Left: return cell(c.col - 1, c.row);
        default: throw new RangeError('direction');
    }
}

export function sameCell(a, b) {
    return a.col === b.col && a.row === b.row;
}

export const isBoardSize = (n) => Number.isInteger(n) && n >= MIN_SIZE && n <= MAX_SIZE;

const geometries = new Map();

/** Cells, ports and names of an n×n board (6..15). One frozen object per size. */
export function geometry(n = SIZE) {
    let g = geometries.get(n);
    if (g) return g;
    if (!isBoardSize(n)) throw new RangeError(`Board size ${n} is not supported (${MIN_SIZE}-${MAX_SIZE}).`);
    const last = n - 1;
    const contains = (c) => c.col >= 0 && c.col < n && c.row >= 0 && c.row < n;
    const portSide = (number) => Math.floor((number - 1) / n);
    const portOffset = (number) => (number - 1) % n;
    const edgeCell = (number) => {
        const offset = portOffset(number);
        switch (portSide(number)) {
            case Side.Left: return cell(0, offset);
            case Side.Bottom: return cell(offset, last);
            case Side.Right: return cell(last, last - offset);
            default: return cell(last - offset, 0);
        }
    };
    const inward = (number) => {
        switch (portSide(number)) {
            case Side.Left: return Direction.Right;
            case Side.Bottom: return Direction.Up;
            case Side.Right: return Direction.Left;
            default: return Direction.Down;
        }
    };
    const namePattern = new RegExp(`^([A-${String.fromCharCode(64 + n)}])([0-9]{1,2})$`, 'i');
    g = Object.freeze({
        size: n,
        portCount: n * 4,
        contains,
        /** Chess-like name, e.g. "A1" for the top-left cell, "O15" for the bottom-right one of a 15×15 board. */
        cellName: (c) => String.fromCharCode(65 + c.col) + (c.row + 1),
        /** "B2" -> { col: 1, row: 1 }, or null when it is not on this board. */
        parseCell(name) {
            const m = namePattern.exec(String(name).trim());
            if (!m || !/^[1-9]/.test(m[2])) return null;
            const c = cell(m[1].toUpperCase().charCodeAt(0) - 65, Number(m[2]) - 1);
            return contains(c) ? c : null;
        },
        /** Index 0..n²-1 (row by row), handy as a map key. */
        cellIndex: (c) => c.row * n + c.col,
        cellFromIndex: (i) => cell(i % n, Math.floor(i / n)),
        *allCells() {
            for (let row = 0; row < n; row++) {
                for (let col = 0; col < n; col++) yield cell(col, row);
            }
        },
        isPort: (number) => Number.isInteger(number) && number >= 1 && number <= n * 4,
        portSide,
        /** The board cell directly inside this port. */
        edgeCell,
        /** Direction a ray travels when fired from this port. */
        inward,
        /** The position just outside the box where this port sits. */
        outside: (number) => step(edgeCell(number), reverse(inward(number))),
        /** The port at a position just outside the box. */
        portFromOutside(c) {
            if (c.col === -1 && c.row >= 0 && c.row <= last) return 1 + c.row;
            if (c.row === n && c.col >= 0 && c.col <= last) return n + 1 + c.col;
            if (c.col === n && c.row >= 0 && c.row <= last) return 2 * n + 1 + (last - c.row);
            if (c.row === -1 && c.col >= 0 && c.col <= last) return 3 * n + 1 + (last - c.col);
            throw new RangeError('Not a port position.');
        },
        allPorts: () => Array.from({ length: n * 4 }, (_, i) => i + 1),
    });
    geometries.set(n, g);
    return g;
}

// ----- the classic 8×8 board -----

const classic = geometry(SIZE);
export const contains = classic.contains;
export const cellName = classic.cellName;
export const parseCell = classic.parseCell;
export const cellIndex = classic.cellIndex;
export const cellFromIndex = classic.cellFromIndex;
export const allCells = classic.allCells;
export const portSide = classic.portSide;
export const edgeCell = classic.edgeCell;
export const inward = classic.inward;
export const outside = classic.outside;
export const portFromOutside = classic.portFromOutside;
export const allPorts = classic.allPorts;
