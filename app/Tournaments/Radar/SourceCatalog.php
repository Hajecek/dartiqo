<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

use App\Core\Database;
use App\Tournaments\Radar\Providers\TurnajeOrgProvider;
use App\Tournaments\Support\Text;
use App\Tournaments\TournamentSettings;

/**
 * Výchozí známé zdroje, provideři a plán dotazů. Zdroje začínají jako „pending“: aktivují se až po
 * ověření dostupnosti, robots.txt a skutečného obsahu (úloha refresh_sources nebo tlačítko v adminu).
 */
final class SourceCatalog
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: int}> název, URL, typ, země, důvěra */
    public const KNOWN = [
        ['Česká šipková organizace (ČŠO)', 'https://www.czechdarts.org/', 'organization', 'CZ', 85],
        ['Turnaje.org', 'https://turnaje.org/', 'calendar', 'CZ', 70],
        ['Šipky liga', 'https://www.sipkyliga.cz/', 'website', 'CZ', 65],
        ['Šipkařský svět', 'https://www.sipkarskysvet.cz/', 'website', 'CZ', 60],
        ['501 Darts', 'https://www.501darts.cz/', 'website', 'CZ', 60],
        ['Šipkař.cz', 'https://www.sipkar.cz/', 'website', 'CZ', 55],
        ['Slovak Steel Darts', 'https://www.slovaksteeldarts.sk/', 'organization', 'SK', 80],
        ['Slovakia Dart', 'https://www.slovakiadart.sk/', 'organization', 'SK', 75],
    ];

    /** Výchozí stav providerů: placené volitelné služby vypnuté. */
    public const PROVIDERS = [
        'openai_web_search' => true, 'facebook_discovery' => true, 'website_import' => true, 'calendar_import' => true, 'turnaje_org' => true,
        'rss_import' => true, 'poster_vision' => true, 'manual_import' => true, 'serpapi' => false, 'apify' => false,
    ];

    public function __construct(private readonly Database $db)
    {
    }

    public function seed(): void
    {
        foreach (self::KNOWN as [$name, $url, $type, $country, $trust]) {
            $this->db->query(
                "INSERT IGNORE INTO tournament_sources (name, url, url_hash, source_type, provider, country_code, trust, status, discovered_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', 'catalog')",
                [$name, $url, Text::urlHash($url), $type, TurnajeOrgProvider::handles($url) ? 'turnaje_org' : 'website_import', $country, $trust]
            );
        }
        // Turnaje.org má vlastní provider (přehled s obdobím); starší instalace měly obecný import webu.
        $this->db->query("UPDATE tournament_sources SET provider = 'turnaje_org' WHERE url_hash = ? AND provider = 'website_import'", [Text::urlHash(TurnajeOrgProvider::SOURCE_URL)]);
        foreach (self::PROVIDERS as $provider => $enabled) {
            $this->db->query('INSERT IGNORE INTO tournament_provider_settings (provider, enabled) VALUES (?, ?)', [$provider, $enabled ? 1 : 0]);
        }
        (new QueryPlanner($this->db, new TournamentSettings($this->db)))->plan();
    }
}
