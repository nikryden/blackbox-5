-- Migration 2: user accounts, e-mail tokens, app sign-ins and site settings.
-- Run after schema.sql (the admin Settings page and the setup page apply it automatically,
-- or import it with phpMyAdmin). Every migration records itself in schema_version.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS schema_version (
    version     INT          NOT NULL PRIMARY KEY,
    applied_at  DATETIME(3)  NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin;

-- schema.sql is version 1.
INSERT IGNORE INTO schema_version (version, applied_at) VALUES (1, UTC_TIMESTAMP(3));

-- A person with an account. The username is unique ignoring case (unicode_ci collation).
-- Password: Argon2id. 2FA: TOTP secret encrypted with the config secret_key (same as admins).
CREATE TABLE IF NOT EXISTS users (
    id                 CHAR(36)     NOT NULL PRIMARY KEY,
    username           VARCHAR(20)  NOT NULL,
    email              VARCHAR(254) NOT NULL,
    password_hash      VARCHAR(255) NOT NULL,
    email_verified_at  DATETIME(3)  NULL,
    status             ENUM('active','paused','banned') NOT NULL DEFAULT 'active',
    paused_until       DATETIME(3)  NULL,             -- NULL while paused = until further notice
    status_reason      VARCHAR(300) NOT NULL DEFAULT '',
    status_changed_at  DATETIME(3)  NULL,
    status_changed_by  VARCHAR(40)  NULL,
    totp_secret        VARCHAR(255) NULL,
    totp_last_step     BIGINT       NOT NULL DEFAULT 0,
    recovery_codes     TEXT         NULL,             -- JSON array of SHA-256 hashes
    session_epoch      INT          NOT NULL DEFAULT 0, -- raised to sign out every web session
    created_at         DATETIME(3)  NOT NULL,
    created_ip         VARCHAR(45)  NOT NULL DEFAULT '',
    last_login_at      DATETIME(3)  NULL,
    last_login_ip      VARCHAR(45)  NOT NULL DEFAULT '',
    UNIQUE KEY ux_users_username (username),
    UNIQUE KEY ux_users_email (email),
    KEY ix_users_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-time links sent by e-mail. Only the SHA-256 of the token is stored.
CREATE TABLE IF NOT EXISTS user_tokens (
    id          BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id     CHAR(36)     NOT NULL,
    purpose     ENUM('verify_email','reset_password','change_email') NOT NULL,
    token_hash  CHAR(64)     NOT NULL,
    new_email   VARCHAR(254) NULL,
    created_at  DATETIME(3)  NOT NULL,
    expires_at  DATETIME(3)  NOT NULL,
    used_at     DATETIME(3)  NULL,
    UNIQUE KEY ux_user_tokens_hash (token_hash),
    KEY ix_user_tokens_user (user_id, purpose),
    CONSTRAINT fk_user_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A desktop app where a user is signed in. The token only works on requests signed by that app.
CREATE TABLE IF NOT EXISTS user_devices (
    id            BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id       CHAR(36)     NOT NULL,
    app_id        CHAR(36)     NOT NULL,
    token_hash    CHAR(64)     NOT NULL,
    name          VARCHAR(80)  NOT NULL DEFAULT '',
    created_at    DATETIME(3)  NOT NULL,
    last_used_at  DATETIME(3)  NULL,
    last_ip       VARCHAR(45)  NOT NULL DEFAULT '',
    revoked_at    DATETIME(3)  NULL,
    UNIQUE KEY ux_user_devices_token (token_hash),
    KEY ix_user_devices_user (user_id),
    CONSTRAINT fk_user_devices_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_devices_app FOREIGN KEY (app_id) REFERENCES apps (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each user has exactly one player row (its name follows the username). Web players have no app.
-- Removing a user removes their player, and with it their scores (fk_scores_player cascades).
ALTER TABLE players MODIFY app_id CHAR(36) NULL;
ALTER TABLE players ADD COLUMN user_id CHAR(36) NULL AFTER app_id;
ALTER TABLE players ADD UNIQUE KEY ux_players_user (user_id);
ALTER TABLE players ADD CONSTRAINT fk_players_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE;

-- Scores can come from the web (no app). Retries are made safe per player instead of per app,
-- and a user's scores survive when an app is removed.
ALTER TABLE scores DROP FOREIGN KEY fk_scores_app;
ALTER TABLE scores DROP INDEX ux_scores_client;
ALTER TABLE scores MODIFY app_id CHAR(36) NULL;
ALTER TABLE scores ADD COLUMN source ENUM('app','web') NOT NULL DEFAULT 'app' AFTER app_id;
ALTER TABLE scores ADD UNIQUE KEY ux_scores_client (player_id, client_id);
ALTER TABLE scores ADD KEY ix_scores_app (app_id);
ALTER TABLE scores ADD CONSTRAINT fk_scores_app FOREIGN KEY (app_id) REFERENCES apps (id) ON DELETE SET NULL;

-- Site settings the admin can change (see Settings.php for the names and defaults).
CREATE TABLE IF NOT EXISTS settings (
    name        VARCHAR(60)   NOT NULL PRIMARY KEY,
    value       VARCHAR(1000) NOT NULL,
    updated_at  DATETIME(3)   NOT NULL,
    updated_by  VARCHAR(40)   NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- With accounts, a signed-in user is what allows uploads; approving computers becomes optional.
INSERT IGNORE INTO settings (name, value, updated_at, updated_by) VALUES
    ('registration_open', '1', UTC_TIMESTAMP(3), 'migration'),
    ('require_app_approval', '0', UTC_TIMESTAMP(3), 'migration'),
    ('require_user_2fa', '0', UTC_TIMESTAMP(3), 'migration');

INSERT INTO schema_version (version, applied_at) VALUES (2, UTC_TIMESTAMP(3));
