-- Zprávy: smí ostatní (jen ti, se kterými si hráč píše) vidět, kdy byl naposledy aktivní.
-- Vypnuté = nevidí to ani on u ostatních.
ALTER TABLE social_settings
    ADD COLUMN show_activity TINYINT(1) NOT NULL DEFAULT 1 AFTER allow_reposts;
