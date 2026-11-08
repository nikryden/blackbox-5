# Deploying the BlackBox online service on one.com

The service runs at **https://blackbox5.nrc-gbg.se**:

| URL | What |
|---|---|
| `/` | Public leaderboards (read-only) |
| `/admin` | Admin: approve apps, manage keys, players, games and scores (password + 2FA) |
| `/api/v1` | REST API for the BlackBox app (see `openapi.yaml`) |
| `/setup.php` | First-time setup. **Remove it when setup is done.** |

Needs **PHP 8.5** (8.3 or newer works) with `pdo_mysql` and `openssl`, plus **MariaDB 10.6+**. It needs no Composer packages.

## 1. Prepare in the one.com control panel

1. **Subdomain:** check that `blackbox5.nrc-gbg.se` exists and has SSL (HTTPS) turned on. one.com gives the subdomain its own folder, usually `httpd.www/blackbox5`.
2. **PHP:** under **Advanced settings → PHP and database settings**, select **PHP 8.5**.
3. **Database:** in the same place, create a MariaDB database. Note the server (e.g. `xxxxx.mysql.service.one.com`), the database name, the user and the password. Leave the database empty; the setup page creates the tables.

## 2. Upload the files (SFTP or File Manager)

one.com has a public folder (`httpd.www`) and a private folder next to it (`httpd.private`) that can't be reached from the web:

```
httpd.www/blackbox5/        <- contents of server/public    (index.php, setup.php, .htaccess, assets/)
httpd.private/blackbox/     <- contents of server/private   (bootstrap.php, src/, templates/, sql/)
```

- **Don't upload** `private/tests/`; it isn't needed on the server.
- **If the subdomain's folder isn't `httpd.www/blackbox5`**, upload the public files to the subdomain's folder instead. `index.php` looks for the private files in `../../httpd.private/blackbox` and `../httpd.private/blackbox`.

## 3. Run the setup page right away

1. Open **https://blackbox5.nrc-gbg.se/**. Because nothing is set up yet, it sends you to `/setup.php`.
2. The page checks the server. Everything should show a green ✓, including "Private folder can be written".
3. Enter the database details from step 1, plus a username and password (at least 12 characters) for your admin account.
4. Press **Set up the database**. The page:
   - connects to the database and checks it is MariaDB 10.6+;
   - creates all the tables;
   - creates your admin account (Argon2id password);
   - writes `httpd.private/blackbox/config.php`, with a new random `secret_key` that encrypts the 2FA secrets.
5. Press **Remove the setup page**. This deletes `setup.php` from the server.
   - It can't run again anyway once `config.php` exists, but it shouldn't stay on the server.
   - If it is ever left behind, the admin web shows a red warning with a **Remove setup page** button.

**If the server won't let it save `config.php`,** the page shows the file's contents instead. Save them as `httpd.private/blackbox/config.php` with SFTP, then reload the page.

**Why right away:** until setup is finished, anyone who finds `/setup.php` could fill it in. Run it as soon as you have uploaded the files. If it ever says "Already set up" when you didn't do it, delete `config.php` and the database tables, and start again.

## 4. Sign in and turn on two-factor authentication

1. Open **https://blackbox5.nrc-gbg.se/admin** and sign in.
2. Scan the QR code with an authenticator app (Microsoft Authenticator, Google Authenticator, 1Password, …) and enter the code it shows.
3. **Save the 10 recovery codes.** Each one lets you sign in once without your phone.

Keep a copy of `config.php` somewhere safe. If you lose its `secret_key`, every admin has to set up 2FA again.

## 5. Approve apps

1. In BlackBox, go to **Settings → Online**, turn it on and press **Register this computer**. The default server is `https://blackbox5.nrc-gbg.se`.
2. The app appears under **Admin → Apps** as *waiting*. Press **Approve**.
3. The app's scores and games now sync.

On the Apps page you can also:
- **Revoke access:** for example, for a lost computer.
- **Allow new key:** if Windows was reinstalled. The app presses **New key…**, registers again, and you approve it again.
- **Add notes:** for example, whose computer it is.

## Security summary

- **App requests:**
  - Signed with a per-app ECDSA P-256 key. The private key never leaves the PC, where it is protected with Windows DPAPI.
  - Each request has a timestamp (±5 min) and a one-time nonce, so it can't be replayed.
  - Every change also checks that the app owns the player.
  - Only the player who created a game can rename or delete it.
- **Scores:** the server recalculates every score from the rays and guesses with the same rules as the game, and rejects impossible plays or times.
- **Admin sign-in:**
  - Argon2id passwords and TOTP 2FA (the secrets are encrypted with `secret_key`).
  - Single-use recovery codes, login rate limits and session timeouts (30 min idle, 12 h maximum).
  - CSRF tokens and an audit log of every action.
- **Pages and queries:** strict Content-Security-Policy, HSTS and no inline scripts. All queries use prepared statements.
- **Rate limits:** apply to registrations, API calls, scores and logins.
- **Setup page:**
  - Only works over HTTPS, and has a form token.
  - Locks itself once `config.php` exists, and deletes itself on request.
  - `config.php` is written outside the web folder with owner-only permissions.

## Local testing

Without Docker: run the portable PHP 8.5 and MariaDB, see `dev/config.local.php` and `dev/router.php`:

```
mariadbd --datadir=... --port=3307            # import private/sql/schema.sql into database "blackbox"
php -S 127.0.0.1:8088 server/dev/router.php   # http://127.0.0.1:8088/
php server/private/tests/run.php http://127.0.0.1:8088   # API + admin tests; EMPTIES the dev database
```

The setup page tests need a second server started with `BLACKBOX_CONFIG` (a config path that doesn't exist yet) and `BLACKBOX_PUBLIC` (a copy of the public folder), plus an empty database:

```
php server/private/tests/run.php - http://127.0.0.1:8090 <config path> <public copy> <db host> <port> <db> <user> <password>
```

With Docker: `docker compose -f server/dev/docker-compose.yml up -d --build`, then open `http://localhost:8088/`.

`dev/make-fixtures.cs` regenerates `private/tests/fixtures.json` from the C# game rules, so the PHP copy of the rules can be compared with the C# originals.
