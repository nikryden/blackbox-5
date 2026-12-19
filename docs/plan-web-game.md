# Plan: a more interesting web game

Web game only (`server/`). The desktop app is **not** changed now; it must keep working against the same server.
Every feature here is marked *web only* in [feature-parity.md](feature-parity.md), with a note on what the app
would need to get it later (see "Bringing it to the app" at the end).

Status: ☐ not started · ◐ in progress · ☑ done. Update the status and the hand-off notes at the end of each phase.

## Decisions taken

- Board sizes 6×6 to 15×15 on the web. 8×8 codes stay exactly as they are (13 characters, the app reads them);
  other sizes get a new, longer code that the app's `Layout.TryParse` rejects, so the app skips those games.
- Atoms per size: 6×6 2–5 · 8×8 3–8 · 10×10 4–10 · 12×12 5–14 · 15×15 6–18 (sizes in between: interpolate).
- 5000 premade puzzles: about 40% 8×8, 60% other sizes. Type `Puzzle`; not sent to the app (`/sync`), not in
  "Latest games".
- Norm (the score to beat) = `ceil(M × slack)`, where M is the fewest rays that settle the layout (greedy removal
  over ~20 random orders) and `slack` is calibrated on the 80 booklet games. Only *fair* layouts (one layout fits all
  clues) get a norm. A published norm never changes on its own.
- Norm columns on `games`: `norm`, `norm_rays`, `difficulty` (1–4), `fair`, `norm_source`
  (`booklet`/`computed`/`manual`), `norm_version`, `norm_at`. Booklet norms are copied from the names by the
  migration and never overwritten. The admin can compute missing norms (in the browser, Web Worker, batches of 20,
  same JS solver as the generator), recompute one game or set one by hand; all in the audit log.
- Stars per solve (puzzles, and any game with a norm): ★ solved · ★★ at or under the norm · ★★★ at
  `min(norm − 3, 75% of norm)` or better (the rush thresholds).
- Difficulty steps per board size (solver version 2): 8×8 keeps the booklet steps, every other size gets the
  quarters of its own puzzles (bigger boards need more rays per atom, so one set of steps made them all hard).
- Guests play puzzles too (stars kept in the browser); the leaderboards and rewards need an account.
- Puzzle atoms on the biggest boards are kept low so the generator finishes (the solver needs minutes for 15×15
  with 12 atoms): 13×13 5–10 · 14×14 6–10 · 15×15 6–10. Other sizes use the random-game ranges.
- Board sizes, solver and admin norms are live (deployed 2026-12-18). The pull request for `home-and-rewards` waits
  until after phase 5.
- Rush: start 3:00 on 6×6 with 2 atoms, harder each solve. Solve at or under the norm: +30 s; at
  `min(norm − 3, 75% of norm)` or better: +45 s. Skip: −20 s. A wrong check costs points, not time. Rush games come
  from the puzzle pool (fair, with a norm, picked by the server).
- Discovery: a signed-in player who **solves** a random game that is not online, at or under its norm and fair,
  adds it to the game list ("Discovered by …") and earns Discoverer badges.

## Phases (in this order)

| # | Phase | Size | Status |
|---|---|---|---|
| 1 | Quick wins: hint toast, detour symbol themes, atom styles, mark empty cells | S | ☑ |
| 2 | Size foundation: `Geometry(n)` in JS + PHP, new code format, migration 004 (sizes **and** norm columns), fixtures per size, app callers filtered | L | ☑ |
| 3 | Sizes in the UI: random game, editor, library, leaderboards, size badges | M | ☑ |
| 4 | Solver: uniqueness check + M + norm (JS, `core/solver.js`); calibrate slack on the booklet; admin "compute missing norms" | L | ☑ |
| 5 | 5000 puzzles: `dev/make-puzzles.mjs` → `private/sql/puzzles.sql`; Puzzles page; stars per solve | M | ☑ |
| 6 | Discovery reward | M | ☐ |
| 7 | Rush mode (`rush_runs`, `rush_games`, API, view, leaderboards, badges) | L | ☐ |
| 8 | Extras: daily puzzle, paid hints, replay after the game, share card | M each | ☐ |

