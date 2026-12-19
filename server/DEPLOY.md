# Deploying BlackBox on one.com

The site runs at **https://blackbox5.nrc-gbg.se**:

| URL | What |
|---|---|
| `/` | The front page: what BlackBox is, with pictures of the game (`assets/landing/`) |
| `/play` | The web game (also `/library`, `/leaderboards`, `/editor`, `/settings`, `/play/<code>`). Leaderboards are public. |
| `/register`, `/login`, `/account` | Player accounts: register (confirmed by e-mail), sign in with 2FA, settings |
| `/admin` | Admin: users, apps, players, games, settings, audit log (password + 2FA) |
| `/api/v1` | REST API for the BlackBox app and the web game (see `openapi.yaml`) |
| `/setup.php` | First-time setup. **Remove it when setup is done.** |

Needs **PHP 8.5** (8.3 or newer works) with `pdo_mysql`, `openssl` and `mbstring`, plus **MariaDB 10.6+**, and a
mailbox for sending e-mail. It needs no Composer packages and no build step.

## 1. Prepare in the one.com control panel

1. **Subdomain:** check that `blackbox5.nrc-gbg.se` exists and has SSL (HTTPS) turned on. one.com gives the subdomain its own folder, usually `httpd.www/blackbox5`.
2. **PHP:** under **Advanced settings → PHP and database settings**, select **PHP 8.5**.
3. **Database:** in the same place, create a MariaDB database. Note the server (e.g. `xxxxx.mysql.service.one.com`), the database name, the user and the password. Leave the database empty; the setup page creates the tables.
4. **E-mail:** create a mailbox on the domain for the site to send from, e.g. `no-reply@nrc-gbg.se`. Note its password.

## 2. Upload the files (SFTP or File Manager)

one.com has a public folder (`httpd.www`) and a private folder next to it (`httpd.private`) that can't be reached from the web:

```
httpd.www/blackbox5/                <- contents of server/public    (index.php, setup.php, .htaccess, assets/)
httpd.www/blackbox5/assets/sounds/  <- contents of src/BlackBox/Sounds (arrow-impact.mp3 and the musik folder)
httpd.private/blackbox/             <- contents of server/private   (bootstrap.php, src/, templates/, sql/)
```

- **The sounds** are not stored twice in the repository: copy `src/BlackBox/Sounds/arrow-impact.mp3` and the
  `src/BlackBox/Sounds/musik` folder into `assets/sounds/`. Any MP3 in `assets/sounds/musik` becomes background music.
- **Don't upload** `private/tests/`; it isn't needed on the server.
- **Or upload the whole `server` folder** into the subdomain's folder (`public/`, `private/` side by side) together
  with `server/.htaccess`. That file serves `public/` at the root of the site, and nothing else can be reached
  (`private/` answers 403). `config.php` must then have `'base_path' => ''`. Don't upload `dev/`.
- **If the subdomain's folder isn't `httpd.www/blackbox5`**, upload the public files to the subdomain's folder instead. `index.php` looks for the private files in `../../httpd.private/blackbox` and `../httpd.private/blackbox`.

## 3. A new site: run the setup page right away

1. Open **https://blackbox5.nrc-gbg.se/**. Because nothing is set up yet, it sends you to `/setup.php`.
2. The page checks the server. Everything should show a green ✓, including "Private folder can be written".
3. Enter the database details from step 1, plus a username and password (at least 12 characters) for your admin account.
4. Press **Set up the database**. The page:
   - connects to the database and checks it is MariaDB 10.6+;
   - creates all the tables (`sql/schema.sql` and every file in `sql/migrations/`);
   - creates your admin account (Argon2id password);
   - writes `httpd.private/blackbox/config.php`, with a new random `secret_key` that encrypts the 2FA secrets.
5. Press **Remove the setup page**. This deletes `setup.php` from the server.

**If the server won't let it save `config.php`,** the page shows the file's contents instead. Save them as `httpd.private/blackbox/config.php` with SFTP, then reload the page.

**Why right away:** until setup is finished, anyone who finds `/setup.php` could fill it in.

## 3b. An existing site: update

1. Back up the database (phpMyAdmin → Export).
2. Upload the new files (step 2). Keep `config.php`. Don't upload `setup.php` again (or remove it after).
3. Sign in to **/admin**. The dashboard says the database needs an update: open **Settings → Database** and press
   **Apply migrations**. (Or import `sql/migrations/002_users.sql` with phpMyAdmin.)
4. Set the e-mail settings (step 5) and check **Settings → Accounts and access**.
5. Web game puzzles: open **Games → Norms** and press **Import puzzles** (it runs `sql/puzzles.sql`; safe to press
   again, played puzzles stay as they are), then **Start** under "Compute missing norms" for the other games.

Until the migration is applied, the site keeps working the old way (the account pages say they are not ready).

## 4. Sign in and turn on two-factor authentication

1. Open **https://blackbox5.nrc-gbg.se/admin** and sign in.
2. Scan the QR code with an authenticator app (Microsoft Authenticator, Google Authenticator, 1Password, …) and enter the code it shows.
3. **Save the 10 recovery codes.** Each one lets you sign in once without your phone.

