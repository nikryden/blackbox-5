// Port of src/BlackBox.Core/Board.cs: board constants, cells, directions and the 32 numbered ports.
// Cells are { col, row } with (0,0) top-left; ports are numbered counter-clockwise like the original game:
// left 1-8 (top to bottom), bottom 9-16 (left to right), right 17-24 (bottom to top), top 25-32 (right to left).

export const SIZE = 8;
export const PORT_COUNT = SIZE * 4;

export const Direction = Object.freeze({ Up: 0, Right: 1, Down: 2, Left: 3 });
export const Side = Object.freeze({ Left: 0, Bottom: 1, Right: 2, Top: 3 });

export const turnLeft = (d) => (d + 3) % 4;
export const turnRight = (d) => (d + 1) % 4;
export const reverse = (d) => (d + 2) % 4;

export function cell(col, row) {
    return { col, row };
}

export function contains(c) {
    return c.col >= 0 && c.col < SIZE && c.row >= 0 && c.row < SIZE;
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

/** Chess-like name, e.g. "A1" for the top-left cell. */
export function cellName(c) {
    return String.fromCharCode(65 + c.col) + (c.row + 1);
}

/** "B2" -> { col: 1, row: 1 }, or null. */
export function parseCell(name) {
    const m = /^([A-Ha-h])([1-8])$/.exec(String(name).trim());
    return m ? cell(m[1].toUpperCase().charCodeAt(0) - 65, Number(m[2]) - 1) : null;
}

export function sameCell(a, b) {
    return a.col === b.col && a.row === b.row;
}

/** Index 0..63 (row by row), handy as a map key. */
export const cellIndex = (c) => c.row * SIZE + c.col;
export const cellFromIndex = (i) => cell(i % SIZE, Math.floor(i / SIZE));

export function* allCells() {
    for (let row = 0; row < SIZE; row++) {
        for (let col = 0; col < SIZE; col++) {
            yield cell(col, row);
        }
    }
}

// ----- ports -----

export function portSide(number) {
    return Math.floor((number - 1) / SIZE);
}

function portOffset(number) {
    return (number - 1) % SIZE;
}

/** The board cell directly inside this port. */
export function edgeCell(number) {
    const offset = portOffset(number);
    switch (portSide(number)) {
        case Side.Left: return cell(0, offset);
        case Side.Bottom: return cell(offset, SIZE - 1);
        case Side.Right: return cell(SIZE - 1, SIZE - 1 - offset);
        default: return cell(SIZE - 1 - offset, 0);
    }
}

/** Direction a ray travels when fired from this port. */
export function inward(number) {
    switch (portSide(number)) {
        case Side.Left: return Direction.Right;
        case Side.Bottom: return Direction.Up;
        case Side.Right: return Direction.Left;
        default: return Direction.Down;
    }
}

/** The position just outside the box where this port sits. */
export function outside(number) {
    return step(edgeCell(number), reverse(inward(number)));
}

/** The port at a position just outside the box. */
export function portFromOutside(c) {
    const last = SIZE - 1;
    if (c.col === -1 && c.row >= 0 && c.row <= last) return 1 + c.row;
    if (c.row === SIZE && c.col >= 0 && c.col <= last) return 9 + c.col;
    if (c.col === SIZE && c.row >= 0 && c.row <= last) return 17 + (last - c.row);
    if (c.row === -1 && c.col >= 0 && c.col <= last) return 25 + (last - c.col);
    throw new RangeError('Not a port position.');
}

export function allPorts() {
    return Array.from({ length: PORT_COUNT }, (_, i) => i + 1);
}
