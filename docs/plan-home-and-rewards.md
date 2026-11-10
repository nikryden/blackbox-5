# Plan: library sync, Play next game, new front page, rewards

Agreed 2026-11-10. Built in this order. Every step is player-visible, so both the app (`src/BlackBox`) and the
web game (`server/public/assets/js`) get it unless marked otherwise, and `docs/feature-parity.md` is updated.

## Decisions

- "Played" / "solved" mean **by the current player** (plays filtered by `Player`, not the game totals).
- Games that count for "next" and "random from the library": **every game except random ones**, that is Created,
  Online and Imported (shared codes), and in the app also Legacy (made in the 2012 version).
- "5 latest games" on the front page = the **5 newest games on the server**, each with its leader.
- "Play next game" is shown after every game, including random ones, placed **before** the "New random game" block.
- The animated hero board is **web only** for now (logged in the parity backlog for the app).
- Rewards are **badges only**, earned **only when signed in**. Guests see them greyed out with "Sign in to earn".

## 1. Picking a game

`NextToPlay(current, player)` and `RandomToPlay(player, rng, except)` in `GameLibrary.cs` and `library.js`,
with tests in `GameLibraryTests.cs` and `server/dev/test-js.mjs`.

- Candidates: Created, Online, Imported games, oldest `CreatedAt` first.
- Next: the first game after `current` (wrapping round) the player has not played; if none, the first the player
  has not solved, never `current`; else `null`.
- Random: a random game not played; if none, a random one not solved; never `except`; else `null`.

## 2. The library syncs when it opens

App (`LibraryViewModel`) and web (`views/library.js`): when signed in, sync on open unless the last sync was
less than 60 seconds ago, then refresh the list.

## 3. Game page

- "New random game" block only after random games.
- "Play next game ›" (accent) in the result card, before "Play this game again" and the random block. Uses
  `NextToPlay` after the play is recorded, keeps the time mode. With nothing left: "You've solved every game in
  your library" and a link to Create a game.

## 4. Front page

- Hero: big title and tagline; web gets a small board that fires demo rays in a loop (still when the user prefers
  reduced motion).
- Signed in: big "Play a random game" button (`RandomToPlay`); disabled with a hint when there is nothing to play.
- Game library and Create a game: large, each on its own row. Leaderboards and Play a code: small, side by side.
- "Recently played" is replaced by "Latest games": the 5 newest online games with leader, score and time, a click
  plays the game, and a "Go to leaderboards" button. New public endpoint `GET /api/v1/leaderboard/latest?limit=5`.
  Offline or without the online service: built from the local leaderboards.
- "New random game" moves to the bottom in a section that folds open and shut (`Expander` / `<details>`); whether
  it is open is remembered (`HomeRandomOpen` / `homeRandomOpen`); open by default for guests.

## 5. Rewards (badges)

The server decides; the rules exist only in `server/private/src/Game/Achievements.php`.

| Group | Badge | Rule |
|---|---|---|
| First steps | First solve | Solve any game |
| | Learner | Finish the how-to-play guide |
| | Clean check | Solve with no wrong check |
| Skill | Sharp eye | Solve using at most atoms × 2 rays |
| | Speedrunner | Solve in under 1 minute |
| | Under pressure | Solve with a time limit and 10 seconds or less left |
| | Big box | Solve an 8-atom game |
| Persistence | Solver I / II / III | Solve 10 / 50 / 200 games |
| | Explorer | Solve games with 3, 4, 5, 6, 7 and 8 atoms |
| | Library clearer | Solve every online game |
| | Streak 3 / 7 / 30 | Play on 3 / 7 / 30 days in a row |
| Competition | Challenger | Beat another player's score on a game |
| | Leader | Take first place on a game from another player |
| | Champion I / II / III | Lead 1 / 10 / 50 games at the same time |
| | Record breaker | Set the record on a game at least 5 players have solved |
| Creator | Game maker | Create a game |
| | Architect I / II / III | Create 5 / 20 / 50 games |
| | Crowd pleaser | Another player solves a game you made |
| | Hit maker | 10 different players play a game you made |

Server:

- Table `player_achievements (player_id, achievement, unlocked_at, seen_at)`; migration plus a one-off backfill
  from the existing scores.
- `POST /games/{code}/scores` and `POST /games` answer with `"unlocked": [...]`; badges for others (the creator, the
  player who lost a lead) are unlocked at the same time and seen at their next sync.
- `GET /api/v1/players/{id}/achievements` (public: unlocked with dates, progress for the locked ones),
  `POST /api/v1/achievements/seen`, `POST /api/v1/achievements/guide`; the players ranking gets a `rewards` count.

Clients:

- Result card: "Unlocked: ..." banner, new `Achievement` sound and a toast.
- Front page: "Rewards n / 24" strip with the latest three badges and "See all".
- Rewards page (`/rewards`, `AchievementsView`): badges by group, locked ones greyed out with progress.
- Players ranking: a Rewards column.

### Built (notes)

- 27 badges (the table above plus Champion I-III, Solver I-III, Architect I-III tiers). "Clean check" is a solve whose
  score equals its rays (no wrong-check penalty).
- The first time a player is checked, badges from plays made before rewards existed are stored as already seen, so
  nobody gets a flood of banners; the API therefore checks once before and once after each score or new game.
- Extra endpoint `GET /api/v1/achievements/catalog` (every badge, nothing unlocked) for the guest view.
  `GET /api/v1/achievements` is a read: it needs a sign-in but no CSRF header (the web sends none with GET).
- New sound effect "Reward" with a new built-in sound "Sparkle" (C# and JS synths).
- Migration `003_achievements.sql`; the dev stack loads it at first start (`test.sh down` to rebuild an old one).

## 6. Docs and checks

`docs/feature-parity.md` updated per step. `dotnet test BlackBox.slnx`;
`wsl -d Debian -u root -- sh /mnt/e/GIT/blackbox/server/dev/test.sh api` (includes the JS tests).
