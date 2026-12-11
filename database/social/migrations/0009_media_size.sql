-- Velikost uložených souborů média (soubor + náhled videa) kvůli dennímu limitu nahrávání.
-- Starší řádky zůstávají NULL a do limitu se počítají jako 0.
ALTER TABLE social_post_media
    ADD COLUMN size_bytes BIGINT UNSIGNED NULL;
