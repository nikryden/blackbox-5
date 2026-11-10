-- Migration 3: rewards (badges) for signed-in players. The rules are in src/Game/Achievements.php; this table
-- only remembers what each player has unlocked and whether they have been shown it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS player_achievements (
    player_id    CHAR(36)     NOT NULL,
    achievement  VARCHAR(32)  NOT NULL,
    unlocked_at  DATETIME(3)  NOT NULL,
    seen_at      DATETIME(3)  NULL,              -- shown to the player (the "Unlocked" banner); NULL = not yet
    PRIMARY KEY (player_id, achievement),
    CONSTRAINT fk_achievements_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- When the player's rewards were first worked out. Rewards found that first time (from plays made before
-- rewards existed) are stored as already seen, so nobody gets a flood of banners.
ALTER TABLE players ADD COLUMN achievements_checked_at DATETIME(3) NULL;

INSERT INTO schema_version (version, applied_at) VALUES (3, UTC_TIMESTAMP(3));
