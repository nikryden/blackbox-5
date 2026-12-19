// Tests for the web game's core (server/public/assets/js/core) against the same fixtures as the PHP server,
// made by the C# app (server/dev/make-fixtures.cs), so all three agree on codes, rays and scores.
//   node server/dev/test-js.mjs        (or: docker run --rm -v "$PWD/server:/srv" node:22-alpine node /srv/dev/test-js.mjs)
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const server = join(dirname(fileURLToPath(import.meta.url)), '..');
const core = (name) => import(join(server, 'public/assets/js/core', name));
const { Layout } = await core('layout.js');
const { trace } = await core('raytracer.js');
const { GameSession, GameOutcome, traceAll } = await core('session.js');
const { cellName, parseCell, portFromOutside, outside, edgeCell } = await core('board.js');
const guide = await core('guide.js');
const libraryModule = await import(join(server, 'public/assets/js/library.js'));
const { Library } = libraryModule;
const fixtures = JSON.parse(readFileSync(join(server, 'private/tests/fixtures.json'), 'utf8'));

let passed = 0;
let failed = 0;
function test(name, body) {
    try {
        body();
        passed++;
        console.log(`  ok    ${name}`);
    } catch (e) {
        failed++;
        console.log(`  FAIL  ${name}\n        ${e.message}`);
    }
}
function same(expected, actual, what = '') {
    const a = JSON.stringify(actual);
    const e = JSON.stringify(expected);
    if (a !== e) throw new Error(`${what ? what + ': ' : ''}expected ${e}, got ${a}`);
}
function check(condition, what) {
    if (!condition) throw new Error(what);
}

console.log('Web game core (JavaScript)');

test('game codes decode to the same atoms as the C# app (300 layouts)', () => {
    for (const f of fixtures.layouts) {
        const layout = Layout.parse(f.code);
        same(f.atoms, layout.atoms.map(cellName), f.code);
        same(f.code, layout.code, 'round trip');
        same(f.code, Layout.from(f.atoms.map(parseCell)).code, 'encode');
    }
});

test('codes are read leniently and invalid codes rejected', () => {
    const code = fixtures.layouts[0].code;
    check(Layout.tryParse(Layout.formatCode(code).toLowerCase()) !== null, 'lower case with dashes');
    check(Layout.tryParse(code.replaceAll('0', 'O').replaceAll('1', 'I')) !== null, 'O and I');
    same(null, Layout.tryParse('NOTACODE'));
    same(null, Layout.tryParse(''));
    same(null, Layout.tryParse('ZZZZZZZZZZZZZ'), 'first char carries 4 bits only');
    same(null, Layout.tryParse(Layout.empty.code), 'no atoms');
});

test('ports and edges', () => {
    for (let p = 1; p <= 32; p++) same(p, portFromOutside(outside(p)), `port ${p}`);
    same('A1', cellName(edgeCell(1)));
    same('H8', cellName(edgeCell(16)));
});

test('ray tracing matches the C# app (300 layouts x 32 ports)', () => {
    for (const f of fixtures.layouts) {
        const layout = Layout.parse(f.code);
        for (const r of f.rays) {
            const ray = trace(layout, r.port);
            same(r.outcome, ray.outcome, `${f.code} port ${r.port}`);
            same(r.exit, ray.exit, `${f.code} port ${r.port} exit`);
        }
    }
});

test('scores match the C# app (300 plays)', () => {
    for (const p of fixtures.plays) {
        let clock = 0;
        const session = new GameSession(Layout.parse(p.code), null, () => clock);
        const place = (names) => {
            for (const g of session.guessNames()) session.toggleGuess(parseCell(g));
            for (const g of names) session.toggleGuess(parseCell(g));
        };
        for (const port of p.rays) session.fire(port);
        for (const c of p.checks) {
            place(c);
            const wrong = session.check();
            same(null, wrong.result, `${p.code} wrong check goes on`);
            check(wrong.wrongCount > 0 && wrong.penalty === 5 * wrong.wrongCount, `${p.code} wrong check costs 5 per atom`);
        }
        same(JSON.stringify(p.checks), JSON.stringify(session.wrongCheckNames()), `${p.code} checks`);
        place(p.guesses);
        clock = 60000;
        const result = p.outcome === 'Solved' ? session.check().result : session.giveUp();
        same(p.outcome, result.outcome, p.code);
        same(p.score, result.score, `${p.code} score`);
    }
});

