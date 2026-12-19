// Writes private/tests/fixtures-sizes.json: layouts on every board size except 8×8 (which has fixtures.json from
// the C# app), with their codes and what every port's ray does. The web game (dev/test-js.mjs) and the PHP server
// (private/tests) both check them, so codes and rays stay the same in JS and PHP. Web only: the app has no sizes.
//   node server/dev/make-size-fixtures.mjs
import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const server = join(dirname(fileURLToPath(import.meta.url)), '..');
const { geometry, MIN_SIZE, MAX_SIZE, SIZE } = await import(join(server, 'public/assets/js/core/board.js'));
const { Layout, maxAtoms, randomAtomRange } = await import(join(server, 'public/assets/js/core/layout.js'));
const { trace } = await import(join(server, 'public/assets/js/core/raytracer.js'));

let seed = 20261218;
const next = () => (seed = (seed * 1103515245 + 12345) % 2147483648);

/** What a ray does, compactly: "H", "R" or "D<exit>". */
export const rayText = (ray) => (ray.outcome === 'Hit' ? 'H' : ray.outcome === 'Reflection' ? 'R' : `D${ray.exit}`);

const layouts = [];
for (let n = MIN_SIZE; n <= MAX_SIZE; n++) {
    if (n === SIZE) continue;
    const g = geometry(n);
    const [low, high] = randomAtomRange(n);
    for (const k of new Set([1, low, Math.round((low + high) / 2), high, maxAtoms(n)])) {
        const picked = new Set();
        while (picked.size < k) picked.add(next() % (n * n));
        const layout = Layout.from([...picked].map(g.cellFromIndex), n);
        layouts.push({
            size: n,
            atoms: layout.atoms.map(g.cellName),
            code: layout.code,
            rays: g.allPorts().map((p) => rayText(trace(layout, p))).join(' '),
        });
    }
}

const file = join(server, 'private/tests/fixtures-sizes.json');
writeFileSync(file, JSON.stringify({ note: 'Made by server/dev/make-size-fixtures.mjs. Rays: port 1, 2, ... (H hit, R reflection, D<exit> detour).', layouts }, null, 1) + '\n');
console.log(`Wrote ${layouts.length} layouts to ${file}`);
