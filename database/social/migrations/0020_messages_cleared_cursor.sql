-- Smazání u sebe / smazaná žádost: zprávy do tohoto id jsou pro hráče skryté.
-- Čas (cleared_at) je jen na vteřiny, takže nová zpráva ve stejné vteřině by se ztratila; id je přesné.
ALTER TABLE social_conversation_members
    ADD COLUMN cleared_message_id BIGINT UNSIGNED NULL AFTER cleared_at;