test('timed games time out; guesses are limited to the atom count', () => {
    let clock = 0;
    const s = new GameSession(Layout.parse(fixtures.layouts[0].code), 1000, () => clock);
    check(s.toggleGuess(parseCell('A1')), 'first guess');
    check(s.toggleGuess(parseCell('B1')), 'second guess');
    check(!s.toggleGuess(parseCell('C1')), 'no more guesses than atoms');
    clock = 1000;
    same(null, s.fire(1), 'no rays after time ran out');
    same(GameOutcome.TimedOut, s.result.outcome);
    same(1000, s.result.durationMs);
});

test('editor preview numbers detours in port order', () => {
    const markers = traceAll(Layout.parse(fixtures.layouts[0].code));
    same(32, markers.size);
    same(1, markers.get(1).detourNumber);
});

test('library: random games, names, players and the leaderboard', () => {
    const lib = new Library(null);
    lib.load();
    const layout = Layout.parse(fixtures.layouts[1].code);
    const game = lib.getOrAddRandom(layout);
    same('Random #1', game.name);
    same(game, lib.getOrAddRandom(layout), 'same layout, same game');
    same('Random #2', lib.getOrAddRandom(Layout.parse(fixtures.layouts[2].code)).name);
    check(lib.validateName('random #1') !== null, 'names are unique ignoring case');
    lib.recordPlay(game, { playedAt: '2026-01-01T10:00:00Z', player: 'Ada', outcome: 'Solved', score: 9, durationMs: 50000, timeLimitMs: null, raysFired: 4 });
    lib.recordPlay(game, { playedAt: '2026-01-02T10:00:00Z', player: 'Bob', outcome: 'Solved', score: 7, durationMs: 90000, timeLimitMs: null, raysFired: 3 });
    same(['Bob', 'Ada'], lib.topPlays(game, 'Points').map((p) => p.player));
    same(['Ada', 'Bob'], lib.topPlays(game, 'Time').map((p) => p.player));
    same('Bob', lib.standings()[0].player);
    lib.addPlayer('Cleo');
    same('Cleo', lib.currentPlayer);
    check(lib.validatePlayerName('cleo') !== null, 'unique players');
});

test('library: merging an online download keeps own plays once', () => {
    const lib = new Library(null);
    lib.load();
    const code = fixtures.layouts[3].code;
    const game = lib.getOrAddRandom(Layout.parse(code));
    const own = lib.recordPlay(game, { playedAt: '2026-01-01T10:00:00Z', player: 'Ada', outcome: 'Solved', score: 9, durationMs: 50000, timeLimitMs: null, raysFired: 4 });
    const result = lib.mergeOnline([
        { code, name: 'Server name', createdAt: '2026-01-01T00:00:00Z', createdBy: { name: 'Ada' }, scores: [
            { id: 1, scoreId: own.scoreId, playerName: 'Ada', outcome: 'Solved', score: 9, gameTimeMs: 50000, timeLimitSeconds: null, raysFired: 4, addedAt: '2026-01-01T10:00:01Z' },
            { id: 2, scoreId: 'x', playerName: 'Zed', outcome: 'Failed', score: 20, gameTimeMs: 10000, timeLimitSeconds: 60, raysFired: 5, addedAt: '2026-01-01T11:00:00Z' },
        ] },
        { code: fixtures.layouts[4].code, name: 'Other', createdAt: '2026-01-01T00:00:00Z', createdBy: null, scores: [] },
    ]);
    same(1, result.gamesAdded);
    same(1, result.playsAdded, 'own play recognised');
    same(2, game.plays.length);
    check(game.onServer, 'on server');
});

