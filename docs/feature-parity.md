# Feature parity: desktop app and web game

What each BlackBox client can do. Keep this up to date when a feature changes in either one
(the `feature-parity` skill in `.claude/skills` asks about it).

✓ = has it · — = not there · *app only* / *web only* = on purpose (reason given)

## Playing

| Feature | App | Web | Notes |
|---|:-:|:-:|---|
| Random games with 3–8 atoms | ✓ | ✓ | |
| Time mode: none, 1, 2, 3, 5, 10 min; countdown ticks in the last 10 s | ✓ | ✓ | |
| Rays: hit, reflection, detour with numbered, colour-matched ports | ✓ | ✓ | Same rules, checked against shared fixtures |
| Guesses (at most one per atom), Check answer, Give up | ✓ | ✓ | |
| Scoring: 1 point per ray (clue), whatever it does; 5 per atom in the wrong place at each check; 5 per atom not found when time runs out or the player gives up. Lowest wins | ✓ | ✓ | Same rules in C#, PHP and JS, checked against shared fixtures. Older plays (before 2026-11-08) were scored with detour 2 and a check that ended the game ("Missed atoms") |
| A wrong check says only how many atoms are wrong and what it cost; the game goes on and nothing is revealed. The same guesses can't be checked twice in a row | ✓ | ✓ | The wrong checks are sent with the score so the server can replay them |
| Result: score, time, record / personal best, reveal of correct, wrong and missed atoms | ✓ | ✓ | The atoms are shown only when all are right, the time runs out or the player gives up |
| Top 10 of the game after playing, with your place when outside the top 10 | ✓ | ✓ | |
| Rename the game, copy its code, play again | ✓ | ✓ | |
| New random game after the end: only after a random game | ✓ | ✓ | |
| Play next game after the end: the next library game (not random ones, oldest first, going round) this player has not played, else not solved; never the same game | ✓ | ✓ | `GameLibrary.NextToPlay` and `Library.nextToPlay`, same tests in C# and JS |
| Leaving a started game counts as giving up | ✓ | ✓ | Web: also when the tab is closed |
| Mark cells as empty (right-click, or the "Mark empty" switch): notes only, not scored or sent | — | ✓ | *web only* for now ([plan](plan-web-game.md), phase 1) |
| Tip toast when a game starts (next tip each time, the timed-game tip first; "Next tip", "Don't show tips"; setting in Look) | — | ✓ | *web only* for now; tips in `js/looks.js` |
| Play a game code | ✓ | ✓ | Web also opens shared links `/play/<code>` |
| Home page: hero with the main button (signed in: "Play a random game" from the library, not played or else not solved; guest: "Play now" = new random game), big Game library and Create a game buttons, Leaderboards and Play a code | ✓ | ✓ | `RandomToPlay` in C# and JS |
| Home page: "Latest games": the 5 newest online games with their leader, click to play, Go to leaderboards; offline: the newest library games | ✓ | ✓ | `GET /api/v1/leaderboard/latest` |
| Home page: "New random game" at the bottom, folds open and shut, remembered (open by default for guests) | ✓ | ✓ | `HomeRandomOpen` / `homeRandomOpen` |
| Home page: a demo board in the hero that fires rays by itself | — | ✓ | Still when the user prefers less motion. App: in the backlog |
| Interactive how-to-play guide: one rule per step with the atom shown, the ray's path lit and the port to click pulsing; a hidden atom to find; a summary | ✓ | ✓ | Steps in `Core/Guide.cs` and `core/guide.js` (tests check they agree). Opened from the home page; web also `/guide` and the front page |

## Editor and library

| Feature | App | Web | Notes |
|---|:-:|:-:|---|
| Editor: place atoms (max 12), live ray preview, random atoms, clear | ✓ | ✓ | |
| Save / save and play; editing atoms clears the history after asking | ✓ | ✓ | |
| Library: search, type / atoms / played filters, sortable table | ✓ | ✓ | |
| Library: details, Top 10, history, edit, rename, delete (also online for the creator) | ✓ | ✓ | |
| Add a game code | ✓ | ✓ | |
| Web status dots (downloaded / on the web / only here) | ✓ | ✓ | |
| Import from the 2012 version | ✓ | — | *app only*: the old files are on the PC |

## Leaderboards

| Feature | App | Web | Notes |
|---|:-:|:-:|---|
| Local leaderboards (this computer / this browser) | ✓ | ✓ | |
| Online leaderboards | ✓ | ✓ | Web: public, no sign-in needed |
| Players ranking (leads, solved, plays) | ✓ | ✓ | |
| Sort by points or time; search; only games I don't lead | ✓ | ✓ | |
| Play an online game from its leaderboard | ✓ | ✓ | |

## Rewards

