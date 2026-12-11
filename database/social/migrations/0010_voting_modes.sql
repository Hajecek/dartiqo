-- Společný základ hlasování: anketa, This or That a kvíz sdílí tabulky anket.
-- Stávající ankety zůstávají mode = 'poll'. closes_at NULL = hlasování bez konce.
ALTER TABLE social_polls
    ADD COLUMN mode ENUM('poll', 'this_or_that', 'quiz') NOT NULL DEFAULT 'poll' AFTER post_id,
    ADD COLUMN correct_option_id BIGINT UNSIGNED NULL,
    ADD COLUMN explanation VARCHAR(280) NULL,
    MODIFY closes_at DATETIME NULL;

-- Fotka možnosti je médium téhož příspěvku.
ALTER TABLE social_poll_options
    ADD COLUMN media_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT social_poll_options_media_fk FOREIGN KEY (media_id) REFERENCES social_post_media (id) ON DELETE SET NULL;