// Same cases as GameLibraryTests.Next_game_... and Random_game_... in the C# tests.
function playableSetup() {
    const lib = new Library(null);
    lib.load();
    const layout = (i) => Layout.parse(fixtures.layouts[10 + i].code);
    const d = lib.import(layout(3), 'd');
    const a = lib.addCreated('a', layout(0));
    const c = lib.import(layout(2), 'c');
    const b = lib.addCreated('b', layout(1));
    const random = lib.getOrAddRandom(layout(4));
    [a, b, c, d].forEach((g, i) => { g.createdAt = `2026-01-0${i + 1}T00:00:00Z`; });
    random.createdAt = '2026-01-01T00:00:00Z';
    c.origin = 'Online';
    return { lib, a, b, c, d, random };
}
const playBy = (player, solved) => ({ playedAt: '2026-01-05T10:00:00Z', player, outcome: solved ? 'Solved' : 'GaveUp', score: 9, durationMs: 60000, timeLimitMs: null, raysFired: 4 });

test('library: playable games leave out random games and are oldest first', () => {
    const { lib, a, b, c, d } = playableSetup();
    same(['a', 'b', 'c', 'd'], lib.playableGames().map((g) => g.name));
    check(lib.playableGames()[0] === a && lib.playableGames()[3] === d && b && c, 'same objects');
});

test('library: next game is the next one not played, then the next one not solved', () => {
    const { lib, a, b, c, d, random } = playableSetup();
    check(lib.nextToPlay(null, 'Ada') === a, 'from nothing');
    check(lib.nextToPlay(random, 'Ada') === a, 'after a random game');
    check(lib.nextToPlay(b, 'Ada') === c, 'after b');
    check(lib.nextToPlay(d, 'Ada') === a, 'goes round');
    lib.recordPlay(c, playBy('Ada', true));
    lib.recordPlay(d, playBy('Bob', true));
    check(lib.nextToPlay(b, 'ada') === d, 'skips played, ignores other players');
    lib.recordPlay(a, playBy('Ada', false));
    lib.recordPlay(b, playBy('Ada', false));
    lib.recordPlay(d, playBy('Ada', true));
    check(lib.nextToPlay(d, 'Ada') === a, 'not solved after d');
    check(lib.nextToPlay(a, 'Ada') === b, 'not solved after a');
    check(lib.nextToPlay(b, 'Ada') === a, 'not solved after b');
    lib.recordPlay(a, playBy('Ada', true));
    same(null, lib.nextToPlay(b, 'Ada'), 'only the current game is left');
    check(lib.nextToPlay(null, 'Ada') === b, 'b from nothing');
});

test('library: random game is one not played, then one not solved', () => {
    const { lib, a, b, c, d } = playableSetup();
    lib.recordPlay(a, playBy('Ada', true));
    lib.recordPlay(b, playBy('Ada', false));
    for (let i = 0; i < 20; i++) {
        const g = lib.randomToPlay('Ada');
        check(g === c || g === d, 'c or d');
    }
    check(lib.randomToPlay('Ada', Math.random, c) === d, 'except c');
    lib.recordPlay(c, playBy('Ada', true));
    lib.recordPlay(d, playBy('Ada', true));
    check(lib.randomToPlay('Ada') === b, 'only b is not solved');
    same(null, lib.randomToPlay('Ada', Math.random, b));
});

test('guide: every ray step shows the outcome it explains', () => {
    const { GUIDE_STEPS, GuideStepKind } = guide;
    for (const step of GUIDE_STEPS.filter((s) => s.kind === GuideStepKind.Ray)) {
        const ray = trace(step.layout, step.targetPort);
        same(step.expected, ray.outcome, step.title);
        check(step.text.includes(`port ${step.targetPort}`), `${step.title}: text names the port`);
        if (ray.exit && ray.exit !== step.targetPort) check(step.done.includes(`port ${ray.exit}`), `${step.title}: names the exit`);
    }
    same(GuideStepKind.Finish, GUIDE_STEPS.at(-1).kind);
});

