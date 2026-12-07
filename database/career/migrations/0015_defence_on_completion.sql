-- Jako oficiální žebříček PDC: peníze z turnaje odpadnou až po skončení stejného turnaje o okno později,
-- zároveň s připsáním nových peněz. Během turnaje (nasazení, los) stará částka ještě platí.

UPDATE pdc_ranking_rules
SET notes = 'Prize money z rankingových turnajů za posledních 104 týdnů. Peníze z turnaje se odečtou po skončení stejného turnaje o dva roky později.'
WHERE ranking_system = 'pdc_order_of_merit';

UPDATE pdc_ranking_rules
SET notes = 'Prize money z Players Championship a European Tour za posledních 52 týdnů. Peníze z turnaje se odečtou po skončení stejného turnaje o rok později. Druhá cesta na Matchplay, Grand Prix a MS.'
WHERE ranking_system = 'protour_order_of_merit';
