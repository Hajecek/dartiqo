-- Kdo má chat otevřený a kdo v něm píše. Obnovuje se při každém dotazu na zprávy (≈ 2 s)
-- a při psaní; po pár sekundách bez obnovy to už neplatí.
ALTER TABLE social_conversation_members
    ADD COLUMN chat_seen_at DATETIME(3) NULL AFTER muted,
    ADD COLUMN typing_at DATETIME(3) NULL AFTER chat_seen_at;