// ----- board sizes (web only): geometry, sized codes, rays -----
const { geometry, MIN_SIZE, MAX_SIZE } = await core('board.js');
const { maxAtoms, randomAtomRange, randomAtomChoices, clampRandomAtoms } = await core('layout.js');
const sizes = Array.from({ length: MAX_SIZE - MIN_SIZE + 1 }, (_, i) => MIN_SIZE + i);
const sizedFixtures = JSON.parse(readFileSync(join(server, 'private/tests/fixtures-sizes.json'), 'utf8'));
const rayText = (ray) => (ray.outcome === 'Hit' ? 'H' : ray.outcome === 'Reflection' ? 'R' : `D${ray.exit}`);

test('sizes: ports go round every board and come back to themselves', () => {
    for (const n of sizes) {
        const g = geometry(n);
        same(4 * n, g.allPorts().length, `${n}: ports`);
        for (const p of g.allPorts()) {
            same(p, g.portFromOutside(g.outside(p)), `${n}: port ${p}`);
            check(g.contains(g.edgeCell(p)), `${n}: edge cell of ${p}`);
        }
        same([0, 0], [g.edgeCell(1).col, g.edgeCell(1).row], `${n}: port 1 is top-left, going down`);
        const corner = g.cellName({ col: n - 1, row: n - 1 });
        same({ col: n - 1, row: n - 1 }, g.parseCell(corner), `${n}: ${corner}`);
        same(null, g.parseCell(`${String.fromCharCode(65 + n)}1`), `${n}: column past the board`);
        same(null, g.parseCell(`A${n + 1}`), `${n}: row past the board`);
    }
    same({ col: 7, row: 7 }, parseCell('H8'));
    same(null, parseCell('A08'));
});

test('sizes: on an empty board every ray goes straight across', () => {
    for (const n of sizes) {
        const g = geometry(n);
        const empty = Layout.emptyOf(n);
        for (let p = 1; p <= n; p++) same(`D${3 * n + 1 - p}`, rayText(trace(empty, p)), `${n}: left port ${p}`);
        for (let p = n + 1; p <= 2 * n; p++) same(`D${5 * n + 1 - p}`, rayText(trace(empty, p)), `${n}: bottom port ${p}`);
        same(n, trace(empty, 1).path.length, `${n}: path length`);
        check(g.allPorts().every((p) => trace(empty, p).outcome === 'Detour'), `${n}: all detours`);
    }
});

test('sizes: a detour from a to b runs back from b to a', () => {
    for (const f of sizedFixtures.layouts) {
        const layout = Layout.parse(f.code);
        for (const p of layout.geometry.allPorts()) {
            const ray = trace(layout, p);
            if (ray.outcome === 'Detour') same(p, trace(layout, ray.exit).exit, `${f.size}: ${p} -> ${ray.exit}`);
        }
    }
});

test('sizes: codes and rays match fixtures-sizes.json (PHP checks the same file)', () => {
    check(sizedFixtures.layouts.length >= 30, 'enough sized fixtures');
    for (const f of sizedFixtures.layouts) {
        const g = geometry(f.size);
        const layout = Layout.from(f.atoms.map(g.parseCell), f.size);
        same(f.code, layout.code, `${f.size}: code of ${f.atoms.join(' ')}`);
        check(Layout.parse(f.code).equals(layout), `${f.code} parses back`);
        same(f.rays, g.allPorts().map((p) => rayText(trace(layout, p))).join(' '), `${f.code}: rays`);
    }
});

