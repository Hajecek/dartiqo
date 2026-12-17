-- Surová odpověď poskytovatele a citace u každého importu: audit a dohledání, proč sběr nic nevrátil.
ALTER TABLE pro_data_imports
    ADD COLUMN model VARCHAR(64) NULL AFTER provider,
    ADD COLUMN citations_json LONGTEXT NULL AFTER payload_hash,
    ADD COLUMN raw_payload LONGTEXT NULL AFTER citations_json;