Keep a copy of `config.php` somewhere safe. If you lose its `secret_key`, every admin and user has to set up 2FA again.

## 5. E-mail

Accounts need e-mail (confirming the address, resetting a password). In **Admin → Settings → E-mail**:

- Send with **SMTP server**: server `send.one.com`, port `465`, encryption **SSL**, the mailbox address as username
  and its password, and the mailbox address as sender.
- Press **Send test e-mail** and check that it arrives (also look in the spam folder).

The password is stored encrypted with `secret_key`. You can also put a `mail` block in `config.php` (see
`config.sample.php`); the admin settings override it.

Check **Site address** in **Admin → Settings**: e-mail links use it (never the address a visitor's browser sent).

## 6. Accounts and the app

- Anyone can create an account at `/register`. Usernames are unique (ignoring case); the account works once the
  e-mail address is confirmed.
- In the BlackBox app: **Settings → Online**, turn it on; the computer registers by itself. Then **Sign in…** for
  each player who should share scores. **Create account** opens the registration page in the browser.
  Players who are not signed in play only on their computer.
- **Admin → Users**: search, statistics per user, and **Pause** (until a date, with a reason), **Ban**, **Remove**,
  confirm the e-mail address, turn off 2FA (lost phone), sign out everywhere.
- **Admin → Settings → Accounts and access**:
  - **Anyone can create an account**: turn off to close registration.
  - **Require two-factor authentication for all users**: users without 2FA must set it up at their next sign-in,
    and the app can't sign them in until they have.
  - **Approve each computer** (the old way): new computers wait on the Apps page, and approved computers may upload
    for players without an account. Leave it off to rely on accounts.
- **Admin → Players**: old players from before accounts can be **linked** to an account (their scores and games move to it).
- **Admin → Settings → Database**: test and switch to another database (needs your password and a 2FA code).
  The tables are created in an empty database and your admin account is copied into it. The data is not copied.
- **Admin → Audit log**: filter, **Export CSV/JSON**, and **remove entries older than a date** (shows the count
  first, needs your password, logs the removal).

## Security summary

- **App requests:** signed with a per-app ECDSA P-256 key (protected with Windows DPAPI), with a timestamp (±5 min)
  and a one-time nonce. A signed-in player's device token is only accepted on requests signed by the app it was
  issued to, and is stored DPAPI-protected too.
- **Web requests:** session cookie (`__Host-`, HttpOnly, SameSite=Lax) plus a CSRF token on every change.
- **Changes need a user** who has confirmed their e-mail and is not paused or banned. A user only plays as
  themselves, and only the creator of a game can rename or delete it.
- **Scores:** the server recalculates every score from the rays and guesses with the same rules as the game, and
  rejects impossible plays or times.
- **Passwords:** Argon2id. **2FA:** TOTP with single-use recovery codes, secrets encrypted with `secret_key`.
  A new password signs out every other browser and app. E-mail links are single-use and expire.
- **Sign-in protection:** rate limits per IP and per account, same answer for unknown users, same reply whether an
  e-mail address is registered or not.
- **Pages:** strict Content-Security-Policy (no inline scripts), HSTS. All queries use prepared statements.
- **Admin:** password + 2FA, sessions time out (30 min idle, 12 h maximum), CSRF tokens, every action in the audit log.
- **Setup page:** HTTPS only, form token, locks itself once `config.php` exists, deletes itself on request.

## Local testing

The dev stack is Docker Compose (PHP 8.5 + Apache, MariaDB, Mailpit). On Windows it runs in WSL (Debian with
`docker.io`); Docker Desktop works too.

```
sh server/dev/test.sh          # PHP lint, JavaScript syntax, JS game core vs the C# fixtures, PHP unit tests
sh server/dev/test.sh api      # also starts the stack and runs the API, account and admin tests (EMPTIES the dev database)
sh server/dev/test.sh down     # stops the stack and deletes its database
```

On Windows: `wsl -d Debian -u root -- sh /mnt/e/GIT/blackbox/server/dev/test.sh api`.

With the stack running: the game is at `http://localhost:8088/`, the admin at `http://localhost:8088/admin`, and every
e-mail the site sends shows up in Mailpit at `http://localhost:8025/`. The stack mounts `src/BlackBox/Sounds` as
`assets/sounds`.

The C# app can be tested against it: `BLACKBOX_TEST_SERVER=http://127.0.0.1:8088 BLACKBOX_TEST_LOGIN=<user>
BLACKBOX_TEST_PASSWORD=<password> dotnet test BlackBox.slnx` (a confirmed account without 2FA).

The front page pictures in `public/assets/landing/` are screenshots of the real game: with the stack running, make
them again with `dev/make-screenshots.mjs` (the command is at the top of the file).

`dev/make-fixtures.cs` regenerates `private/tests/fixtures.json` from the C# game rules; the PHP and JavaScript
copies of the rules are tested against it.

Without Docker: run PHP 8.5 and MariaDB yourself, see `dev/config.local.php` and `dev/router.php`, apply
`private/sql/schema.sql` and the migrations, and run `php server/private/tests/run.php http://127.0.0.1:8088`.
