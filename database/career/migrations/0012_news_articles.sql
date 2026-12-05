-- Články ke zprávám kariéry. Píše je AI (Claude) při prvním otevření zprávy, pak se jen čtou.
-- Jeden článek na zprávu; text je herní fikce postavená jen na faktech ze hry.
CREATE TABLE career_news_articles (
    news_id BIGINT UNSIGNED NOT NULL,
    career_id BIGINT UNSIGNED NOT NULL,
    kicker VARCHAR(40) NOT NULL,
    headline VARCHAR(200) NOT NULL,
    lede VARCHAR(600) NOT NULL,
    paragraphs JSON NOT NULL,
    quote_text VARCHAR(400) NULL,
    quote_by VARCHAR(120) NULL,
    caption VARCHAR(300) NULL,
    scene VARCHAR(20) NOT NULL DEFAULT 'arena',
    subject VARCHAR(160) NULL,
    model VARCHAR(60) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (news_id),
    KEY career_news_articles_career_index (career_id, created_at),
    CONSTRAINT career_news_articles_news_fk FOREIGN KEY (news_id) REFERENCES career_news (id) ON DELETE CASCADE,
    CONSTRAINT career_news_articles_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
