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
- Rush: start 3:00 on 6×6 with 2 atoms, harder each solve. Solve at or under the norm: +30 s; at
  `min(norm − 3, 75% of norm)` or better: +45 s. Skip: −20 s. A wrong check costs points, not time. Rush games come
  from the puzzle pool (fair, with a norm, picked by the server).
- Discovery: a signed-in player who **solves** a random game that is not online, at or under its norm and fair,
  adds it to the game list ("Discovered by …") and earns Discoverer badges.

## Phases (in this order)

| # | Phase | Size | Status |
|---|---|---|---|
| 1 | Quick wins: hint toast, detour symbol themes, atom styles, mark empty cells | S | ☑ |
| 2 | Size foundation: `Geometry(n)` in JS + PHP, new code format, migration 004 (sizes **and** norm columns), fixtures per size, app callers filtered | L | ☐ |
| 3 | Sizes in the UI: random game, editor, library, leaderboards, size badges | M | ☐ |
| 4 | Solver: uniqueness check + M + norm (JS, `core/solver.js`); calibrate slack on the booklet; admin "compute missing norms" | L | ☐ |
| 5 | 5000 puzzles: `dev/make-puzzles.mjs` → `private/sql/puzzles.sql`; Puzzles page; stars per solve | M | ☐ |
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

## Bringing it to the app later

What the desktop app (`src/BlackBox`, `src/BlackBox.Core`) would need for each feature. Nothing here is done yet.

- **Tips, detour themes, atom styles, empty marks** — UI only. Port `js/looks.js` lists to C#; detour label in
  `ViewModels/BoardItems.cs` / `Themes/Board.xaml`; settings in `AppSettings`.
- **Board sizes** — `Board.cs` constants become a geometry; `Layout.cs` gets the new code format next to the
  64-bit one (8×8 codes must stay identical); `RayTracer.cs`, `GameSession.cs`; board XAML from a fixed 10×10 grid to
  `n+2`. Then the server can stop filtering sized games for app callers (`size = 8` filter in `Api.php`).
- **Norm, stars, puzzles** — read `norm`, `difficulty` from the game JSON (the app ignores unknown fields today);
  ask the server for `type = Puzzle` games (excluded from `/sync` for apps now).
- **Discovery, rush** — new API calls; badge texts already come from the server.
