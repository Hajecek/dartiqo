-- DARTIQO FANTASY – speciální žebříčky Tactical Five (scope POSITION, scope_key = kód pozice nebo MASTERMIND).
-- Do hlavního bodování nevstupují, jen přehled.
ALTER TABLE fantasy_leaderboards MODIFY scope ENUM('SEASON', 'GAMEWEEK', 'MONTH', 'COUNTRY', 'LEAGUE', 'POSITION') NOT NULL;