Why this order: 1 needs no database and is visible at once. 2 is the base for 3–7. The solver (4) comes before the
puzzles (5), discovery (6) and rush (7), which all need fair layouts and norms.

### Phase details

**1. Quick wins** — files: `js/looks.js` (new: tips, detour themes, atom styles; no DOM, tested in node),
`js/board-view.js`, `js/views/game.js`, `js/views/settings.js`, `js/ui.js` (toast with buttons), `js/library.js`
(settings defaults), `js/app.js` (apply looks), `assets/app.css`.
- Tip toast when a game starts (next tip each time; "Next tip", "Don't show tips"); setting "Show tips".
- Detour markers: Numbers, Shapes, Animals, Fruit, Space, Letters; at least 30 symbols each (15×15 can have 30
  detours). The colour still pairs the two ends.
- Atom style: Classic, Sapphire, Amethyst, Ruby, Pearl, Graphite, Neon, Rainbow (a colour per cell). The reveal
  colours (green right, amber missed) stay, so no green or amber styles.
- Mark empty cells: right-click a cell, or the "Mark empty" switch (phones). Marks are notes only: not scored,
  not sent to the server.

**2. Size foundation** — split in three sessions: 2a JS core (`board.js`, `layout.js`, `raytracer.js`,
`session.js`, tests); 2b PHP (`Game/Layout.php`, `U64.php`, `RayTracer.php`, `Scorer.php`, `Api.php` filters,
migration 004, PHP tests); 2c board view and CSS (`--n` grid, compact rim on phones).

**4. Solver** — 4a `core/solver.js` + node tests + booklet calibration script (prints the slack, nothing to read
back but the summary); 4b admin page and `POST /admin/games/norms`.

## Token budget (how to work cheaply)

- **One phase (or sub-phase) per session.** Start a fresh session and say "do phase N of docs/plan-web-game.md".
  This file holds every decision, so nothing is re-derived and old conversation is not carried along.
- **Read only the files listed for the phase**, and big files in parts (`Api.php` ~1000 lines, `Achievements.php`,
  `app.css`): grep for the function, then read that range.
- **No subagents** unless asked: each one re-reads the code from scratch.
- **Generated data never enters the context**: the 5000 puzzles, solver runs and calibration are scripts whose
  output is a short summary (counts, a few sample rows). Never cat `puzzles.sql`.
- **Run only the checks that matter**: `node server/dev/test-js.mjs` for JS-only work; the PHP suite in WSL only
  when PHP or SQL changed; `dotnet test` only if C# is touched (it should not be).
- **Commit at the end of each phase** with a clear message, and fill in the hand-off note below, so the next session
  reads `git log` and this file instead of the code it does not need.
- **Small, exact edits** instead of rewriting whole files.

## Hand-off notes

- Phase 1 (2026-12-18): done. New `js/looks.js` (detour themes, atom styles, `rainbowHue`, tips; tested in
  `dev/test-js.mjs`). `board-view.js`: `applyLooks(settings)` (called in `app.js` at start and by Settings),
  `detourLabel()`, `onMark` handler + `setMark()`, `setCell(i, state, enabled, blocked)`. `ui.js`: `toast(message,
  { ms, actions })`. Game page: tips, marks, "Mark empty" switch; cells stay enabled when all atoms are placed (class
  `blocked`) so they can still be marked. Settings: "Look" card with a preview. Settings keys: `detourTheme`,
  `atomStyle`, `showTips`, `tipIndex`. Checked in the dev stack with Playwright (desktop and phone width).
  Not done: the guide and home demo board use the theme too (they share board-view) but their legends still say
  "1"; fine for now.
