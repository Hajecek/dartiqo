-- Jednorázově po migrate_ranked_void.sql.
-- Historie rankedu si pamatuje body za samotný výsledek a bonusy za 180 a zavírání.
-- Starší záznamy mají oba sloupce prázdné.

ALTER TABLE ranked_history
    ADD COLUMN base SMALLINT NULL AFTER delta,
    ADD COLUMN bonuses JSON NULL AFTER base;
