-- Smart Message Cards: delší názvy typů (dart_challenge, match_result, player_statistics, …)
-- a Dart Battle – výzva k online zápasu poslaná zprávou.
ALTER TABLE social_messages
    MODIFY kind VARCHAR(32) NOT NULL DEFAULT 'text';

CREATE TABLE IF NOT EXISTS social_battles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    -- zpráva s kartou výzvy (doplní se hned po vložení zprávy)
    message_id BIGINT UNSIGNED NULL,
    -- users.id v hlavní DB
    challenger_id BIGINT UNSIGNED NOT NULL,
    opponent_id BIGINT UNSIGNED NOT NULL,
    -- autor + client_id zprávy: opakované odeslání nezaloží druhou výzvu
    client_key VARCHAR(96) NOT NULL,
    -- pravidla online X01 (OnlineX01::lobby): startingScore, outRule, format, legsToWin, setsToWin
    rules JSON NOT NULL,
    status ENUM('pending', 'accepted', 'declined', 'cancelled', 'scheduled', 'in_progress', 'completed', 'expired') NOT NULL DEFAULT 'pending',
    -- „low:high“, dokud výzva běží (pending/accepted/scheduled/in_progress), jinak NULL: dvojice má nejvýš jednu otevřenou
    open_key VARCHAR(48) NULL,
    scheduled_at DATETIME NULL,
    expires_at DATETIME NOT NULL,
    reminded_at DATETIME NULL,
    -- online zápas (matches.public_id v hlavní DB) a pozvánka soupeře do jeho lobby
    match_public_id CHAR(24) NULL,
    -- kdo založil lobby (hostitel); druhý hráč vstupuje pozvánkou invite_id
    host_id BIGINT UNSIGNED NULL,
    invite_id BIGINT UNSIGNED NULL,
    winner_id BIGINT UNSIGNED NULL,
    -- souhrn výsledku spočítaný serverem z logu zápasu
    result JSON NULL,
    result_message_id BIGINT UNSIGNED NULL,
    rematch_of BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),

    PRIMARY KEY (id),
    UNIQUE KEY social_battles_uuid_unique (uuid),
    UNIQUE KEY social_battles_client_unique (client_key),
    UNIQUE KEY social_battles_open_unique (open_key),
    UNIQUE KEY social_battles_match_unique (match_public_id),
    KEY social_battles_conversation_index (conversation_id, status, id),
    KEY social_battles_expiry_index (status, expires_at),
    KEY social_battles_schedule_index (status, scheduled_at),
    CONSTRAINT social_battles_conversation_fk FOREIGN KEY (conversation_id) REFERENCES social_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