- Phase 2a (2026-12-18): done. `core/board.js`: `geometry(n)` (6..15) with every board function; the old module
  exports are `geometry(8)`, so views are unchanged. `core/layout.js`: `new Layout(mask, size)`, `layout.size`,
  `layout.geometry`, `isClassic`, `Layout.from(cells, size)`, `Layout.random(k, size)`, `Layout.emptyOf(size)`,
  `Layout.sizeOfCode(code)`, `maxAtoms(n)` (min(20, ⌊n²/5⌋); 12 on 8×8), `randomAtomRange(n)`, `choose(n, k)`.
  `raytracer.js` and `session.js` read the board from `layout.geometry`; `canFire` rejects ports off the board.
  New `dev/make-size-fixtures.mjs` → `private/tests/fixtures-sizes.json` (45 layouts: code + every ray); JS tests
  check it, **PHP must check the same file in 2b**.
  **Sized code format** (PHP 2b must match exactly, see `layout.js`):
  `ALPHABET[n] ALPHABET[k] payload check`, Crockford alphabet `0123456789ABCDEFGHJKMNPQRSTVWXYZ`.
  Payload = rank of the sorted cell indexes (row·n+col) in the combinatorial number system, Σ C(cᵢ, i+1), written as
  P base-32 digits, most significant first, P = max(11, ⌈bits(C(n², k) − 1)/5⌉). Scramble: stream of 2P values from
  xorshift32 (x = (n·64+k)·0x9E3779B1 mod 2³², 0 → 1; x ^= x<<13; x ^= x>>17; x ^= x<<5; all mod 2³²; value x & 31),
  then forward pass dᵢ = (dᵢ + dᵢ₋₁' + sᵢ) & 31 and backward pass dᵢ = (dᵢ + dᵢ₊₁' + s_{P+i}) & 31 (primes = already
  updated, 0 at the ends). Check = Σ (2j+1)·valueⱼ & 31 over all characters before it. Valid only if n ∈ 6..15,
  n ≠ 8, 1 ≤ k ≤ maxAtoms(n), length = P+3, check matches and rank < C(n², k). PHP has no BigInt: 2b needs a small
  big-number helper (only +, −, compare, ×/÷ by small ints) since gmp/bcmath may be missing on one.com.
  Next: 2b (PHP + migration 004), then 2c (board view for any size).
- Phase 2b (2026-12-18): done. New `Game/BigNat.php` (non-negative big numbers: add, sub, compare, ×/÷ small; no
  gmp/bcmath). `Game/Layout.php`: any size 6..15 like `layout.js` (`fromCells($cells, $size)`, `size()`,
  `isClassic()`, `maxAtoms($n)`, `isBoardSize`, `sizeOfCode`, `choose`, `MAX_ATOMS_ANY` 20, `MAX_CODE_LENGTH` 22;
  `onBoard`/`parseCell` take a size, default 8). `RayTracer` and `Scorer` use `$layout->size()` (ports 1..4n,
  cells up to "O15"). `displayCode()` groups sized codes like `formatCode`. U64.php unchanged.
  Migration `004_sizes_and_norms.sql`: `games.code`/`scores.game_code` VARCHAR(24) (FK dropped and re-added),
  type `Puzzle`, `games.size` (default 8) and the norm columns (`norm`, `norm_rays`, `difficulty`, `fair`,
  `norm_source`, `norm_version`, `norm_at`), key `ix_games_size`; booklet norms copied from the names (80/80 in dev).
  `booklet_games.sql` sets them too (needs migration 4 now). **Production: apply migration 4 from the admin
  Settings page.** Api.php: `appFilter()` — signed app requests (X-BB-App) only see `size = 8` and Random/Created in
  `/games`, `/sync` and `/leaderboard/latest`; `/leaderboard/latest` never lists puzzles; `/games?size=N` and
  `type=Puzzle` filters; uploads store `size`; score limits use `4·MAX_SIZE` ports and `MAX_ATOMS_ANY` guesses (the
  Scorer checks the board's own); game JSON adds `size`, `norm`, `difficulty`. Tests: unit (BigNat,
  fixtures-sizes.json codes and rays, bad codes, 10×10 scoring) and an API test (sized game + puzzle seen by the
  web, hidden from apps). The dev DB was upgraded to v4 by hand (the admin button does it on a real site).
  Next: 2c (board view and CSS for any size).
