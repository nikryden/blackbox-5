# BlackBox

Two clients of the same game plus a server:

- `src/BlackBox` (WPF app) and `src/BlackBox.Core` (game logic, library, online client), tests in `tests/`.
- `server/` (PHP 8.5 + MariaDB): the API, the account pages, the admin, and the web game in `server/public/assets/js`.

**Keep the app and the web game in step.** When a player-visible feature changes in one, use the `feature-parity`
skill (`.claude/skills/feature-parity/SKILL.md`): ask whether the other client should get it, and keep
`docs/feature-parity.md` up to date. Game codes, ray rules and scoring exist in C#, PHP and JavaScript and must
always change together.

Checks: `dotnet test BlackBox.slnx`; `sh server/dev/test.sh api` (in WSL on Windows:
`wsl -d Debian -u root -- sh /mnt/e/GIT/blackbox/server/dev/test.sh api`).
