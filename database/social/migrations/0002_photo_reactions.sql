-- Foto-reakce: lajk může nést selfie z fotoaparátu (podržení srdíčka v aplikaci).
ALTER TABLE social_likes
    ADD COLUMN photo_path VARCHAR(255) NULL AFTER user_id,
    ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at,
    ADD KEY social_likes_post_time_index (post_id, updated_at);
