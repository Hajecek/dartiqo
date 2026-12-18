-- WDF žebříčky se počítají na body, ne na peníze: body nesmí skončit ve sloupci s librami.
ALTER TABLE pro_player_rankings ADD COLUMN points INT UNSIGNED NULL AFTER amount_gbp;
