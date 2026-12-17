-- DARTIQO FANTASY – fáze 6 (komunita): soukromé ligy, sdílení, notifikace.
-- Tabulky lig, pozvánek a notifikací vznikly v 0005/0006; tady jen doplňky pro obchodní logiku.

-- Kdo vidí profil klubu a jeho uzamčené sestavy: všichni / přátelé / nikdo (sám majitel vždy).
ALTER TABLE fantasy_clubs
    ADD COLUMN profile_visibility ENUM('EVERYONE', 'FRIENDS', 'NOBODY') NOT NULL DEFAULT 'FRIENDS' AFTER country_code;

-- Pozvánky konkrétnímu uživateli: jedna čekající na ligu a uživatele (dohledání při opakovaném pozvání)
ALTER TABLE fantasy_league_invites
    ADD KEY fantasy_league_invites_pending_idx (league_id, invitee_user_id, status);

-- Veřejné ligy: hledání podle názvu
ALTER TABLE fantasy_leagues
    ADD COLUMN name_normalized VARCHAR(60) NOT NULL DEFAULT '' AFTER name,
    ADD KEY fantasy_leagues_name_idx (season_id, visibility, name_normalized);

-- Notifikace: odkud vznikla (pro rozpad/odhlášení podle typu) a kdy se má nejdřív poslat push
ALTER TABLE fantasy_notifications
    ADD KEY fantasy_notifications_unread_idx (user_id, read_at);

INSERT INTO fantasy_sync_schedule (job_type, label, trigger_kind, interval_minutes, priority, uses_openai, implemented, sort_order) VALUES
('fantasy_notifications', 'Notifikace: odvození ze stavu hry a odeslání push (sloučené, bez spamu)', 'INTERVAL', 5, 4, 0, 1, 6);
