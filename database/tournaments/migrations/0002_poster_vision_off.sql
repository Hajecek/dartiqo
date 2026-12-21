-- AI čtení plakátů je placené (OpenAI), proto je ve výchozím stavu vypnuté. Nové instalace řeší SourceCatalog,
-- tady se jednorázově vypne i ve stávajících. Zapíná se v administraci turnajů u providerů.
UPDATE tournament_provider_settings SET enabled = 0 WHERE provider = 'poster_vision';
