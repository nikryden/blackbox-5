-- BlackBox online service: MariaDB 10.6+ schema (all times are UTC).
-- Import once with phpMyAdmin (one.com) or: mariadb -u USER -p DBNAME < schema.sql
-- This is schema version 1. Then apply migrations/NNN_*.sql in order (the admin Settings page does this).

SET NAMES utf8mb4;

-- An installed copy of the BlackBox app. It signs every request with its private key;
-- the server stores the public key. New apps start as 'pending' until an admin approves them.
CREATE TABLE IF NOT EXISTS apps (
    id               CHAR(36)     NOT NULL PRIMARY KEY,
    name             VARCHAR(80)  NOT NULL,
    machine          VARCHAR(80)  NOT NULL DEFAULT '',
    app_version      VARCHAR(20)  NOT NULL DEFAULT '',
    public_key       TEXT         NOT NULL,          -- PEM (SubjectPublicKeyInfo, ECDSA P-256); '' = may register a new key
    key_fingerprint  CHAR(64)     NOT NULL DEFAULT '', -- SHA-256 of the DER key, hex
    status           ENUM('pending','approved','rejected','revoked') NOT NULL DEFAULT 'pending',
    notes            VARCHAR(500) NOT NULL DEFAULT '',
    registered_ip    VARCHAR(45)  NOT NULL DEFAULT '',
    created_at       DATETIME(3)  NOT NULL,
    decided_at       DATETIME(3)  NULL,
    decided_by       VARCHAR(40)  NULL,
    last_seen_at     DATETIME(3)  NULL,
    KEY ix_apps_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A player profile in an app. The id is a GUID created by the app.
CREATE TABLE IF NOT EXISTS players (
    id          CHAR(36)    NOT NULL PRIMARY KEY,
    app_id      CHAR(36)    NOT NULL,
    name        VARCHAR(40) NOT NULL,
    created_at  DATETIME(3) NOT NULL,
    updated_at  DATETIME(3) NOT NULL,
    KEY ix_players_app (app_id),
    KEY ix_players_name (name),
    CONSTRAINT fk_players_app FOREIGN KEY (app_id) REFERENCES apps (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A game (atom layout), identified by its 13-character game code. Only the creator may rename or delete it.
CREATE TABLE IF NOT EXISTS games (
    code        CHAR(13)    NOT NULL PRIMARY KEY,
    name        VARCHAR(60) NOT NULL,
    type        ENUM('Random','Created') NOT NULL,
    atoms       TINYINT     NOT NULL,
    created_by  CHAR(36)    NULL,                    -- player; NULL if that player was deleted
    app_id      CHAR(36)    NULL,                    -- app that uploaded it
    created_at  DATETIME(3) NOT NULL,
    updated_at  DATETIME(3) NOT NULL,
    KEY ix_games_type (type, created_at),
    KEY ix_games_creator (created_by),
    KEY ix_games_name (name),
    CONSTRAINT fk_games_player FOREIGN KEY (created_by) REFERENCES players (id) ON DELETE SET NULL,
    CONSTRAINT fk_games_app FOREIGN KEY (app_id) REFERENCES apps (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One finished play. The score is calculated by the server from the rays and guesses.
CREATE TABLE IF NOT EXISTS scores (
    id               BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
    game_code        CHAR(13)     NOT NULL,
    player_id        CHAR(36)     NOT NULL,
    app_id           CHAR(36)     NOT NULL,
    client_id        CHAR(36)     NOT NULL,          -- GUID from the app; makes retries safe
    outcome          ENUM('Solved','Failed','TimedOut','GaveUp') NOT NULL,
    score            INT          NOT NULL,
    game_time_ms     INT          NOT NULL,
    time_limit_s     INT          NULL,
    rays_fired       SMALLINT     NOT NULL,
    rays             VARCHAR(200) NOT NULL,          -- fired ports, e.g. "2,17,30"
    guesses          VARCHAR(100) NOT NULL,          -- e.g. "B2,F7"
    played_at        DATETIME(3)  NULL,              -- as reported by the app
    added_at         DATETIME(3)  NOT NULL,          -- server time
    UNIQUE KEY ux_scores_client (app_id, client_id),
    KEY ix_scores_points (game_code, outcome, score, game_time_ms),
    KEY ix_scores_time (game_code, outcome, game_time_ms, score),
    KEY ix_scores_player (player_id),
    KEY ix_scores_added (added_at),
    CONSTRAINT fk_scores_game FOREIGN KEY (game_code) REFERENCES games (code) ON DELETE CASCADE,
    CONSTRAINT fk_scores_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE,
    CONSTRAINT fk_scores_app FOREIGN KEY (app_id) REFERENCES apps (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Administrators of the web site. Password: Argon2id. 2FA: TOTP (secret encrypted with the config secret_key).
CREATE TABLE IF NOT EXISTS admins (
    id                    INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username              VARCHAR(40)  NOT NULL,
    password_hash         VARCHAR(255) NOT NULL,
    totp_secret           VARCHAR(255) NULL,
    totp_last_step        BIGINT       NOT NULL DEFAULT 0,
    recovery_codes        TEXT         NULL,         -- JSON array of SHA-256 hashes
    is_active             TINYINT(1)   NOT NULL DEFAULT 1,
    must_change_password  TINYINT(1)   NOT NULL DEFAULT 0,
    created_at            DATETIME(3)  NOT NULL,
    last_login_at         DATETIME(3)  NULL,
    UNIQUE KEY ux_admins_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Request nonces seen in the last minutes (replay protection).
CREATE TABLE IF NOT EXISTS nonces (
    app_id      CHAR(36)    NOT NULL,
    nonce       VARCHAR(64) NOT NULL,
    created_at  DATETIME    NOT NULL,
    PRIMARY KEY (app_id, nonce),
    KEY ix_nonces_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin;

-- Fixed-window rate limit counters.
CREATE TABLE IF NOT EXISTS rate_limits (
    bucket        VARCHAR(160) NOT NULL PRIMARY KEY,
    window_start  INT          NOT NULL,
    hits          INT          NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Everything an admin does, plus app registrations.
CREATE TABLE IF NOT EXISTS audit_log (
    id       BIGINT        NOT NULL AUTO_INCREMENT PRIMARY KEY,
    at       DATETIME(3)   NOT NULL,
    actor    VARCHAR(80)   NOT NULL,
    action   VARCHAR(60)   NOT NULL,
    target   VARCHAR(120)  NOT NULL DEFAULT '',
    details  VARCHAR(1000) NOT NULL DEFAULT '',
    ip       VARCHAR(45)   NOT NULL DEFAULT '',
    KEY ix_audit_at (at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
