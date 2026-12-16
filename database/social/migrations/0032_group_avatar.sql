-- Fotka skupiny: čtverec 512 px v storage/social/groups (neveřejné), členům ji vydává API.
ALTER TABLE social_conversations
    ADD COLUMN avatar_path VARCHAR(160) NULL AFTER title;