test('sizes: codes round-trip, are 14+ characters and reject typos', () => {
    for (const n of sizes.filter((s) => s !== 8)) {
        const g = geometry(n);
        const all = [...g.allCells()];
        for (let k = 1; k <= maxAtoms(n); k++) {
            for (const layout of [Layout.random(k, n), Layout.from(all.slice(0, k), n), Layout.from(all.slice(-k), n)]) {
                const code = layout.code;
                check(code.length >= 14, `${n}/${k}: ${code} is long enough`);
                same(n, Layout.sizeOfCode(code), `${code}: size`);
                check(Layout.parse(code).equals(layout), `${code} round-trips`);
                check(Layout.parse(layout.displayCode.toLowerCase()).equals(layout), `${layout.displayCode} parses`);
                for (const i of [0, 1, 5, code.length - 1]) {
                    const wrong = code.slice(0, i) + (code[i] === 'X' ? 'Y' : 'X') + code.slice(i + 1);
                    const parsed = Layout.tryParse(wrong);
                    check(parsed === null || !parsed.equals(layout), `${code}: typo at ${i} is caught`);
                }
            }
        }
        check(Layout.tryParse(Layout.random(1, n).code.slice(0, -1)) === null, `${n}: a short code is rejected`);
    }
    same(13, Layout.random(5).code.length, '8×8 codes stay 13 characters');
    same(8, Layout.sizeOfCode(Layout.random(5).code));
    check(Layout.random(5).isClassic && !Layout.random(5, 10).isClassic, 'isClassic');
    same([3, 8], randomAtomRange(8));
    same(12, maxAtoms(8));
});

test('sizes: a 12×12 game scores and names cells like A12', () => {
    const g = geometry(12);
    const layout = Layout.from(['B2', 'K11', 'L12'].map(g.parseCell), 12);
    let clock = 0;
    const session = new GameSession(layout, null, () => clock);
    check(session.fire(48) !== null, 'port 48 fires');
    check(!session.canFire(49) && session.fire(49) === null, 'port 49 does not exist');
    for (const name of ['B2', 'K11', 'A12']) session.toggleGuess(g.parseCell(name));
    const check1 = session.check();
    same(1, check1.wrongCount);
    same(['A12', 'B2', 'K11'], session.guessNames().sort());
    session.toggleGuess(g.parseCell('A12'));
    session.toggleGuess(g.parseCell('L12'));
    same(GameOutcome.Solved, session.check().result.outcome);
    same(1 + 5, session.result.score);
    same(48, traceAll(layout).size > 0 ? Math.max(...traceAll(layout).keys()) : 0, 'traceAll covers all 48 ports');
});

test('sizes: random-game atom choices follow the board, and keep a choice in range', () => {
    same([3, 4, 5, 6, 7, 8], randomAtomChoices(8), 'the classic choices are unchanged');
    same([2, 3, 4, 5], randomAtomChoices(6));
    same(13, randomAtomChoices(15).length);
    same(4, clampRandomAtoms(4, 8));
    same(5, clampRandomAtoms(8, 6), 'too many for 6×6');
    same(6, clampRandomAtoms(3, 15), 'too few for 15×15');
    same(3, clampRandomAtoms(undefined, 8));
    for (let n = 6; n <= 15; n++) check(randomAtomChoices(n).every((k) => k >= 1 && k <= maxAtoms(n)), `${n}: within maxAtoms`);
});

test('library: board size of a game, and the random-game board setting', () => {
    const { boardSize } = libraryModule;
    same(8, boardSize({ code: Layout.random(4).code }));
    same(11, boardSize({ code: Layout.random(4, 11).code }));
    const lib = new Library(null).load();
    same(8, lib.settings.randomBoardSize, 'default 8×8');
});

// ----- looks (web only): detour themes, atom styles, tips -----
const looks = await import(join(server, 'public/assets/js/looks.js'));
const DETOUR_COLOR_COUNT = 10; // DETOUR_COLORS in board-view.js

