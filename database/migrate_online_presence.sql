-- Jednorázově. Kdy se hráč živého online zápasu naposledy ozval.
-- Kdo se neozve déle než dvě minuty, zápas prohrál (OnlinePresence).

CREATE TABLE IF NOT EXISTS online_presence (
    match_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    seen_at DATETIME NOT NULL,

    PRIMARY KEY (match_id, user_id),
    CONSTRAINT online_presence_match_fk FOREIGN KEY (match_id) REFERENCES matches (id) ON DELETE CASCADE,
    CONSTRAINT online_presence_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
