-- Group League odstraněná (vrátí se později v jiné podobě): z chatů zmizí karty ligy, výsledky
-- a události ligy, tabulky ligy se zahodí. Skupiny a jejich sloupce z 0030 zůstávají.

DELETE FROM social_messages
WHERE kind IN ('league', 'league_result')
   OR (kind = 'system_event' AND attachment LIKE '%"type":"league!_%' ESCAPE '!');

-- Konverzace, jejíž poslední zpráva byla ligová, ukáže poslední zbylou zprávu.
UPDATE social_conversations c
SET c.last_message_id = (SELECT MAX(m.id) FROM social_messages m WHERE m.conversation_id = c.id)
WHERE c.last_message_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM social_messages m2 WHERE m2.id = c.last_message_id);

DROP TABLE IF EXISTS social_league_matches;
DROP TABLE IF EXISTS social_league_members;
DROP TABLE IF EXISTS social_leagues;