test('looks: every detour theme tells 30 detours apart (symbol + colour)', () => {
    for (const [id, theme] of Object.entries(looks.DETOUR_THEMES)) {
        const seen = new Set();
        for (let n = 1; n <= 30; n++) {
            const s = looks.detourSymbol(id, n);
            check(s.value !== '' && s.name !== '', `${id} ${n}: empty symbol`);
            seen.add(`${s.value}|${(n - 1) % DETOUR_COLOR_COUNT}`);
        }
        same(30, seen.size, `${id}: distinct markers`);
        if (theme.kind === 'text') same(theme.symbols.length, new Set(theme.symbols.map(([v]) => v)).size, `${id}: no repeated symbols`);
    }
    same({ kind: 'number', value: '7', name: '7' }, looks.detourSymbol('numbers', 7));
    same('7', looks.detourSymbol('no-such-theme', 7).value, 'unknown theme falls back to numbers');
});

test('looks: tips go round, defaults exist', () => {
    same(0, looks.nextTipIndex(-1));
    same(0, looks.nextTipIndex(looks.TIPS.length - 1));
    same(1, looks.nextTipIndex(0));
    check(looks.DEFAULT_ATOM_STYLE in looks.ATOM_STYLES, 'default atom style');
    check(looks.DEFAULT_DETOUR_THEME in looks.DETOUR_THEMES, 'default detour theme');
});

// ----- solver (web only): fairness, M and the norm -----

const solver = await core('solver.js');
const rnd = solver.seededRandom(20261218);
const pick = (list) => list[Math.floor(rnd() * list.length)];

test('solver: counts the same layouts as trying every one (6×6, 3 atoms)', () => {
    const g = geometry(6);
    const all = [];
    for (let a = 0; a < 36; a++) for (let b = a + 1; b < 36; b++) for (let c = b + 1; c < 36; c++) all.push([a, b, c]);
    const layouts = all.map((cells) => Layout.from(cells.map(g.cellFromIndex), 6));
    const rays = layouts.map((l) => g.allPorts().map((port) => solver.clueOf(trace(l, port)).exit));
    for (let round = 0; round < 40; round++) {
        const truth = Math.floor(rnd() * layouts.length);
        const ports = g.allPorts().filter(() => rnd() < 0.2 + (round % 4) * 0.1);
        const clues = ports.map((port) => ({ entry: port, exit: rays[truth][port - 1] }));
        const fits = (i) => clues.every((c) => rays[i][c.entry - 1] === c.exit);
        const expected = layouts.filter((_, i) => fits(i)).length;
        same({ count: Math.min(expected, 50), complete: true }, (({ count, complete }) => ({ count, complete }))(
            solver.countSolutions(6, 3, clues, { limit: 50 })), `round ${round}, ${clues.length} clues`);
        // With `differ`: only layouts whose ray from that port ends elsewhere.
        const port = pick(g.allPorts());
        const differ = { entry: port, exit: rays[truth][port - 1] };
        const others = layouts.filter((_, i) => fits(i) && rays[i][port - 1] !== differ.exit).length;
        same(Math.min(others, 50), solver.countSolutions(6, 3, clues, { limit: 50, differ }).count, `round ${round} differ`);
    }
});

test('solver: shots are the distinct rays, a detour once', () => {
    const layout = Layout.parse('6RBAYD72Q2NBT'); // booklet game 1
    const shots = solver.shotsOf(layout);
    const detours = shots.filter((s) => s.exit > 0 && s.exit !== s.entry).length;
    same(32, shots.length + detours, 'every port once');
    same(1, solver.countSolutions(8, 4, shots).count, 'all shots leave one layout');
});

test('solver: booklet game 80 is not fair (C1 and C8 give the same rays)', () => {
    const layout = Layout.parse('0MHKRFS5RJNWB');
    const twin = Layout.from(['F1', 'F5', 'A8', 'C8', 'E8'].map(parseCell));
    same(JSON.stringify(solver.shotsOf(layout)), JSON.stringify(solver.shotsOf(twin)), 'same rays');
    same(false, solver.isFair(layout));
    same({ fair: false, normRays: null, norm: null, difficulty: null, version: solver.SOLVER_VERSION }, solver.computeNorm(layout));
});

