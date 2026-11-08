---
name: feature-parity
description: Keeps the BlackBox desktop app (src/BlackBox, src/BlackBox.Core) and the web game (server/public/assets/js, server/private/templates/site) in step. Use whenever a user-facing feature, rule, text or look is added, changed or removed in one of them - before calling the task done, ask the user whether the other one should get the same change, then do it or log it in docs/feature-parity.md. Also use when game rules, scoring, game codes or sharing rules change, because those must stay identical in C#, PHP and JavaScript.
---

# Feature parity: desktop app ↔ web game

BlackBox exists twice: the WPF app and the web game. They should offer the same features and look alike.
The matrix of what exists where is `docs/feature-parity.md`. Keep it true.

## When this applies

A change in either client that a player can notice: a page, button, dialog, setting, text, sound, rule, score,
leaderboard behaviour, what is shared online, or the look (colours, sizes, layout). Pure refactoring, tests,
server-only or admin-only changes do not need the question (but update the matrix if a row changes).

## What to do

1. Make the change the user asked for in the one client.
2. Find the counterpart with the map below and check whether the other client already does the same.
3. If it does not, ask with `AskUserQuestion` before finishing (one question, standalone wording), for example
   "You changed <feature> in the web game. Should the desktop app get it too?" with the options:
   - **Yes, do it now** (Recommended when it is a feature both have): make the same change in the other client.
   - **Later**: add a line under "Backlog" in `docs/feature-parity.md` (date, what, which side is missing it).
   - **No, only in <this client>**: mark the row "app only" / "web only" in the matrix with a short reason.
4. Update `docs/feature-parity.md` (the matrix row, and the backlog if chosen).
5. Run the checks for every side you touched (see below) and say in the final message what was done on each side.

Do not ask again in the same task for a change the user already answered for.

## Rules that must be identical everywhere

These are implemented three times and are checked against the same fixtures (`server/private/tests/fixtures.json`,
made by `server/dev/make-fixtures.cs` from the C# code):

| What | C# (app) | PHP (server checks scores) | JavaScript (web) |
|---|---|---|---|
| Game codes | `src/BlackBox.Core/Layout.cs` | `server/private/src/Game/Layout.php` | `server/public/assets/js/core/layout.js` |
| Ray rules | `src/BlackBox.Core/RayTracer.cs` | `server/private/src/Game/RayTracer.php` | `server/public/assets/js/core/raytracer.js` |
| Scoring | `src/BlackBox.Core/GameSession.cs` | `server/private/src/Game/Scorer.php` | `server/public/assets/js/core/session.js` |

Change all three together, regenerate the fixtures if the C# result changes, and run all three test suites.
Never change only one: the server would then reject honest scores.

## Map: app → web

| App (C# / XAML) | Web (JavaScript / CSS) |
|---|---|
| `ViewModels/HomeViewModel.cs`, `Views/HomeView.xaml` | `views/home.js` |
| `ViewModels/GameViewModel.cs`, `Views/GameView.xaml` | `views/game.js` |
| `ViewModels/EditorViewModel.cs`, `Views/EditorView.xaml` | `views/editor.js` |
| `ViewModels/LibraryViewModel.cs`, `Views/LibraryView.xaml` | `views/library.js` |
| `ViewModels/GuideViewModel.cs`, `Views/GuideView.xaml`, steps in `Core/Guide.cs` | `views/guide.js`, steps in `core/guide.js` |
| `ViewModels/LeaderboardsViewModel.cs`, `Views/LeaderboardsView.xaml` | `views/leaderboards.js` |
| `ViewModels/SettingsViewModel.cs`, `Views/SettingsView.xaml` | `views/settings.js` (account pages: `server/private/templates/account/*`) |
| `ViewModels/BoardItems.cs`, `Themes/Board.xaml` | `board-view.js`, board part of `assets/app.css` |
| `Themes/Controls.xaml` (colours, buttons, cards) | `assets/app.css` (tokens on `:root` use the XAML brush names) |
| `ViewModels/Common.cs` (formats, time options, leader rows) | `ui.js` |
| `ViewModels/SyncBarViewModel.cs` | `views/syncbar.js` |
| `Services/SoundService.cs`, `Core/Audio/*` | `audio/sounds.js`, `audio/synth.js`, `audio/catalog.js` |
| `Services/OnlineService.cs`, `Core/Online/*` | `online.js`, `api.js` |
| `Core/Library/GameLibrary.cs`, `SavedGame.cs` | `library.js` |
| `Views/InputDialog.xaml`, `Services/DialogService.cs` | `prompt` / `confirm` / `info` in `ui.js` |
| `Views/SignInDialog.xaml` | `/login` page (`server/private/src/Account/Account.php`) |

All web paths are under `server/public/assets/js/` unless shown otherwise; app paths under `src/BlackBox/`.

The front page (`server/private/templates/site/landing.php`, `assets/landing.css`) describes and shows the game.
When a feature it mentions changes, update its text, and make its pictures again with `server/dev/make-screenshots.mjs`.

## Checks

- App: `dotnet build BlackBox.slnx` and `dotnet test BlackBox.slnx`.
- Web and server: `sh server/dev/test.sh` (PHP lint, JS syntax, JS core against the fixtures, PHP unit tests);
  `sh server/dev/test.sh api` also starts the dev stack and runs the API, account and admin tests.
  On Windows run them in WSL: `wsl -d Debian -u root -- sh /mnt/e/GIT/blackbox/server/dev/test.sh api`.
- Looks: compare the page with the app side by side (the web uses the same colours and sizes as the XAML).
