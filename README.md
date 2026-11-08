# BlackBox

A modern remake of my 2012 **Black Box** puzzle game for Windows, built with .NET 10 and WPF.

Atoms are hidden in an 8×8 box. Fire rays in from the edges, see where they come out, and work out where the atoms are. Lowest score wins.

## Features

- **Rays** follow the standard Black Box rules: hits, reflections and detours, with numbered and colour-matched ports.
- **Random games** with 3–8 atoms. When you finish one, it is saved to your library so you can replay it.
- **Time mode**: solve the game before the clock runs out (1, 2, 3, 5 or 10 minutes), or play untimed.
- **Game editor**: place atoms by hand, see a live ray preview, and save the game.
- **Game library**: an overview of every game, with filters, play history, a Top 10 and shareable game codes (`XXXX-XXXX-XXXXX`).
- **Players**: several players on one computer. Scores are saved per player.
- **Leaderboards**: a Top 10 per game, sorted by points or by time, plus an overall player ranking.
- **Sound**:
  - A different effect for each event, such as an arrow impact for a hit and a ping-pong sound for a reflection.
  - You can pick a sound for each event or use your own sound files.
  - Background music plays during games.
- **Import from the 2012 version**: games and scores from the old version are imported on first start.
- **Online (opt-in)**: share scores and created games with everyone, see online leaderboards, and play games others made.
  - Each computer registers and must be approved by the administrator.
  - The server checks every score itself.
  - Hosted at https://blackbox5.nrc-gbg.se; see [server/DEPLOY.md](server/DEPLOY.md).

## Build and run

You need the [.NET 10 SDK](https://dotnet.microsoft.com/download) on Windows.

```
dotnet build BlackBox.slnx
dotnet run --project src/BlackBox
dotnet test BlackBox.slnx
```

Your games and settings are stored in `%LOCALAPPDATA%\BlackBox\library.json`. To use a different file, pass `--library <path>`.

## Project layout

| Folder | Contents |
|---|---|
| `src/BlackBox.Core` | Game logic: board, ray tracing, scoring, game codes, library, players and the legacy importer. Has no UI code. |
| `src/BlackBox` | The WPF app (MVVM with CommunityToolkit.Mvvm). Sound is played with NAudio. |
| `src/BlackBox/Sounds` | The arrow impact sound and the background music (`musik/`). Any MP3 in that folder is added to the music. |
| `tests/BlackBox.Core.Tests` | xUnit tests for the core. |
| `server` | Online service (https://blackbox5.nrc-gbg.se) in PHP 8.5 with MariaDB: a signed REST API (`openapi.yaml`), the public leaderboards and the admin web (login with 2FA) and a first-time setup page. See `server/DEPLOY.md`. |
| `legacy` | The original 2012 build (`BlackBox.exe`, VB.NET on .NET Framework 4) and its decompiled source, which this version was rebuilt from. |

## License

MIT. See [LICENSE](LICENSE).