test('solver: M rays settle the layout, and none of them can be left out', () => {
    for (const [code, size] of [['6RBAYD72Q2NBT', 8], ['1K4KX8643CJFQ', 8], [Layout.from([[1, 1], [4, 2], [2, 5]].map(([c, r]) => ({ col: c, row: r })), 6).code, 6]]) {
        const layout = Layout.parse(code);
        const result = solver.minimalRays(layout, { orders: 5 });
        same(true, result.fair, `${code} fair`);
        same(result.rays, result.shots.length);
        check(result.rays < result.allShots && result.average >= result.rays, `${code}: M ${result.rays}, average ${result.average}`);
        same(true, solver.isUnique(size, layout.count, result.shots), `${code}: M shots settle it`);
        for (const shot of result.shots) {
            same(false, solver.isUnique(size, layout.count, result.shots.filter((s) => s !== shot)), `${code}: without ${shot.entry}`);
        }
    }
});

test('solver: the norm is ceil(M × slack), the same every time, difficulty 1-4', () => {
    const code = 'CN5WJAKGWM46G'; // booklet game 9
    const a = solver.computeNormOfCode(code);
    const b = solver.computeNormOfCode(code);
    same(a, b, 'seeded by the code');
    same(true, a.fair);
    same(Math.ceil(a.normRays * solver.NORM_SLACK - 1e-9), a.norm);
    check(a.difficulty >= 1 && a.difficulty <= 4, `difficulty ${a.difficulty}`);
    same(solver.SOLVER_VERSION, a.version);
    same(1, solver.difficultyFor(1, 1));
    same(4, solver.difficultyFor(10, 1));
    same([1, 2, 3, 4], [1.0, 1.3, 1.4, 1.6].map((v) => solver.difficultyFor(v * 4, 4)), 'steps');
    same(solver.DIFFICULTY_STEPS, solver.difficultySteps(8), '8×8: the booklet steps');
    for (let n = 6; n <= 15; n++) {
        const st = solver.difficultySteps(n);
        check(st.length === 3 && st[0] <= st[1] && st[1] <= st[2], `${n}×${n} steps rise`);
        same([1, 2, 3, 4], [st[0] - 0.01, st[0], st[1], st[2]].map((v) => solver.difficultyFor(v, 1, n)), `${n}×${n} levels`);
    }
});

test('solver: other board sizes (10×10, 4 atoms)', () => {
    const g = geometry(10);
    const layout = Layout.from(['B2', 'H3', 'D7', 'J9'].map(g.parseCell), 10);
    const result = solver.computeNorm(layout, { orders: 3 });
    same(true, result.fair);
    check(result.normRays >= 2 && result.normRays < solver.shotsOf(layout).length, `M ${result.normRays}`);
});

const stars = await core('stars.js');
const { PuzzleService, numberOf } = await import(join(server, 'public/assets/js/puzzles.js'));

test('stars: ★ solved, ★★ at or under the norm, ★★★ at min(norm − 3, 75%)', () => {
    same([9, 9, 5, 15, 1], [12, 13, 8, 20, 4].map(stars.threeStarScore));
    same([0, 1, 1, 2, 2, 3, 3], [null, 99, 13, 12, 10, 9, 0].map((score) => stars.starsFor(score, 12)));
    same(1, stars.starsFor(5, null), 'no norm: solved is one star');
    same('★★☆', stars.starText(2));
    same([12, 12, 9, null, null], [0, 1, 2, 3].map((n) => stars.nextStarScore(n, 12)).concat(stars.nextStarScore(1, null)));
});

