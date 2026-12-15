-- Zprávy: odpověď (citace), úprava do 15 min s historií, smazání jen pro mě a „změněno od“ pro polling.
ALTER TABLE social_messages
    -- citovaná zpráva ze stejné konverzace
    ADD COLUMN reply_to_id BIGINT UNSIGNED NULL AFTER body,
    -- poslední úprava autorem
    ADD COLUMN edited_at DATETIME NULL AFTER reply_to_id,
    -- poslední změna starší zprávy (úprava, smazání, moderace, změna citované zprávy); polling `changed_since`
    ADD COLUMN updated_at DATETIME(3) NULL AFTER created_at,
    ADD KEY social_messages_updated_index (conversation_id, updated_at),
    ADD KEY social_messages_reply_index (reply_to_id);

-- Předchozí znění upravených zpráv (vidí jen moderátor).
CREATE TABLE IF NOT EXISTS social_message_edits (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    message_id BIGINT UNSIGNED NOT NULL,
    -- znění před úpravou
    body TEXT NOT NULL,
    edited_at DATETIME NOT NULL,

    PRIMARY KEY (id),
    KEY social_message_edits_message_index (message_id, id),
    CONSTRAINT social_message_edits_message_fk FOREIGN KEY (message_id) REFERENCES social_messages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zprávy smazané jen pro jednoho hráče (druhý je dál vidí).
CREATE TABLE IF NOT EXISTS social_message_hidden (
    user_id BIGINT UNSIGNED NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (user_id, message_id),
    KEY social_message_hidden_message_index (message_id),
    CONSTRAINT social_message_hidden_message_fk FOREIGN KEY (message_id) REFERENCES social_messages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
