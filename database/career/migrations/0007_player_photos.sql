-- Fotky skutečných hráčů PDC z Wikimedia Commons (jen volné licence). Fiktivní hráči fotky nemají.
ALTER TABLE pdc_players
    ADD COLUMN photo_url VARCHAR(600) NULL AFTER hand,
    ADD COLUMN photo_page_url VARCHAR(600) NULL AFTER photo_url,
    ADD COLUMN photo_author VARCHAR(255) NULL AFTER photo_page_url,
    ADD COLUMN photo_license VARCHAR(80) NULL AFTER photo_author,
    ADD COLUMN photo_license_url VARCHAR(600) NULL AFTER photo_license,
    ADD COLUMN photo_checked_at DATETIME NULL AFTER photo_license_url;