| Feature | App | Web | Notes |
|---|:-:|:-:|---|
| Reward badges (31, in five groups) earned only by signed-in players; the server decides (`Game/Achievements.php`) and sends the texts | ✓ | ✓ | Neither client has its own copy of the rules |
| "Reward unlocked": toast and sound (new "Reward" effect, built-in "Sparkle"), once per badge; a banner on the game's result card | ✓ | ✓ | Shown badges are marked seen on the server (`POST /achievements/seen`) |
| Rewards page: badges by group, unlocked with date, locked greyed with progress; guests see all with "sign in to earn" | ✓ | ✓ | App: `AchievementsView`; web: `/rewards` |
| Home page: Rewards strip ("n of 31 unlocked", latest three, See all) | ✓ | ✓ | |
| Finishing the how-to-play guide earns "Learner" | ✓ | ✓ | `POST /achievements/guide` |
| Reward count in the online players ranking | ✓ | ✓ | |

## Players, accounts and online

| Feature | App | Web | Notes |
|---|:-:|:-:|---|
| Several local players | ✓ | ✓ | Web: for guests; a signed-in user plays as their account |
| Guests (not signed in) only play random games, choosing atoms and time mode, and replay them; they can look at the leaderboards, use the guide and open shared game links (web). The library, the editor, Play a code, playing games from the leaderboards or Latest games and Play next game show a lock and a "Free account needed" message | ✓ | ✓ | App: `MainViewModel.RequireAccount`; web: `app.requireAccount` and `views/locked.js`. App: no lock mark on the leaderboards' Play buttons |
| Sign in with a web account | ✓ | ✓ | App: one account per local player |
| Two-factor code at sign-in | ✓ | ✓ | |
| Create account, forgot password, account settings | opens web | ✓ | Done on the web site |
| Signed-in players' plays and created games are shared | ✓ | ✓ | Random games only when already online |
| Sync: send waiting changes, download all online games; also when the library opens (at most once a minute) | ✓ | ✓ | |
| Register the computer / admin approval (old way) | ✓ | — | *app only*: only used when the admin requires approval |

## Sound and look

| Feature | App | Web | Notes |
|---|:-:|:-:|---|
| Sound effects per event (also "Reward"), master and per-event volume, preview | ✓ | ✓ | |
| Own sound files | ✓ | ✓ | App: MP3, WAV, WMA, M4A, AAC. Web: MP3, WAV, M4A, AAC, OGG, WEBM (what browsers play) |
| Background music in random order during games, next track, Listen in settings | ✓ | ✓ | |
| Dark theme, colours and sizes | ✓ | ✓ | `assets/app.css` uses the XAML brush names |
| Toast messages | ✓ | ✓ | |
| Detour markers: Numbers, Shapes, Animals, Food, Space or Letters (same colour and symbol at both ends) | — | ✓ | *web only* for now; Settings → Look; lists in `js/looks.js` |
| Atom style for your guesses: Classic, Sapphire, Amethyst, Ruby, Pearl, Graphite, Neon, Rainbow | — | ✓ | *web only* for now; Settings → Look. The reveal colours stay |
| Phone-sized screens | — | ✓ | *web only* |
| Board sizes 6×6 to 15×15 (sized game codes; the board scales, compact rim on phones) | — | ✓ | *web only* ([plan-web-game.md](plan-web-game.md)); the app sees only 8×8 games |
| Board size in the UI: Board choice for new random games (home and result card; atoms follow the size; remembered as `randomBoardSize`) and in the editor (atoms that fit are kept); Board column and filter in the library; board-size filter on the leaderboards (online: `/games?size=N`); a "10×10" tag on games that are not 8×8 | — | ✓ | *web only*. The editor starts on 8×8 |
| Board-size reward badges: Wide board (10×10+), Huge board (12×12+), Giant board (15×15), Board collector (5 sizes) | ◐ | ✓ | Server badges, so the app lists them too, but the app can only earn them through games played on the web |
| Puzzles: premade fair puzzles with a norm (`/puzzles`, `GET /api/v1/puzzles`), per board size, easy to hard, filters (difficulty, not solved, under three stars), "Play next puzzle", Puzzles tile on the start page; a played puzzle joins the library (origin Puzzle). Guests play them too (stars stay in the browser); the leaderboards and rewards need an account | — | ✓ | *web only* ([plan-web-game.md](plan-web-game.md)); `/sync` and `/games` never give apps puzzles |
| Stars per solve on games with a norm (★ solved · ★★ at or under the norm · ★★★ at min(norm − 3, 75%)): goal under the game title, stars on the result card, "Next puzzle" after a puzzle; norm and difficulty in the game subtitle | — | ✓ | *web only* (`core/stars.js`); the app ignores `norm` in the game JSON |
| Front page that presents the game (`/`): rules, reward badges, the new start page, "guest or free account" and sign-up buttons | — | ✓ | *web only*: the app opens on its menu |

## Web-only plan

[plan-web-game.md](plan-web-game.md) adds board sizes, puzzles with norms, discovery rewards and a rush mode to the web
game only; its last section says what the app needs to get each of them later.

## Backlog

Features one client has and the other should get. Add a line: date · feature · missing in.

- 2026-11-10 · Home page demo board that fires rays by itself (web `demoBoard` in views/home.js) · missing in: app
