-- Kalibrace síly soupeřů podle prvních dohraných zápasů: 'pending' = úroveň uživatele je zatím odhad,
-- 'done' = přepočteno podle skutečně hozených šipek, NULL = kalibrace není potřeba (statistiky z Dartiqo, legenda, starší kariéry).
ALTER TABLE career_saves ADD COLUMN calibration VARCHAR(10) NULL AFTER strength_scale;
