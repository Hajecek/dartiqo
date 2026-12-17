-- DARTIQO FANTASY – vlastní logo klubu (obrázek místo emblému).
-- logo_path = schválené logo (vidí ho ostatní), logo_pending_path = nahrané logo, které čeká na kontrolu obsahu.
-- Soubory leží mimo veřejnou složku (storage/fantasy/logos) a vydává je API.
ALTER TABLE fantasy_clubs
    ADD COLUMN logo_path VARCHAR(191) NULL AFTER secondary_color,
    ADD COLUMN logo_pending_path VARCHAR(191) NULL AFTER logo_path;
