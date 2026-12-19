// Port of src/BlackBox.Core/RayTracer.cs. Standard Black Box rules:
//  - an atom directly ahead absorbs the ray (hit);
//  - an atom diagonally ahead turns the ray 90° away from it; atoms diagonally ahead on both sides send it back;
//  - an atom diagonally next to the entry cell reflects the ray before it enters (edge reflection);
//  - a ray that leaves through its own entry port is a reflection; any other exit is a detour.
// solver.js applies the same rules to partly known boards (moveRay, emptyRun): change it with these rules.
import { reverse, step, turnLeft, turnRight } from './board.js';

export const RayOutcome = Object.freeze({ Hit: 'Hit', Reflection: 'Reflection', Detour: 'Detour' });

/** @returns {{ entry: number, outcome: string, exit: number|null, path: {col:number,row:number}[] }} */
export function trace(layout, entry) {
    const { size, contains, inward, outside, portFromOutside } = layout.geometry;
    let position = outside(entry);
    let direction = inward(entry);
    let outsideAtStart = true;
    const path = [];

    // A ray visits each (cell, direction) at most once, so this bound is never reached in practice.
    for (let n = 0; n < size * size * 4 + 8; n++) {
        const ahead = step(position, direction);
        if (contains(ahead)) {
            if (layout.contains(ahead)) {
                return { entry, outcome: RayOutcome.Hit, exit: null, path };
            }
            const atomLeft = layout.contains(step(ahead, turnLeft(direction)));
            const atomRight = layout.contains(step(ahead, turnRight(direction)));
            if (atomLeft || atomRight) {
                if (outsideAtStart) {
                    return { entry, outcome: RayOutcome.Reflection, exit: entry, path };
                }
                direction = atomLeft && atomRight ? reverse(direction) : atomLeft ? turnRight(direction) : turnLeft(direction);
                continue;
            }
        }

        position = ahead;
        outsideAtStart = false;
        if (!contains(position)) {
            const exit = portFromOutside(position);
            return exit === entry
                ? { entry, outcome: RayOutcome.Reflection, exit: entry, path }
                : { entry, outcome: RayOutcome.Detour, exit, path };
        }
        path.push(position);
    }
    throw new Error('Ray did not terminate.');
}
