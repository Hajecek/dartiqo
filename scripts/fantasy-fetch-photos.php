<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Support\Text;

/**
 * Dohledá fotky hráčů Fantasy, kteří ji nemají: nejdřív hlavní obrázek článku na Wikipedii, potom soubor na Wikimedia Commons,
 * který má v názvu celé jméno hráče a šipky v názvu, popisu nebo kategorii. Ukládá jen volné licence a vždy s autorem.
 *   php scripts/fantasy-fetch-photos.php [--dry-run] [--only-priced] [--skip=slug,slug]
 * Nově nalezené fotky je potřeba projít očima (skript vypíše adresy); špatnou vyřadí --skip.
 */
require dirname(__DIR__) . '/bootstrap.php';
Application::create();
$opts = getopt('', ['dry-run', 'only-priced', 'skip::']);
$skip = array_filter(explode(',', (string) ($opts['skip'] ?? '')));
$db = fantasy_db();
$players = $db->fetchAll('SELECT p.id, p.slug, p.display_name, p.last_name FROM pro_players p WHERE p.photo_url IS NULL' . (isset($opts['only-priced']) ? ' AND p.id IN (SELECT player_id FROM fantasy_player_prices)' : '') . ' ORDER BY p.id');
$players = array_values(array_filter($players, static fn (array $p): bool => !in_array($p['slug'], $skip, true)));

$get = static function (string $host, array $query): array {
    $ctx = stream_context_create(['http' => ['header' => "User-Agent: DartsDataImporter/1.0\r\n", 'timeout' => 30, 'ignore_errors' => true]]);
    for ($i = 1; $i <= 4; $i++) {
        sleep(4); // Wikimedia při rychlejším tempu odpovídá 429
        $raw = @file_get_contents('https://' . $host . '/w/api.php?' . http_build_query(['action' => 'query', 'format' => 'json', 'formatversion' => 2] + $query), false, $ctx);
        $data = $raw === false ? null : json_decode($raw, true);
        if (is_array($data) && !isset($data['error'])) {
            return $data;
        }
        $wait = 30 * $i;
        foreach ($http_response_header ?? [] as $h) {
            $wait = preg_match('/^retry-after:\s*(\d+)/i', $h, $m) === 1 ? (int) $m[1] + 1 : $wait;
        }
        sleep(min(300, $wait));
    }
    throw new RuntimeException('Wikimedia neodpovídá: ' . ($http_response_header[0] ?? '?') . ' ' . substr((string) $raw, 0, 300));
};
$free = static fn (string $l): bool => preg_match('/^(CC[ -]BY(-SA)?( \d(\.\d)?)?|CC0|Public domain|PD)/i', trim($l)) === 1;
/** @return array{url: string, license: string, author: string}|null */
$photo = static function (?array $info) use ($free): ?array {
    $meta = $info['extmetadata'] ?? [];
    $license = trim(strip_tags((string) ($meta['LicenseShortName']['value'] ?? '')));
    $author = trim((string) preg_replace('/,?\s*Wikimedia Commons\s*$/i', '', trim(html_entity_decode(strip_tags((string) ($meta['Artist']['value'] ?? ''))))));
    $url = explode('?utm_', (string) ($info['thumburl'] ?? $info['url'] ?? ''))[0];

    return $url === '' || strlen($url) > 500 || $author === '' || !$free($license) ? null : ['url' => $url, 'license' => mb_substr($license, 0, 80), 'author' => mb_substr($author, 0, 255)];
};
$image = ['prop' => 'imageinfo', 'iiprop' => 'url|extmetadata', 'iiurlwidth' => 480];

// 1) Články: hlavní obrázek, popis musí mluvit o šipkách
$files = [];
foreach (array_chunk($players, 20) as $chunk) {
    $titles = [];
    foreach ($chunk as $p) {
        $titles[$p['display_name']] = $p['slug'];
        $titles[$p['display_name'] . ' (darts player)'] = $p['slug'];
    }
    $r = $get('en.wikipedia.org', ['titles' => implode('|', array_keys($titles)), 'redirects' => 1, 'prop' => 'pageimages|description', 'piprop' => 'name', 'pilimit' => 50])['query'] ?? [];
    $from = array_column($r['redirects'] ?? [], 'from', 'to');
    foreach ($r['pages'] ?? [] as $page) {
        $slug = $titles[$page['title']] ?? $titles[$from[$page['title']] ?? ''] ?? null;
        if ($slug !== null && isset($page['pageimage']) && str_contains(strtolower((string) ($page['description'] ?? '')), 'dart')) {
            $files[$slug] = 'File:' . str_replace('_', ' ', $page['pageimage']);
        }
    }
}
$found = 0;
foreach ($players as $p) {
    $hit = null;
    if (isset($files[$p['slug']])) {
        $page = $get('commons.wikimedia.org', ['titles' => $files[$p['slug']]] + $image)['query']['pages'][0] ?? [];
        $hit = $photo($page['imageinfo'][0] ?? null);
    }
    if ($hit === null) {
        $r = $get('commons.wikimedia.org', ['generator' => 'search', 'gsrsearch' => 'intitle:"' . $p['display_name'] . '" filetype:bitmap', 'gsrnamespace' => 6, 'gsrlimit' => 10] + $image);
        foreach ($r['query']['pages'] ?? [] as $page) {
            $info = $page['imageinfo'][0] ?? [];
            $text = strtolower($page['title'] . ' ' . strip_tags((string) ($info['extmetadata']['ImageDescription']['value'] ?? '')) . ' ' . (string) ($info['extmetadata']['Categories']['value'] ?? ''));
            if (str_contains(Text::normalizeName((string) $page['title']), Text::normalizeName((string) $p['display_name'])) && (str_contains($text, 'dart') || str_contains($text, 'pdc'))) {
                $hit = $photo($info);
                if ($hit !== null) {
                    break;
                }
            }
        }
    }
    if ($hit === null) {
        continue;
    }
    $found++;
    fwrite(STDOUT, implode("\t", [$p['slug'], $hit['url'], $hit['author'], $hit['license']]) . "\n");
    if (!isset($opts['dry-run'])) {
        $db->query('UPDATE pro_players SET photo_url = ?, photo_license = ?, photo_credit = ? WHERE id = ?', [$hit['url'], $hit['license'], $hit['author'], (int) $p['id']]);
    }
}
fwrite(STDERR, "Nalezeno $found z " . count($players) . "\n");
