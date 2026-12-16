-- Aplikace hlásí, kdy je v popředí (při otevření a pak každou minutu) a kdy odešla do pozadí.
-- Z toho „Aktivní teď“ a „Aktivní před…“ přesně od odchodu; bez řádku platí poslední použití tokenu.
CREATE TABLE IF NOT EXISTS social_activity (
    -- users.id v hlavní DB
    user_id BIGINT UNSIGNED NOT NULL,
    -- 1 = aplikace je otevřená, 0 = odešla do pozadí
    foreground TINYINT(1) NOT NULL,
    -- poslední hlášení (UTC): v popředí poslední minuta, jinak okamžik odchodu
    seen_at DATETIME NOT NULL,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