- Phase 2c (2026-12-18): done. `board-view.js`: `createBoard({ size, ... })` (default 8) builds the (n+2)² grid from
  `geometry(size)`, sets `--n` on `.board` and class `large` from 10×10 up (`LARGE_BOARD`); the board object has
  `size`. `app.css`: tracks `var(--rim-fr) repeat(var(--n), 1fr) var(--rim-fr)`; every cell/port size is
  `N × var(--u)`, where `--u` is 1cqw on 8×8 (so the classic board is unchanged); port labels have a pixel floor
  (8px). Compact rim: container query (board < 520px) on `.board.large` → rim 0.7 of a cell, ports drawn as pills;
  the play page loses its side padding on phones for large boards. Game page: board, cell and port loops use
  `layout.geometry`. Also: `/play/<code>` accepts up to 28 characters and the "game code" prompts 28 (sized codes
  are 22 + dashes); `library.validateLayout` uses `maxAtoms(layout.size)`. Editor, guide and home demo stay 8×8
  (editor sizes: phase 3). Checked with Playwright in the dev stack: 6, 8, 10, 15 on desktop (1400) and phone (390),
  rays, guess and marks; 15×15 on a phone gives 21px cells. Dev note: in WSL, run the stack and Playwright in **one**
  `wsl` call (the distro stops between calls and the containers exit), and use `--network host` +
  `http://localhost:8088` (the `web` alias did not resolve from the Playwright container).
  Next: phase 3 (sizes in the UI).
- Phase 3 (2026-12-18): done. `core/layout.js`: `randomAtomChoices(n)`, `clampRandomAtoms(k, n)`. `library.js`:
  `boardSize(game)`, setting `randomBoardSize` (8; reset to 8 if not 6..15). `ui.js`: `sizeText`, `SIZE_OPTIONS`,
  `atomOptions(n)`, `sizeTag(n)` (`.size-tag` pill, nothing on 8×8). `app.playRandom(atoms, ms, size)`.
  Home "New random game" and the result card: Board + Atoms (+ Time mode); the game subtitle starts with the size.
  Editor: Board select (new games start on 8×8; changing size keeps the atoms that fit, board rebuilt), limit
  `maxAtoms(size)`. Library: Board column + filter, size in the details. Leaderboards: size filter (online passes
  `size` to `api.findGames`), size tag on cards; home "Latest games" shows the tag (`/leaderboard/latest` has `size`).
  Reward badges in `Achievements.php` (31 now): `wide-board` (10×10+), `huge-board` (12×12+), `giant-board`
  (15×15) in Skill, `board-collector` (5 sizes, progress) in Persistence; no new group, so the app's medals are
  unchanged. Tests: JS (atom choices, `boardSize`, setting) and an API check that a 10×10 solve earns Wide board.
  Checked with Playwright (desktop 1400 and phone 390; a new user registered through Mailpit, since the test users'
  passwords change during the API tests; the CSP needs `bypassCSP: true` for `waitForFunction`).
  Next: phase 4a (solver).
- Phase 4a (2026-12-18): done. New `core/solver.js` (no DOM; for the 4b Web Worker and the phase 5 maker):
  `shotsOf(layout)` (distinct rays as clues `{ entry, exit }`, exit 0 = hit, a detour once), `countSolutions(size,
  atoms, clues, { limit, maxNodes, differ })`, `isUnique`, `isFair(layout)`, `minimalRays(layout)` → `{ fair, rays
  (= M), shots, allShots, average }`, `normFor(M)`, `difficultyFor(average, atoms)`, `computeNorm(layout)` /
  `computeNormOfCode(code)` → `{ fair, normRays, norm, difficulty, version }` (the DB columns; nulls when not fair),
  `SOLVER_VERSION` 1. Seeded by the game code (same layout, same result). The search sets cells lazily along the
  clue rays, branches on the ray that needs an atom among the fewest cells, prunes when more rays with disjoint
  cells need atoms than are left, and counts free cells with a binomial; greedy checks use `differ` (another
  layout must give the dropped ray a different result) and a node budget (`CHECK_NODES` 200k: a check that runs
  out keeps its shot, so M can only come out high). Orders 6–20 stop once they cannot beat the best.
  `raytracer.js` notes that the solver has a copy of the ray rules. Tests in `dev/test-js.mjs` (brute force on
  6×6, game 80, minimality, determinism, 10×10).
  **Calibration** (`node server/dev/calibrate-norms.mjs`, ~10 s): 79/80 booklet games fair; **game 80 is not**
  (C1 F1 F5 A8 E8 and F1 F5 A8 C8 E8 give the same rays; it keeps its booklet norm). M is 4 for 50 games (3–9),
  while booklet norms run 8–18 and barely follow M (r = 0.23): best `NORM_SLACK` = **2.67** (mean error 2.7, 15/79
  exact). The mean over random orders follows the booklet a little better (r = 0.38; slack 2.05 would give mean
  error 2.24): not used, since M is the decided formula, but the option is there if norms feel off. Difficulty =
  rays per atom of the mean of the first 5 orders, steps `[1.2, 1.35, 1.5]` (booklet quarters → 18/16/19/26);
  rays per M alone was useless (1.0 for most games).
  **Speed** (node, one core, per fair layout): 8×8 0.1–0.5 s (booklet: 9 s for 80), 10×10 (7 atoms) 3–7 s, 12×12
  (10) ~25 s, 15×15 (6) 15–30 s, 15×15 (12) ~3.5 min. Unfair layouts are rejected in milliseconds. 4b: run it in
  a Web Worker one game at a time with progress; big boards are slow. Phase 5: use `worker_threads` on every
  core, and consider fewer atoms on 13×13–15×15 or more time.
  Next: 4b (admin page and `POST /admin/games/norms`).
