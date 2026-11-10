# Testing BlackBox locally with Docker

The repository includes a local copy of the online service that runs in Docker. Use it to try the web game, the
desktop app and the online features (accounts, leaderboards, sync, rewards) without touching the live server.

The stack is defined in [`server/dev/docker-compose.yml`](../server/dev/docker-compose.yml) and has three containers:

| Container | What it is | Address |
|---|---|---|
| `web` | The site: PHP 8.5 + Apache, serving the web game, the API, the account pages and the admin | http://localhost:8088 |
| `db` | MariaDB with the BlackBox tables (`schema.sql` and every migration) | `localhost:3307` (user `blackbox`, password `blackbox-dev`) |
| `mail` | Mailpit, a fake mail server: every e-mail the site sends ends up in its inbox page, nothing goes out | http://localhost:8025 |

The site and the web game are mounted from `server/`, so changes to PHP, JavaScript or CSS show after a page reload,
without rebuilding.

## What you need

- **Windows:** WSL with a Debian distribution that has Docker (`docker.io` and `docker compose`). Docker Desktop
  works too.
- **macOS or Linux:** Docker with Compose.
- **The desktop app:** the .NET SDK, to build and run it.

The commands below are for Windows (PowerShell, using WSL). With Docker Desktop, or on macOS or Linux, run the part
inside the quotes directly from the repository root, for example
`docker compose -f server/dev/docker-compose.yml up -d --build --wait`.

## 1. Start the stack

For a clean database, remove the old one first (this deletes everything in the dev database):

```powershell
wsl -d Debian -u root -- sh /mnt/e/GIT/blackbox/server/dev/test.sh down
```

Then start it:

```powershell
wsl -d Debian -u root -- sh -c "cd /mnt/e/GIT/blackbox/server/dev && docker compose up -d --build --wait"
```

The tables are created the first time the database container starts. A database created by an older version of the
stack does not get new migrations: run `test.sh down` and start again.

> **Keep a WSL terminal open** (for example, run `wsl -d Debian` in another window) while you test. WSL shuts down
> when nothing uses it, and the containers stop with it.

## 2. Make an account

A fresh database has no users. To make one:

1. Open http://localhost:8088/register and choose a username, an e-mail address and a password. The address doesn't
   have to be real; `player1@example.com` is fine.
2. Open Mailpit at http://localhost:8025 and click the link in the "confirm your account" e-mail.
3. Sign in at http://localhost:8088/login.

Make a second account to test what happens between players: beating someone's score, taking the lead on a game, or
someone solving a game you made. Use a private browser window to be signed in as both at the same time.

## 3. Test the web game

Open http://localhost:8088/play. Things to check:

- **Front page:** the hero with the demo board, "Play a random game" (signed in) or "Play now" (guest), the big
  Game library and Create a game buttons, "Latest games" with their leaders, the Rewards strip and the folding
  "New random game".
- **Game page:** after a game, "Play next game" (the next library game you have not played, or not solved), and
  "New random game" only after a random game.
- **Library:** syncs by itself when it opens (at most once a minute).
- **Rewards:** at `/rewards`. Signed out, every badge shows greyed out with "Sign in to earn".

Badges that are quick to earn:

| Badge | How |
|---|---|
| First solve | Solve any game |
| Game maker | Create a game in the editor and save it |
| Learner | Go through the how-to-play guide to the last step (`/guide`) |
| Big box | Solve a game with 8 atoms |
| Speedrunner | Solve a game in under a minute |
| Under pressure | Solve a timed game with 10 seconds or less left |
| Challenger, Leader | With the second account, beat the first account's score on a game |
| Crowd pleaser | Let the second account solve a game the first account made |

When a badge unlocks you get a toast and the "Reward" sound, and the game's result card shows a banner.

> The server checks that a play was humanly possible. If you click the guesses in faster than about 150 ms each, the
> score is refused ("too fast to be real") and no badge is earned.

## 4. Test the desktop app against the local server

The app gets its own library file, so your real library, settings and accounts are not touched. Create it with the
local server already filled in. Otherwise, turning Online on would first connect to the live server, because the
Server field can only be changed while Online is on.

```powershell
New-Item -ItemType Directory -Force C:\temp\bb-test | Out-Null
Set-Content C:\temp\bb-test\library.json '{"Version":1,"Settings":{"Players":["Tester"],"PlayerName":"Tester","Online":{"Enabled":false,"ServerUrl":"http://localhost:8088"}},"Games":[]}'
```

Start the app with it:

```powershell
dotnet run --project src/BlackBox -- --library C:\temp\bb-test\library.json
```

Then, in the app:

1. Open **Settings → Online** and turn **Online** on. Check that Server says `http://localhost:8088`. The dev server
   approves the computer at once.
2. Sign in the player with an account you made on the web.

The app and the web game now share the same server: games and results from one show in the other after a sync, and
badges earned in either count for the same account.

To go back to your normal setup, start the app without `--library`.

## 5. Run the automated tests

```powershell
wsl -d Debian -u root -- sh /mnt/e/GIT/blackbox/server/dev/test.sh       # PHP lint, JavaScript checks, PHP unit tests
wsl -d Debian -u root -- sh /mnt/e/GIT/blackbox/server/dev/test.sh api   # also the API, account and admin tests
dotnet test BlackBox.slnx                                                # the C# tests
```

`test.sh api` starts the stack itself. It leaves test users behind (`carol`, `dave`, password
`correct horse battery`) and switches on "require 2FA for everyone". So after running it, do `test.sh down` and start
again before testing by hand (step 1).

The C# tests can also run against the local server: set `BLACKBOX_TEST_SERVER=http://127.0.0.1:8088`,
`BLACKBOX_TEST_LOGIN=<user>` and `BLACKBOX_TEST_PASSWORD=<password>` (a confirmed account without 2FA) before
`dotnet test`.

## 6. Stop the stack

```powershell
wsl -d Debian -u root -- sh /mnt/e/GIT/blackbox/server/dev/test.sh down
```

This stops the containers and deletes the dev database. To stop them but keep the data, run
`docker compose stop` in `server/dev` instead.

## Troubleshooting

| Problem | Cause and fix |
|---|---|
| http://localhost:8088 does not answer | The stack stopped, often because WSL shut down. Start it again (step 1) and keep a WSL terminal open. |
| "Two-factor authentication required" after signing in | The API tests switched on "require 2FA". Run `test.sh down` and start again. |
| "The page is out of date. Reload it and try again." | The page's form token expired, for example after the stack was restarted. Reload the page. |
| Rewards say "could not be loaded" | The database was made before the rewards migration. Run `test.sh down` and start again. In the app, also check that Online is on and the player is signed in. |
| No confirmation e-mail | Look in Mailpit (http://localhost:8025), not in a real mailbox. |
| A finished game earns no badge | The play was refused as too fast (see step 3), or the player is not signed in. Only signed-in players earn badges. |

More about the server, including deployment, is in [`server/DEPLOY.md`](../server/DEPLOY.md).
