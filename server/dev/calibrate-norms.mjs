// Calibrates the norm formula on the 80 booklet games (private/sql/booklet_games.sql): for each game the solver
// finds M (the fewest rays that settle the layout), then the script picks the slack for which ceil(M × slack) comes
// closest to the booklet norms, and difficulty steps that split the booklet into quarters.
// Prints a short summary only; copy the numbers into NORM_SLACK and DIFFICULTY_STEPS in core/solver.js.
//   node server/dev/calibrate-norms.mjs          (or: docker run --rm -v "$PWD/server:/srv" node:22-alpine node /srv/dev/calibrate-norms.mjs)
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const server = join(dirname(fileURLToPath(import.meta.url)), '..');
const { Layout } = await import(join(server, 'public/assets/js/core/layout.js'));
const solver = await import(join(server, 'public/assets/js/core/solver.js'));

const sql = readFileSync(join(server, 'private/sql/booklet_games.sql'), 'utf8');
const games = [...sql.matchAll(/\('([0-9A-Z]{13})', 'Game (\d+) - Norm (\d+)'/g)].map(([, code, game, norm]) => ({
    code,
    game: Number(game),
    norm: Number(norm),
}));
if (games.length !== 80) throw new Error(`Expected 80 booklet games, found ${games.length}.`);

const started = performance.now();
const rows = [];
for (const g of games) {
    const layout = Layout.parse(g.code);
    const r = solver.minimalRays(layout);
    rows.push({ ...g, atoms: layout.count, fair: r.fair, m: r.rays, average: r.average, shots: r.allShots });
}
const seconds = ((performance.now() - started) / 1000).toFixed(1);
const fair = rows.filter((r) => r.fair === true);
const count = (values) => Object.entries(values.reduce((acc, v) => ({ ...acc, [v]: (acc[v] ?? 0) + 1 }), {})).map(([k, v]) => `${k}:${v}`).join(' ');

console.log(`Booklet: ${rows.length} games, ${fair.length} fair, solver ${seconds}s (${solver.NORM_ORDERS} orders each).`);
if (fair.length < rows.length) console.log(`Not fair: ${rows.filter((r) => r.fair !== true).map((r) => `game ${r.game} (${r.fair})`).join(', ')}`);
console.log(`M (rays):        ${count(fair.map((r) => r.m))}`);
console.log(`Booklet norms:   ${count(fair.map((r) => r.norm))}`);

// Slack: least total distance |ceil(M × s) − norm|; ties go to the one with most exact hits, then the smaller s.
let best = null;
for (let s100 = 100; s100 <= 500; s100++) {
    const s = s100 / 100;
    let error = 0, exact = 0, within1 = 0, over = 0;
    for (const r of fair) {
        const d = solver.normFor(r.m, s) - r.norm;
        error += Math.abs(d);
        if (d === 0) exact++;
        if (Math.abs(d) <= 1) within1++;
        if (d > 0) over++;
    }
    if (!best || error < best.error || (error === best.error && exact > best.exact)) best = { s, error, exact, within1, over };
}
const ratios = fair.map((r) => r.norm / r.m).sort((a, b) => a - b);
const median = (list) => list[Math.floor(list.length / 2)];
console.log(`norm / M:        min ${ratios[0].toFixed(2)}, median ${median(ratios).toFixed(2)}, max ${ratios.at(-1).toFixed(2)}`);
console.log(`Best slack:      ${best.s} (mean error ${(best.error / fair.length).toFixed(2)}, exact ${best.exact}/${fair.length}, ` +
    `within 1: ${best.within1}, above the booklet: ${best.over})`);
console.log(`In use:          NORM_SLACK ${solver.NORM_SLACK}`);

// Difficulty: quarters of the rays per atom a random firing order ends with (closer to the booklet than M).
const perAtom = fair.map((r) => r.average / r.atoms).sort((a, b) => a - b);
const quarter = (q) => perAtom[Math.min(perAtom.length - 1, Math.floor((q * perAtom.length) / 4))];
const steps = [quarter(1), quarter(2), quarter(3)].map((v) => Math.round(v * 100) / 100);
console.log(`Average / atom:  min ${perAtom[0].toFixed(2)}, median ${median(perAtom).toFixed(2)}, max ${perAtom.at(-1).toFixed(2)}`);
console.log(`Steps (quarters): [${steps.join(', ')}]; in use [${solver.DIFFICULTY_STEPS.join(', ')}] -> ` +
    `difficulty ${count(fair.map((r) => solver.difficultyFor(r.average, r.atoms)))}`);

console.log('Samples (game: atoms, M, booklet norm, norm with the best slack):');
for (const r of fair.slice(0, 6)) console.log(`  ${r.game}: ${r.atoms} atoms, M ${r.m}, booklet ${r.norm}, computed ${solver.normFor(r.m, best.s)}`);