- Phase 4b (2026-12-18): done. New `Admin/AdminNorms.php` (routes registered before `Admin`, so
  `/admin/games/norms` is not read as a code): `GET /admin/games/norms` (counts per size: booklet, computed, by hand,
  not fair, undecided, not checked; the "Compute missing norms" panel), `GET /admin/games/norms/missing?max=N&skip=…`
  (JSON, 20 games with `norm_version IS NULL`, small boards first, `kept` = booklet/hand-set), `POST
  /admin/games/norms` (JSON `{ mode: "missing" | "recompute", results: [computeNorm + code] }`, CSRF header; at most
  20, or 1 for recompute; checks the code, M ≤ 4n ports, norm ≥ M, difficulty 1–4, no norm unless fair) and `POST
  /admin/games/{code}/norm` (set by hand; empty removes a hand-set norm). "Not checked" = `norm_version IS NULL`, so
  every result (also not fair, or undecided when out of nodes) marks the game checked. **Rules**: booklet and
  hand-set norms are never replaced by the solver (fair, M, difficulty are still filled in), booklet norms cannot be
  set by hand; "missing" only writes games still unchecked; "recompute" (game page button) may change or clear a
  computed norm. Audit: `game.norms.compute` (a batch, every code), `game.norm.compute`, `game.norm.set`.
  Browser: `js/norm-worker.js` (module Web Worker, one code per message) driven by `assets/admin.js` (batches of 20,
  progress, log, Stop saves the finished part of the batch, failed codes skipped for the run). Games list: Board and
  Norm columns (hover: `normTitle()` in `functions.php`), Puzzle filter, link to Norms; game page: Norm card.
  Also fixed: the admin game page was a 500 since the web game commit (it required the deleted
  `templates/site/_top.php`; now `templates/admin/_top.php`). Tests: admin API test (bad results, booklet kept,
  missing never overwrites, recompute clears an unfair norm, by hand, audit). Checked with Playwright in the dev stack
  with the real CSP: 80 booklet games in ~10 s (game 80 not fair), a 10×10 with 7 atoms in under a second.
  **Production:** open Games → Norms and press Start once after deploying (booklet games get fair, M, difficulty).
  Next: phase 5 (5000 puzzles).
