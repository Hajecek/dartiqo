-- Jednorázově po migrate_ranked_leagues.sql.
-- Každá liga má tři úrovně: III (nejnižší), II a I. Začíná se v Bronzu III.

ALTER TABLE ranked_standings
    ADD COLUMN division TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER tier,
    ADD COLUMN peak_division TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER peak_tier,
    DROP KEY ranked_standings_board_index,
    ADD KEY ranked_standings_board_index (season, tier, division, points);

ALTER TABLE ranked_history
    ADD COLUMN division_before TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER tier_before,
    ADD COLUMN division_after TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER tier_after;