test('library: puzzles keep their norm, become puzzles when downloaded, and are not uploaded as games', () => {
    const lib = new Library(null);
    lib.load();
    const code = fixtures.layouts[20].code;
    const game = lib.addPuzzle({ code, name: 'Puzzle 8×8 #7', norm: 12, difficulty: 2 });
    same(['Puzzle', 'Puzzle 8×8 #7', 12, 2, true], [game.origin, game.name, game.norm, game.difficulty, game.onServer]);
    same(game, lib.addPuzzle({ code, name: 'Puzzle 8×8 #7', norm: 13, difficulty: 3 }), 'the same game again');
    same(13, game.norm, 'norm follows the server');
    const own = lib.addCreated('Mine', Layout.parse(fixtures.layouts[21].code));
    lib.addPuzzle({ code: own.code, name: 'Puzzle 8×8 #8', norm: 10, difficulty: 1 });
    same(['Created', 'Mine', 10], [own.origin, own.name, own.norm], 'own game keeps its origin and name');
    lib.mergeOnline([{ code: fixtures.layouts[22].code, name: 'Puzzle 6×6 #1', type: 'Puzzle', norm: 9, difficulty: 4, createdAt: '2026-01-01T00:00:00Z', scores: [] }], false);
    const downloaded = lib.findByLayout(Layout.parse(fixtures.layouts[22].code));
    same(['Puzzle', 9, 4], [downloaded.origin, downloaded.norm, downloaded.difficulty]);
    lib.changeLayout(own, Layout.parse(fixtures.layouts[23].code));
    same(null, own.norm, 'new atoms: no norm');
    // Saved and loaded again (localStorage), the norm stays.
    const copy = JSON.parse(JSON.stringify({ settings: lib.settings, games: lib.games }));
    globalThis.localStorage = { getItem: () => JSON.stringify(copy), setItem() {} };
    const again = new Library('test').load();
    delete globalThis.localStorage;
    same([13, 3], [again.find(game.id).norm, again.find(game.id).difficulty]);
    same(8, again.settings.puzzleSize, 'puzzle board setting');
});

async function testAsync(name, body) {
    try {
        await body();
        passed++;
        console.log(`  ok    ${name}`);
    } catch (e) {
        failed++;
        console.log(`  FAIL  ${name}\n        ${e.message}`);
    }
}

await testAsync('puzzles: stars from the server and this browser, next puzzle goes round', async () => {
    const codes = [30, 31, 32, 33].map((i) => fixtures.layouts[i].code);
    const items = codes.map((code, i) => ({ code, name: `Puzzle 8×8 #${i + 1}`, atoms: 4, norm: 12, difficulty: 1, solvers: 0, best: null }));
    items[1].best = 12; // solved at the norm in another browser
    let calls = 0;
    const api = { puzzles: async (size) => { calls++; return { sizes: [{ size: 8, puzzles: 4 }], size, items }; } };
    const lib = new Library(null);
    lib.load();
    const service = new PuzzleService(api, lib);
    same(null, service.cached(8));
    let list = await service.list(8);
    same([1, 2, 3, 4], list.map((p) => p.number));
    same([0, 2, 0, 0], list.map((p) => p.stars));
    const game = service.gameOf(list[0]);
    lib.recordPlay(game, { playedAt: '2026-01-05T10:00:00Z', player: lib.currentPlayer, outcome: 'Solved', score: 8, durationMs: 60000, timeLimitMs: null, raysFired: 8 });
    const second = service.gameOf(list[1]);
    lib.recordPlay(second, { playedAt: '2026-01-05T10:00:00Z', player: lib.currentPlayer, outcome: 'Solved', score: 14, durationMs: 60000, timeLimitMs: null, raysFired: 14 });
    list = service.cached(8);
    same([3, 2, 0, 0], list.map((p) => p.stars), 'local solve counts; the better of the two bests');
    same(12, list[1].best);
    same(codes[2], (await service.next(8, codes[0])).code, 'next not solved');
    same(codes[2], (await service.next(8, codes[3])).code, 'goes round');
    same(1, calls, 'list loaded once');
    same(null, numberOf('Game 1'));
});

console.log(`\n${passed} passed, ${failed} failed`);
process.exit(failed === 0 ? 0 : 1);
