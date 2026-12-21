<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

use App\Core\Database;
use App\Tournaments\Radar\Providers\CsoTerminovkaProvider;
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
        ['Termínovka ČŠO (steel)', 'https://www.czechdarts.org/terminovka/aktualni', 'calendar', 'CZ', 85],
        ['Turnaje.org', 'https://turnaje.org/', 'calendar', 'CZ', 70],
        ['Šipky liga', 'https://www.sipkyliga.cz/', 'website', 'CZ', 65],
        ['Šipkařský svět', 'https://www.sipkarskysvet.cz/', 'website', 'CZ', 60],
        ['501 Darts', 'https://www.501darts.cz/', 'website', 'CZ', 60],
        ['Šipkař.cz', 'https://www.sipkar.cz/', 'website', 'CZ', 55],
        ['Slovak Steel Darts', 'https://www.slovaksteeldarts.sk/', 'organization', 'SK', 80],
        ['Slovakia Dart', 'https://www.slovakiadart.sk/', 'organization', 'SK', 75],
    ];

    /** Výchozí stav providerů: placené volitelné služby (i AI čtení plakátů) vypnuté. */
    public const PROVIDERS = [
        'openai_web_search' => true, 'facebook_discovery' => true, 'website_import' => true, 'calendar_import' => true, 'turnaje_org' => true, 'cso_terminovka' => true,
        'rss_import' => true, 'poster_vision' => false, 'manual_import' => true, 'serpapi' => false, 'apify' => false,
    ];

    /** Zdroje s přehledem čtené vlastním providerem. @var array<string, class-string<\App\Tournaments\Radar\Providers\ListingProvider>> */
    public const LISTINGS = ['turnaje_org' => TurnajeOrgProvider::class, 'cso_terminovka' => CsoTerminovkaProvider::class];

    /** Klíč providera, který adresu čte (jen hlavní adresa zdroje). */
    public static function listingKey(string $url): ?string
    {
        foreach (self::LISTINGS as $key => $class) {
            if (Text::urlHash($url) === Text::urlHash($class::sourceUrl())) {
                return $key;
            }
        }

        return null;
    }

    /** Patří adresa k webu, který čte vlastní provider (a nepřidává se jako samostatný zdroj)? */
    public static function listingFor(?string $url): ?string
    {
        foreach (self::LISTINGS as $key => $class) {
            if ($class::handles($url)) {
                return $key;
            }
        }

        return null;
    }

    public function __construct(private readonly Database $db)
    {
    }

    public function seed(): void
    {
        foreach (self::KNOWN as [$name, $url, $type, $country, $trust]) {
            $this->db->query(
                "INSERT IGNORE INTO tournament_sources (name, url, url_hash, source_type, provider, country_code, trust, status, discovered_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', 'catalog')",
                [$name, $url, Text::urlHash($url), $type, self::listingKey($url) ?? 'website_import', $country, $trust]
            );
        }
        // Turnaje.org má vlastní provider (přehled s obdobím); starší instalace měly obecný import webu.
        foreach (self::LISTINGS as $key => $class) {
            $this->db->query("UPDATE tournament_sources SET provider = ? WHERE url_hash = ? AND provider = 'website_import'", [$key, Text::urlHash($class::sourceUrl())]);
        }
        foreach (self::PROVIDERS as $provider => $enabled) {
            $this->db->query('INSERT IGNORE INTO tournament_provider_settings (provider, enabled) VALUES (?, ?)', [$provider, $enabled ? 1 : 0]);
        }
        (new QueryPlanner($this->db, new TournamentSettings($this->db)))->plan();
    }
}