- Phase 5 (2026-12-18): done. **Maker** `dev/make-puzzles.mjs` (worker_threads, every core; `--workers N`, `--per N`
  trial into `dev/out/trial.jsonl`, `--sql` only writes the SQL, `--partial` writes it before all are made, for
  trying the pages). Every slot has its own seed (`puzzle:size:slot:attempt`), so a run always makes the same puzzles;
  finished slots go to `dev/out/puzzles.jsonl` (git-ignored), so a stopped run goes on where it stopped. Per size
  (`PUZZLES_PER_SIZE`): 6–7 350, 8 2000, 9–10 400, 11–12 350, 13 300, 14–15 250; atoms as decided (13–15: 5/6–10),
  booklet codes skipped, big boards first. The full run took about 4 hours on 10 threads (CPU per puzzle, mean:
  15×15 209 s, 14×14 158 s, 13×13 80 s, 12×12 59 s, 11×11 22 s, 10×10 7 s, smaller ≤ 2 s). Difficulty 1/2/3/4 per
  size comes out near a quarter each (8×8 with the booklet steps: 445/630/491/434).
  Each puzzle keeps `perAtom` (rays per atom of a random firing order, the mean of the first 5 orders); at the end
  the maker sets the difficulty from per-size quarters of these (8×8: the booklet steps) and checks that
  `DIFFICULTY_STEPS_BY_SIZE` in `core/solver.js` holds the same steps; if not it prints the table to paste, and
  `--sql` is run again. **Solver version 2** (`difficultySteps(n)`, `levelFor`, `difficultyFor(average, atoms,
  size)`): only the difficulty of boards other than 8×8 changed; M and norms are as in version 1. Games computed with
  version 1 on other sizes keep the old difficulty until recomputed (Recompute on the game page).
  Output `private/sql/puzzles.sql`: rows of 250, per size easy to hard (difficulty, norm, atoms, code), named
  "Puzzle 8×8 #n"; `ON DUPLICATE KEY UPDATE` only gives a puzzle row its name back (a player's game stays theirs).
  **Import:** admin Games → Norms → "Import puzzles" (`POST /admin/games/puzzles/import`, `AdminNorms` now gets the
  sql dir; audit `puzzles.import`). **API:** `GET /api/v1/puzzles` → `{ sizes: [{size, puzzles}], size, items }`;
  with `?size=N` every puzzle (code, name, atoms, norm, difficulty, solvers, best = the signed-in player's best),
  ordered by name length, then name (= the number). Apps get nothing. `/sync` for the web leaves out puzzles the user
  never played (else the library would get thousands); `Site.php` serves `/puzzles`. **Web:** `core/stars.js`
  (`threeStarScore`, `starsFor`, `starText`, `nextStarScore`; rush can use the same thresholds), `puzzles.js`
  (`PuzzleService`: list per size cached, stars = best of server and this browser, `next(size, code)`, `gameOf`),
  `views/puzzles.js` (`/puzzles?size=N`: board, difficulty, show all / not solved / under 3 stars, "Play next
  puzzle", tiles of 120 with "Show more", difficulty colour on the left). Library: `GameOrigin.Puzzle`, games keep
  `norm` and `difficulty` (from `addPuzzle`, `mergeOnline`; cleared by `changeLayout`), setting `puzzleSize`; puzzle
  plays never upload the game. Game page: norm and difficulty in the subtitle, star goal under the player, stars on
  the result card, "Next puzzle ›" (and "All N×N puzzles") instead of "Play next game" after a puzzle; puzzles are
  untimed. Home: Puzzles tile. **Guests** play puzzles too: their stars stay in the guest library of this browser
  (not carried over at sign-in); the Puzzles page and the result card say that signing in puts them on the
  leaderboards and earns rewards. Tests: JS (stars, library puzzles,
  PuzzleService), API (`/puzzles`, best and solvers, apps get none, web sync), admin (import twice, every puzzle fair
  with a norm). Checked with Playwright in the dev stack (guest, signed in, phone).
  **Production:** upload the server files with `sql/puzzles.sql` (no migration), then Games → Norms → Import
  puzzles, then Start (compute missing norms).
  Next: the pull request for `home-and-rewards`, then phase 6 (discovery reward).

## Bringing it to the app later

What the desktop app (`src/BlackBox`, `src/BlackBox.Core`) would need for each feature. Nothing here is done yet.

- **Tips, detour themes, atom styles, empty marks** — UI only. Port `js/looks.js` lists to C#; detour label in
  `ViewModels/BoardItems.cs` / `Themes/Board.xaml`; settings in `AppSettings`.
- **Board sizes** — `Board.cs` constants become a geometry; `Layout.cs` gets the new code format next to the
  64-bit one (8×8 codes must stay identical); `RayTracer.cs`, `GameSession.cs`; board XAML from a fixed 10×10 grid to
  `n+2`. Then the server can stop filtering sized games for app callers (`size = 8` filter in `Api.php`).
- **Norm, stars, puzzles** — read `norm`, `difficulty` from the game JSON (the app ignores unknown fields today);
  port `core/stars.js`; a puzzles view on `GET /puzzles` (empty for apps now: drop the `appFilter` there, and only
  8×8 puzzles until the app has board sizes).
- **Discovery, rush** — new API calls; badge texts already come from the server.
