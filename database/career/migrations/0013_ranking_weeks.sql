-- Klouzavé žebříčky PDC počítají okno v týdnech: světový žebříček 104 týdnů, ProTour 52 týdnů.
-- Peníze z turnaje se obhajují: odpadnou se startem stejného turnaje o okno později.

UPDATE pdc_ranking_rules
SET notes = 'Prize money z rankingových turnajů za posledních 104 týdnů. Peníze z turnaje se odečtou se startem stejného turnaje o dva roky později.'
WHERE ranking_system = 'pdc_order_of_merit';

UPDATE pdc_ranking_rules
SET notes = 'Prize money z Players Championship a European Tour za posledních 52 týdnů. Peníze z turnaje se odečtou se startem stejného turnaje o rok později. Druhá cesta na Matchplay, Grand Prix a MS.'
WHERE ranking_system = 'protour_order_of_merit';
