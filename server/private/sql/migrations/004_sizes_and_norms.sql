-- Migration 4: board sizes and norms for the web game (docs/plan-web-game.md).
--  - Codes of 6x6 to 15x15 boards are 14-22 characters (8x8 codes stay 13): games.code and scores.game_code grow.
--  - games.size: the board (8 = classic, the only size the app plays; the API hides other sizes from apps).
--  - games.type 'Puzzle': premade puzzles (web only, never sent to the app).
--  - The norm (score to beat) and how it was worked out. Booklet norms are copied from the names here and are
--    never overwritten; the others are computed later (admin) or set by hand.

SET NAMES utf8mb4;

ALTER TABLE scores DROP FOREIGN KEY fk_scores_game;
ALTER TABLE games MODIFY code VARCHAR(24) NOT NULL;
ALTER TABLE scores MODIFY game_code VARCHAR(24) NOT NULL;
ALTER TABLE scores ADD CONSTRAINT fk_scores_game FOREIGN KEY (game_code) REFERENCES games (code) ON DELETE CASCADE;

ALTER TABLE games
    MODIFY type ENUM('Random','Created','Puzzle') NOT NULL,
    ADD COLUMN size TINYINT NOT NULL DEFAULT 8 AFTER type,
    ADD COLUMN norm SMALLINT NULL AFTER atoms,              -- score to beat; NULL = none yet
    ADD COLUMN norm_rays SMALLINT NULL AFTER norm,          -- M: fewest rays that settle the layout
    ADD COLUMN difficulty TINYINT NULL AFTER norm_rays,     -- 1 (easy) to 4 (hard)
    ADD COLUMN fair TINYINT(1) NULL AFTER difficulty,       -- 1 = only one layout fits all clues; NULL = not checked
    ADD COLUMN norm_source ENUM('booklet','computed','manual') NULL AFTER fair,
    ADD COLUMN norm_version SMALLINT NULL AFTER norm_source, -- solver version that computed it
    ADD COLUMN norm_at DATETIME(3) NULL AFTER norm_version,
    ADD KEY ix_games_size (size, type, created_at);

-- The 80 booklet games (booklet_games.sql): "Game x - Norm y", uploaded by nobody.
UPDATE games
SET norm = CAST(SUBSTRING_INDEX(name, 'Norm ', -1) AS UNSIGNED), norm_source = 'booklet', norm_at = UTC_TIMESTAMP(3)
WHERE created_by IS NULL AND app_id IS NULL AND size = 8 AND name REGEXP '^Game [0-9]+ - Norm [0-9]+$' AND norm IS NULL;

INSERT INTO schema_version (version, applied_at) VALUES (4, UTC_TIMESTAMP(3));
