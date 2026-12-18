-- BlackBox: the 80 games from the original game booklet ("Game Solutions", pages 19-24).
-- Each game is named "Game x - Norm y"; the norm is the score to beat to finish the game.
-- The comment after each row lists the atoms (A1 = top-left, letters are columns, numbers rows).
-- Safe to run more than once: existing codes keep their row, only the name is updated.
-- Needs migration 4 (norm columns): the norm is copied from the name, as that migration does.

SET @now = UTC_TIMESTAMP(3);

INSERT INTO games (code, name, type, atoms, created_by, app_id, created_at, updated_at) VALUES
    ('6RBAYD72Q2NBT', 'Game 1 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- C3 F3 C6 G7
    ('1K4KX8643CJFQ', 'Game 2 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- D2 H4 E5 B7
    ('3MTN0E70PH44P', 'Game 3 - Norm 8', 'Created', 4, NULL, NULL, @now, @now),  -- C2 G3 B6 F7
    ('1M93H58MXK014', 'Game 4 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- D3 F4 H4 D5
    ('ACYCCHR5K9JTW', 'Game 5 - Norm 9', 'Created', 4, NULL, NULL, @now, @now),  -- C3 G3 B6 D7
    ('9R8RNCGF1M5Y7', 'Game 6 - Norm 15', 'Created', 4, NULL, NULL, @now, @now),  -- G2 G6 C7 G7
    ('D7Z9CAVTDJHKJ', 'Game 7 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- G2 C3 E4 E7
    ('6B81KRMPNTN9D', 'Game 8 - Norm 16', 'Created', 4, NULL, NULL, @now, @now),  -- B6 G6 B7 G7
    ('CN5WJAKGWM46G', 'Game 9 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- C1 B2 A3 H8
    ('8679SQKVSQH34', 'Game 10 - Norm 17', 'Created', 4, NULL, NULL, @now, @now),  -- A1 H2 C3 B8
    ('57QYAMFDBC752', 'Game 11 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- G1 G3 G5 G7
    ('5J9RXQEYWA1VF', 'Game 12 - Norm 9', 'Created', 4, NULL, NULL, @now, @now),  -- F2 D5 G6 C7
    ('9P02QYZREDGS7', 'Game 13 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- D3 H5 F6 H8
    ('AHFKK2H2S1YQ2', 'Game 14 - Norm 10', 'Created', 4, NULL, NULL, @now, @now),  -- B4 G5 B6 G7
    ('6Q9DY0NXDKB2Z', 'Game 15 - Norm 10', 'Created', 4, NULL, NULL, @now, @now),  -- A5 B6 C7 D8
    ('1YR52WG8PGXYX', 'Game 16 - Norm 16', 'Created', 4, NULL, NULL, @now, @now),  -- C1 G3 B7 G7
    ('37XGQB84BRAYS', 'Game 17 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- F5 D6 H6 C8
    ('8X1ZQ5P6J5GEW', 'Game 18 - Norm 14', 'Created', 4, NULL, NULL, @now, @now),  -- D1 F6 B8 F8
    ('BCMCJ11T50924', 'Game 19 - Norm 12', 'Created', 4, NULL, NULL, @now, @now),  -- C1 H1 D2 F2
    ('C5AMDF98NCKCR', 'Game 20 - Norm 17', 'Created', 4, NULL, NULL, @now, @now),  -- A1 F1 B8 H8
    ('7EM8T1J3Z1HWW', 'Game 21 - Norm 12', 'Created', 4, NULL, NULL, @now, @now),  -- C3 G3 E7 F7
    ('0S6CHTCGCFN4W', 'Game 22 - Norm 14', 'Created', 4, NULL, NULL, @now, @now),  -- D1 B6 F6 G8
    ('B2QXVGH9GVJYJ', 'Game 23 - Norm 10', 'Created', 4, NULL, NULL, @now, @now),  -- A1 F6 G6 F7
    ('7HG5GVMQ167CE', 'Game 24 - Norm 9', 'Created', 4, NULL, NULL, @now, @now),  -- C1 D3 F5 H6
    ('FW2BV000VJN79', 'Game 25 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- B2 F4 F5 B7
    ('8AR78RBTKZSNJ', 'Game 26 - Norm 10', 'Created', 4, NULL, NULL, @now, @now),  -- C2 F4 G5 E7
    ('3C1RZA6P4NAPP', 'Game 27 - Norm 15', 'Created', 4, NULL, NULL, @now, @now),  -- D1 F1 D4 E4
    ('930PN3QBHP9AF', 'Game 28 - Norm 16', 'Created', 4, NULL, NULL, @now, @now),  -- H2 C4 H6 C8
    ('4X0WGAK3TS5BJ', 'Game 29 - Norm 14', 'Created', 4, NULL, NULL, @now, @now),  -- A5 D5 B7 D7
    ('3XY0H68HJR19S', 'Game 30 - Norm 18', 'Created', 4, NULL, NULL, @now, @now),  -- H2 H6 H7 H8
    ('6J09VR4M859JD', 'Game 31 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- D2 F2 F5 H5
    ('85QQYQG7DMK4Z', 'Game 32 - Norm 16', 'Created', 4, NULL, NULL, @now, @now),  -- A5 F6 G6 H6
    ('5MT7QM0BA9K20', 'Game 33 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- A1 D1 D2 C3
    ('27790HCK0QX53', 'Game 34 - Norm 12', 'Created', 4, NULL, NULL, @now, @now),  -- G2 G3 F4 F7
    ('364RTFQ6SNCVF', 'Game 35 - Norm 10', 'Created', 4, NULL, NULL, @now, @now),  -- E1 A4 H5 D8
    ('0FR3WG0YKQDW3', 'Game 36 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- G1 G2 H3 F4
    ('4P09M3361HYRY', 'Game 37 - Norm 9', 'Created', 4, NULL, NULL, @now, @now),  -- A1 C2 E3 G6
    ('843147XEYSSKD', 'Game 38 - Norm 17', 'Created', 4, NULL, NULL, @now, @now),  -- D8 E8 F8 G8
    ('7QWDMPZ451NRG', 'Game 39 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- F2 G5 B6 G8
    ('E0BP4C3FTDJ4Z', 'Game 40 - Norm 16', 'Created', 4, NULL, NULL, @now, @now),  -- A5 H6 A7 H8
    ('2BVB96V2ZFJX1', 'Game 41 - Norm 8', 'Created', 4, NULL, NULL, @now, @now),  -- E2 C4 F4 E7
    ('3CFERVZWT4SMC', 'Game 42 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- H4 G5 E7 D8
    ('97HT5QMGKN1YP', 'Game 43 - Norm 14', 'Created', 4, NULL, NULL, @now, @now),  -- A3 F3 H6 B8
    ('7BNS46DXBPZAT', 'Game 44 - Norm 17', 'Created', 4, NULL, NULL, @now, @now),  -- F1 H1 F2 H2
    ('17A7F5WV5SWHK', 'Game 45 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- G2 G3 F7 F8
    ('3QYB39RCRJ0YZ', 'Game 46 - Norm 10', 'Created', 4, NULL, NULL, @now, @now),  -- E2 F2 B4 G5
    ('8X5H6S8N5V6XT', 'Game 47 - Norm 9', 'Created', 4, NULL, NULL, @now, @now),  -- G2 D5 F7 A8
    ('AWETCR0QKH5AY', 'Game 48 - Norm 8', 'Created', 4, NULL, NULL, @now, @now),  -- C3 D4 E5 F6
    ('EWKCTT3N2RVAT', 'Game 49 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- B1 D1 G1 D4
    ('8HPVGZZK7BKT1', 'Game 50 - Norm 8', 'Created', 4, NULL, NULL, @now, @now),  -- E3 A4 G5 D7
    ('3X9SYNKJ6K36W', 'Game 51 - Norm 17', 'Created', 4, NULL, NULL, @now, @now),  -- C2 G2 A8 G8
    ('2D9P1SZ350Z9P', 'Game 52 - Norm 14', 'Created', 4, NULL, NULL, @now, @now),  -- D4 E4 D5 E5
    ('DPSM4RP235KC3', 'Game 53 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- G3 C5 E6 F8
    ('23TM6EHZR5PY0', 'Game 54 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- G1 A3 G4 B8
    ('D888H6FZSVXYD', 'Game 55 - Norm 15', 'Created', 4, NULL, NULL, @now, @now),  -- E2 G4 H4 E7
    ('41CTGKTPN5CF6', 'Game 56 - Norm 16', 'Created', 4, NULL, NULL, @now, @now),  -- G1 H1 A7 A8
    ('6PZDYPF3BB77T', 'Game 57 - Norm 16', 'Created', 4, NULL, NULL, @now, @now),  -- A1 H1 A8 H8
    ('DVY1E5TEGB04Y', 'Game 58 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- B1 B3 D3 C6
    ('6Q5SW29NN33EY', 'Game 59 - Norm 10', 'Created', 4, NULL, NULL, @now, @now),  -- D1 B3 F3 D5
    ('8YDFA30GKB3KD', 'Game 60 - Norm 15', 'Created', 4, NULL, NULL, @now, @now),  -- G6 G7 H7 G8
    ('EG58GK49FGTHV', 'Game 61 - Norm 17', 'Created', 4, NULL, NULL, @now, @now),  -- B1 H1 A8 F8
    ('97GEJ3YVTPM6S', 'Game 62 - Norm 16', 'Created', 4, NULL, NULL, @now, @now),  -- B2 H2 A8 F8
    ('515X210Z46GPA', 'Game 63 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- D2 G4 B8 E8
    ('C3JAQMSWC32DN', 'Game 64 - Norm 9', 'Created', 4, NULL, NULL, @now, @now),  -- F4 G5 H6 C8
    ('3QX517BVPK8CN', 'Game 65 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- G3 D4 E4 F4
    ('DBY72X9325P87', 'Game 66 - Norm 15', 'Created', 4, NULL, NULL, @now, @now),  -- C4 D4 A7 F7
    ('3YZWJKWTJJTHT', 'Game 67 - Norm 11', 'Created', 4, NULL, NULL, @now, @now),  -- G2 E3 B7 E7
    ('09D6X2YD1RH6Y', 'Game 68 - Norm 17', 'Created', 4, NULL, NULL, @now, @now),  -- G1 F6 A7 H8
    ('FEMDHGTA3N91Q', 'Game 69 - Norm 13', 'Created', 4, NULL, NULL, @now, @now),  -- E5 E6 D7 F7
    ('B6H86ZV7G48VY', 'Game 70 - Norm 17', 'Created', 4, NULL, NULL, @now, @now),  -- A1 H2 A7 H8
    ('4A3V4CNQFQ77D', 'Game 71 - Norm 16', 'Created', 5, NULL, NULL, @now, @now),  -- D2 H4 B6 G6 C7
    ('BJ0W351JNSKE8', 'Game 72 - Norm 15', 'Created', 5, NULL, NULL, @now, @now),  -- H1 H2 H4 H6 H8
    ('3BCSZTQV33MJK', 'Game 73 - Norm 13', 'Created', 5, NULL, NULL, @now, @now),  -- C2 D2 C3 D3 D7
    ('532RR89BJ3GEX', 'Game 74 - Norm 15', 'Created', 5, NULL, NULL, @now, @now),  -- G4 H5 G6 C7 B8
    ('3E1DHXX4X6GFX', 'Game 75 - Norm 14', 'Created', 5, NULL, NULL, @now, @now),  -- B1 C3 F3 A5 H5
    ('2GT5006KTFZ85', 'Game 76 - Norm 15', 'Created', 5, NULL, NULL, @now, @now),  -- C1 G1 A7 E7 E8
    ('566C7BMHH0K7M', 'Game 77 - Norm 18', 'Created', 5, NULL, NULL, @now, @now),  -- D3 C4 B5 F5 G6
    ('3CECCSRHWZAQJ', 'Game 78 - Norm 12', 'Created', 5, NULL, NULL, @now, @now),  -- C1 F3 F4 A6 C6
    ('A1A1AXRY5ND1X', 'Game 79 - Norm 17', 'Created', 5, NULL, NULL, @now, @now),  -- H1 G2 C4 E7 D8
    ('0MHKRFS5RJNWB', 'Game 80 - Norm 17', 'Created', 5, NULL, NULL, @now, @now)  -- C1 F1 F5 A8 E8
ON DUPLICATE KEY UPDATE name = VALUES(name), updated_at = VALUES(updated_at);

UPDATE games
SET norm = CAST(SUBSTRING_INDEX(name, 'Norm ', -1) AS UNSIGNED), norm_source = 'booklet', norm_at = @now
WHERE created_by IS NULL AND app_id IS NULL AND size = 8 AND name REGEXP '^Game [0-9]+ - Norm [0-9]+$'
    AND (norm_source IS NULL OR norm_source = 'booklet');
