-- Ochrana proti dvojímu založení kariéry (dvojklik, opakovaný požadavek z mobilu).
ALTER TABLE career_saves
    ADD COLUMN creation_key VARCHAR(80) NULL AFTER public_id,
    ADD UNIQUE KEY career_saves_creation_unique (user_id, creation_key);
