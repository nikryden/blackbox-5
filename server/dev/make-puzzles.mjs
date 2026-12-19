// Makes the premade puzzles (docs/plan-web-game.md, phase 5): fair layouts with a norm, written to
// private/sql/puzzles.sql. Every puzzle has a slot with its own seed, so a run always makes the same puzzles; finished
// slots are kept in dev/out/puzzles.jsonl, so a stopped run goes on where it stopped. Uses every core
// (worker_threads); the big boards take hours of CPU in all. Prints a short summary only.
//   node server/dev/make-puzzles.mjs               make what is missing, then write the SQL
//   node server/dev/make-puzzles.mjs --sql         only write the SQL from what is made
//   node server/dev/make-puzzles.mjs --sql --partial   write it even when not all are made (to try the pages)
//   node server/dev/make-puzzles.mjs --per 3       a trial: 3 puzzles per size (into dev/out/trial.jsonl, no SQL)
//   --workers N   threads (default: every core)
// In WSL/Docker: docker run --rm -v "$PWD/server:/srv" node:22-alpine node /srv/dev/make-puzzles.mjs
import { appendFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { availableParallelism } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { Worker, isMainThread, parentPort, workerData } from 'node:worker_threads';

const here = dirname(fileURLToPath(import.meta.url));
const server = join(here, '..');
const core = (name) => import(pathToFileURL(join(server, 'public/assets/js/core', name)).href);

/** How many puzzles per board size: about 40% on 8×8, the rest spread so the big boards stay affordable. */
export const PUZZLES_PER_SIZE = Object.freeze({
    6: 350, 7: 350, 8: 2000, 9: 400, 10: 400, 11: 350, 12: 350, 13: 300, 14: 250, 15: 250,
});
/** Atoms on puzzles: the random-game ranges, but few on the biggest boards so the solver finishes. */
const PUZZLE_ATOMS = Object.freeze({ 13: [5, 10], 14: [6, 10], 15: [6, 10] });

if (isMainThread) await main();
else await worker();

// ----- worker: one slot at a time -----

async function worker() {
    const { Layout, randomAtomRange } = await core('layout.js');
    const solver = await core('solver.js');
    const skip = new Set(workerData.skip);
    parentPort.on('message', ({ slot, size, attempt, code }) => {
        const started = performance.now();
        if (code) {
            // A puzzle made before rays per atom were kept: only the first orders again (they give the same mean).
            const layout = Layout.parse(code);
            const r = solver.minimalRays(layout, { orders: solver.AVERAGE_ORDERS });
            parentPort.postMessage({ slot, size, code, perAtom: r.average / layout.count, update: true });
            return;
        }
        const random = solver.seededRandom(solver.seedOf(`puzzle:${size}:${slot}:${attempt}`));
        const [lo, hi] = PUZZLE_ATOMS[size] ?? randomAtomRange(size);
        const cells = size * size;
        for (let tries = 1; ; tries++) {
            const k = lo + Math.floor(random() * (hi - lo + 1));
            const picked = new Set();
            while (picked.size < k) picked.add(Math.floor(random() * cells));
            let mask = 0n;
            for (const i of picked) mask |= 1n << BigInt(i);
            const layout = new Layout(mask, size);
            if (skip.has(layout.code)) continue;
            const r = solver.minimalRays(layout);
            if (r.fair !== true) continue;
            // perAtom: rays per atom of a random firing order; the difficulty steps of each size come from these.
            parentPort.postMessage({
                slot, size, code: layout.code, atoms: k, norm: solver.normFor(r.rays), normRays: r.rays,
                perAtom: r.average / k, tries, ms: Math.round(performance.now() - started),
            });
            return;
        }
    });
}

// ----- main: schedule the slots, keep the results, write the SQL -----

async function main() {
    const args = process.argv.slice(2);
    const option = (name) => {
        const i = args.indexOf(name);
        return i >= 0 ? args[i + 1] : undefined;
    };
    const sqlOnly = args.includes('--sql');
    const partial = args.includes('--partial');
    const per = option('--per') ? Number(option('--per')) : null;
    const threads = Number(option('--workers') ?? availableParallelism());

    const out = join(here, 'out');
    mkdirSync(out, { recursive: true });
    const cacheFile = join(out, per ? 'trial.jsonl' : 'puzzles.jsonl');

    // Booklet games stay what they are: never a puzzle.
    const booklet = [...readFileSync(join(server, 'private/sql/booklet_games.sql'), 'utf8').matchAll(/\('([0-9A-Z]{13})'/g)].map((m) => m[1]);

    const solver = await core('solver.js');
    const done = new Map(); // slot key -> result (a later line for a slot adds to the earlier one)
    const key = (size, slot) => `${size}:${slot}`;
    if (existsSync(cacheFile)) {
        for (const line of readFileSync(cacheFile, 'utf8').split('\n')) {
            if (!line.trim()) continue;
            const r = JSON.parse(line);
            const before = done.get(key(r.size, r.slot));
            done.set(key(r.size, r.slot), r.update && before?.code === r.code ? { ...before, perAtom: r.perAtom } : r);
        }
    }

    const wanted = [];
    for (const [size, count] of Object.entries(PUZZLES_PER_SIZE)) {
        for (let slot = 0; slot < (per ?? count); slot++) wanted.push({ size: Number(size), slot, attempt: 0 });
    }
    // A code may come up twice (another slot, or a different attempt): the later slot tries again with a new seed.
    const codes = new Map();
    for (const r of done.values()) {
        if (codes.has(r.code)) done.delete(key(r.size, r.slot));
        else codes.set(r.code, key(r.size, r.slot));
    }
    const todo = wanted.filter((w) => !done.has(key(w.size, w.slot)));
    // Puzzles made before rays per atom were kept get them now.
    for (const w of wanted) {
        const r = done.get(key(w.size, w.slot));
        if (r && r.perAtom == null) todo.push({ ...w, code: r.code });
    }
    // Big boards first: the slowest jobs start early, so the threads end at about the same time.
    todo.sort((a, b) => b.size - a.size || a.slot - b.slot);

    const started = performance.now();
    if (!sqlOnly && todo.length > 0) {
        console.log(`Making ${todo.length} puzzles (${done.size} made before) on ${threads} threads...`);
        await run(todo, threads, booklet, (r) => {
            if (r.update) {
                const before = done.get(key(r.size, r.slot));
                done.set(key(r.size, r.slot), { ...before, perAtom: r.perAtom });
                appendFileSync(cacheFile, JSON.stringify(r) + '\n');
                return 'updated';
            }
            if (codes.has(r.code)) return false; // a duplicate: try that slot again
            codes.set(r.code, key(r.size, r.slot));
            done.set(key(r.size, r.slot), r);
            appendFileSync(cacheFile, JSON.stringify(r) + '\n');
            return true;
        }, done.size, wanted.length, started);
    }

    const made = wanted.map((w) => done.get(key(w.size, w.slot))).filter((r) => r?.perAtom != null);
    // Difficulty: per size, the quarters of its puzzles (8×8 keeps the booklet steps the live games use).
    const steps = {};
    for (const size of Object.keys(PUZZLES_PER_SIZE).map(Number)) {
        const values = made.filter((r) => r.size === size).map((r) => r.perAtom).sort((a, b) => a - b);
        steps[size] = size === 8 || values.length < 4 ? [...solver.DIFFICULTY_STEPS]
            : [1, 2, 3].map((q) => Math.floor(values[Math.floor((values.length * q) / 4)] * 1000) / 1000);
    }
    for (const r of made) {
        r.difficulty = solver.levelFor(r.perAtom, steps[r.size]);
        r.version = solver.SOLVER_VERSION;
    }
    summary(made, per ? null : wanted.length, (performance.now() - started) / 1000, steps);
    if (per) return;
    if (made.length < wanted.length && !partial) {
        console.log(`Not all puzzles are made (${made.length}/${wanted.length}): run again to finish, no SQL written.`);
        process.exitCode = 1;
        return;
    }
    const file = join(server, 'private/sql/puzzles.sql');
    writeFileSync(file, sql(made));
    console.log(`Wrote private/sql/puzzles.sql (${made.length} puzzles${made.length < wanted.length ? ', NOT ALL: for trying only' : ''}).`);
    // The solver must use the same steps, so the admin's "compute" and later puzzles agree with these.
    const differ = Object.entries(steps).filter(([size, st]) => JSON.stringify(solver.difficultySteps(Number(size))) !== JSON.stringify(st));
    if (differ.length > 0 && made.length === wanted.length) {
        console.log('DIFFICULTY_STEPS_BY_SIZE in core/solver.js differs. Put this in, then run --sql again:');
        console.log(Object.entries(steps).map(([size, st]) => `    ${size}: ${size === '8' ? 'DIFFICULTY_STEPS' : `Object.freeze([${st.join(', ')}])`},`).join('\n'));
        process.exitCode = 2;
    }
}

/** Runs the slots on `threads` workers; `accept` keeps a result (false = do that slot again with the next seed). */
function run(todo, threads, skip, accept, before, total, started) {
    return new Promise((resolve, reject) => {
        const queue = [...todo];
        let busy = 0;
        let made = before;
        let lastReport = performance.now();
        const workers = Array.from({ length: Math.min(threads, queue.length) }, () => new Worker(fileURLToPath(import.meta.url), { workerData: { skip } }));
        const next = (w) => {
            const job = queue.shift();
            if (!job) {
                w.terminate();
                if (--busy === 0) resolve();
                return;
            }
            w.job = job;
            w.postMessage(job);
        };
        for (const w of workers) {
            busy++;
            w.on('message', (r) => {
                const kept = accept(r);
                if (kept === true) made++;
                else if (kept === false) queue.unshift({ ...w.job, attempt: w.job.attempt + 1 });
                const now = performance.now();
                if (now - lastReport > 60000) {
                    lastReport = now;
                    const minutes = ((now - started) / 60000).toFixed(1);
                    console.log(`  ${made}/${total} made, ${minutes} min, now ${w.job.size}×${w.job.size}`);
                }
                next(w);
            });
            w.on('error', reject);
            next(w);
        }
    });
}

function summary(made, total, seconds, steps) {
    const bySize = new Map();
    for (const r of made) {
        if (!bySize.has(r.size)) bySize.set(r.size, []);
        bySize.get(r.size).push(r);
    }
    console.log(`${made.length}${total ? `/${total}` : ''} puzzles, ${seconds.toFixed(0)} s this run.`);
    console.log('size  count  atoms   M      norm    difficulty 1/2/3/4   tries  cpu s (mean, max)  steps (rays per atom)');
    for (const size of [...bySize.keys()].sort((a, b) => a - b)) {
        const list = bySize.get(size);
        const range = (f) => `${Math.min(...list.map(f))}-${Math.max(...list.map(f))}`;
        const levels = [1, 2, 3, 4].map((d) => list.filter((r) => r.difficulty === d).length).join('/');
        const mean = (f) => list.reduce((s, r) => s + f(r), 0) / list.length;
        console.log(`${String(size).padStart(4)}  ${String(list.length).padStart(5)}  ${range((r) => r.atoms).padEnd(6)}  ${range((r) => r.normRays).padEnd(5)}  `
            + `${range((r) => r.norm).padEnd(6)}  ${levels.padEnd(20)}  ${mean((r) => r.tries).toFixed(1).padStart(5)}  `
            + `${`${(mean((r) => r.ms) / 1000).toFixed(1)}, ${(Math.max(...list.map((r) => r.ms)) / 1000).toFixed(0)}`.padEnd(17)}  ${steps[size].join(' / ')}`);
    }
}

/**
 * The SQL: per size, easy to hard (difficulty, norm, atoms, code), named "Puzzle 8×8 #1" and so on. A code that is
 * already a game keeps its row (a puzzle row only gets its name back if it was renamed). The API sorts puzzles by
 * the length of the name, then the name, which is this order.
 */
function sql(made) {
    const rows = [];
    for (const size of Object.keys(PUZZLES_PER_SIZE).map(Number)) {
        const list = made.filter((r) => r.size === size)
            .sort((a, b) => a.difficulty - b.difficulty || a.norm - b.norm || a.atoms - b.atoms || (a.code < b.code ? -1 : 1));
        list.forEach((r, i) => rows.push(`    ('${r.code}', 'Puzzle ${size}×${size} #${i + 1}', 'Puzzle', ${size}, ${r.atoms}, `
            + `${r.norm}, ${r.normRays}, ${r.difficulty}, 1, 'computed', ${r.version}, @now, @now, @now)`));
    }
    const chunks = [];
    for (let i = 0; i < rows.length; i += 250) chunks.push(rows.slice(i, i + 250));
    const insert = (chunk) => `INSERT INTO games (code, name, type, size, atoms, norm, norm_rays, difficulty, fair, norm_source, norm_version, norm_at, created_at, updated_at) VALUES
${chunk.join(',\n')}
ON DUPLICATE KEY UPDATE name = IF(type = 'Puzzle', VALUES(name), name);
`;
    return `-- BlackBox: ${rows.length} premade puzzles (docs/plan-web-game.md, phase 5). Made by server/dev/make-puzzles.mjs; do not edit.
-- Every puzzle is fair (only one layout gives all its rays) and has a computed norm. Board sizes other than 8×8 are
-- web only. Safe to run more than once. Import: admin, Games → Norms → Import puzzles (or phpMyAdmin). Needs migration 4.

SET NAMES utf8mb4;
SET @now = UTC_TIMESTAMP(3);

${chunks.map(insert).join('\n')}`;
}
