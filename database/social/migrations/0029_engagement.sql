-- Fáze 2 zpráv: Daily Duel, Dart Streak, reakce na zprávy a efekty zpráv.

-- Efekt zprávy zvolený odesílatelem (180, bullseye, game_shot, nine_darter, personal_record).
ALTER TABLE social_messages
    ADD COLUMN effect VARCHAR(24) NULL AFTER attachment;

-- Hráč si může vypnout push o společné sérii (milníky) v konkrétní konverzaci.
ALTER TABLE social_conversation_members
    ADD COLUMN streak_notifications TINYINT(1) NOT NULL DEFAULT 1 AFTER muted;

-- Jedna reakce hráče na zprávu (emoji nebo šipkařská reakce); nová reakce tu starou nahradí.
CREATE TABLE IF NOT EXISTS social_message_reactions (
    message_id BIGINT UNSIGNED NOT NULL,
    -- users.id v hlavní DB
    user_id BIGINT UNSIGNED NOT NULL,
    reaction VARCHAR(24) NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),

    PRIMARY KEY (message_id, user_id),
    CONSTRAINT social_message_reactions_message_fk FOREIGN KEY (message_id) REFERENCES social_messages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Daily Duel: denní šipkařská výzva dvojice. Oba hrají nezávisle, skóre počítá server z jednotlivých šipek.
CREATE TABLE IF NOT EXISTS social_duels (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    message_id BIGINT UNSIGNED NULL,
    challenger_id BIGINT UNSIGNED NOT NULL,
    opponent_id BIGINT UNSIGNED NOT NULL,
    client_key VARCHAR(96) NOT NULL,
    -- klíč výzvy (DuelChallenges): nine_darts, t20, bull, bobs27, around_clock, doubles, x501
    challenge VARCHAR(24) NOT NULL,
    -- semínko výzvy (pořadí doublů): oba hráči hrají totéž
    seed INT UNSIGNED NOT NULL,
    status ENUM('open', 'completed', 'declined', 'cancelled', 'expired') NOT NULL DEFAULT 'open',
    -- „low:high“, dokud duel běží: dvojice má nejvýš jeden otevřený
    open_key VARCHAR(48) NULL,
    expires_at DATETIME NOT NULL,
    winner_id BIGINT UNSIGNED NULL,
    -- souhrn spočítaný serverem: výsledky obou, remíza, kontumace
    result JSON NULL,
    result_message_id BIGINT UNSIGNED NULL,
    rematch_of BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),

    PRIMARY KEY (id),
    UNIQUE KEY social_duels_uuid_unique (uuid),
    UNIQUE KEY social_duels_client_unique (client_key),
    UNIQUE KEY social_duels_open_unique (open_key),
    KEY social_duels_conversation_index (conversation_id, status, id),
    KEY social_duels_expiry_index (status, expires_at),
    CONSTRAINT social_duels_conversation_fk FOREIGN KEY (conversation_id) REFERENCES social_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pokus hráče v duelu: jeden na hráče, šipky jen přibývají (server hlídá pořadí i pravidla).
CREATE TABLE IF NOT EXISTS social_duel_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    duel_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('playing', 'finished') NOT NULL DEFAULT 'playing',
    -- náhozy: [[{"s":20,"m":3},…],…]
    visits JSON NOT NULL,
    -- stav spočítaný serverem (DuelChallenges::state)
    state JSON NULL,
    started_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    last_visit_at DATETIME(3) NULL,
    finished_at DATETIME(3) NULL,

    PRIMARY KEY (id),
    UNIQUE KEY social_duel_attempts_unique (duel_id, user_id),
    CONSTRAINT social_duel_attempts_duel_fk FOREIGN KEY (duel_id) REFERENCES social_duels (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Společná aktivita dvojice (dohraný online zápas, duel dohraný oběma) po dnech: z ní se počítá Dart Streak.
CREATE TABLE IF NOT EXISTS social_pair_activity (
    conversation_id BIGINT UNSIGNED NOT NULL,
    -- den v Europe/Prague
    day DATE NOT NULL,
    source VARCHAR(16) NOT NULL,
    ref VARCHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (conversation_id, source, ref),
    KEY social_pair_activity_day_index (conversation_id, day),
    CONSTRAINT social_pair_activity_conversation_fk FOREIGN KEY (conversation_id) REFERENCES social_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Souhrn série dvojice (pro hlavičku chatu bez přepočtu) a milníky dosažené v běžící sérii.
CREATE TABLE IF NOT EXISTS social_streaks (
    conversation_id BIGINT UNSIGNED NOT NULL,
    current_days INT UNSIGNED NOT NULL DEFAULT 0,
    longest_days INT UNSIGNED NOT NULL DEFAULT 0,
    started_on DATE NULL,
    last_day DATE NULL,
    -- milníky (počty dní) oslavené v běžící sérii; nová série začíná s prázdným seznamem
    milestones JSON NULL,
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),

    PRIMARY KEY (conversation_id),
    CONSTRAINT social_streaks_conversation_fk FOREIGN KEY (conversation_id) REFERENCES social_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
