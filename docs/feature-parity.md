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
| Rename the game, copy its code, play again, new random game | ✓ | ✓ | |
| Leaving a started game counts as giving up | ✓ | ✓ | Web: also when the tab is closed |
| Play a game code | ✓ | ✓ | Web also opens shared links `/play/<code>` |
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

## Players, accounts and online

| Feature | App | Web | Notes |
|---|:-:|:-:|---|
| Several local players | ✓ | ✓ | Web: for guests; a signed-in user plays as their account |
| Play without an account (nothing is uploaded) | ✓ | ✓ | |
| Sign in with a web account | ✓ | ✓ | App: one account per local player |
| Two-factor code at sign-in | ✓ | ✓ | |
| Create account, forgot password, account settings | opens web | ✓ | Done on the web site |
| Signed-in players' plays and created games are shared | ✓ | ✓ | Random games only when already online |
| Sync: send waiting changes, download all online games | ✓ | ✓ | |
| Register the computer / admin approval (old way) | ✓ | — | *app only*: only used when the admin requires approval |

## Sound and look

| Feature | App | Web | Notes |
|---|:-:|:-:|---|
| Sound effects per event, master and per-event volume, preview | ✓ | ✓ | |
| Own sound files | ✓ | ✓ | App: MP3, WAV, WMA, M4A, AAC. Web: MP3, WAV, M4A, AAC, OGG, WEBM (what browsers play) |
| Background music in random order during games, next track, Listen in settings | ✓ | ✓ | |
| Dark theme, colours and sizes | ✓ | ✓ | `assets/app.css` uses the XAML brush names |
| Toast messages | ✓ | ✓ | |
| Phone-sized screens | — | ✓ | *web only* |
| Front page that presents the game (`/`) | — | ✓ | *web only*: the app opens on its menu |

## Backlog

Features one client has and the other should get. Add a line: date · feature · missing in.

- (empty)
