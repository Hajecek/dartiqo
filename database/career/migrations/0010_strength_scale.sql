-- Měřítko síly soupeřů podle úrovně uživatele a obtížnosti (simulační přepočet, skutečná data PDC se nemění).
-- NULL = kariéra založená před zavedením obtížnosti, soupeři mají skutečné hodnoty (k = 1).
ALTER TABLE career_saves ADD COLUMN strength_scale DECIMAL(5,3) NULL AFTER difficulty;
