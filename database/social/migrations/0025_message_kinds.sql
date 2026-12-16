-- Zprávy s přílohou: fotka, video, pozvánka do online zápasu, úspěch a výsledek zápasu.
ALTER TABLE social_messages
    -- text | photo | video | invite | achievement | match
    ADD COLUMN kind VARCHAR(16) NOT NULL DEFAULT 'text' AFTER client_id,
    -- údaje přílohy (JSON): cesty k médiím, id pozvánky, snímek úspěchu nebo zápasu; u textu NULL
    ADD COLUMN attachment TEXT NULL AFTER body;
