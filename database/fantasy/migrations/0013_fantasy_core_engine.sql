-- DARTIQO FANTASY – fáze 3–4: engine kol, sestavy, bodování, ceny, odměny.

-- Money Boost: dočasná sestava jen na jedno kolo (bez vlastnictví, ledgeru i zisku); payload = {slot: player_id}
ALTER TABLE fantasy_chip_usage ADD COLUMN payload_json LONGTEXT NULL AFTER target_player_id;

-- Body hráče v konkrétní sestavě po rolích, kategorii, kapitánovi, kartě a násobiči turnaje
ALTER TABLE fantasy_gameweek_lineup_players
    ADD COLUMN points DECIMAL(10,2) NULL AFTER played,
    ADD COLUMN breakdown_json LONGTEXT NULL AFTER points;

-- Kola: jak vznikla výjimka z rotace a kdy proběhlo vyhodnocení / odměny / ceny (idempotence kroků)
ALTER TABLE fantasy_gameweeks
    ADD COLUMN scored_at DATETIME NULL AFTER completed_at,
    ADD COLUMN rewards_at DATETIME NULL AFTER scored_at,
    ADD COLUMN prices_at DATETIME NULL AFTER rewards_at;

-- Úlohy bodování, žebříčků, uzavření kola a cen jsou od fáze 4 implementované; přibývá posun stavů kol
UPDATE fantasy_sync_schedule SET implemented = 1 WHERE job_type IN ('calculate_fantasy_points', 'update_leaderboards', 'settle_gameweek', 'update_player_prices');

INSERT INTO fantasy_sync_schedule (job_type, label, trigger_kind, interval_minutes, priority, uses_openai, implemented, sort_order) VALUES
('advance_gameweeks', 'Herní kola: otevření, uzávěrka, průběh, vyhodnocení', 'INTERVAL', 5, 1, 0, 1, 5);
