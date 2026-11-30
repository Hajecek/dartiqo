<?php

declare(strict_types=1);

use App\Core\Application;

/**
 * Dohledá fotky skutečných hráčů PDC na Wikipedii a ověří je na Wikimedia Commons.
 * Uloží jen fotky s volnou licencí (CC BY, CC BY-SA, CC0, public domain) a k nim autora, licenci a zdroj.
 * Soubory se nestahují, aplikace i web načítají náhled přímo z Wikimedia.
 *   php scripts/career-fetch-photos.php [--refresh] [--limit=N]
 */
require dirname(__DIR__) . '/bootstrap.php';
Application::create();

$args = array_slice($argv, 1);
$refresh = in_array('--refresh', $args, true);
$limit = null;
foreach ($args as $a) {
    if (str_starts_with($a, '--limit=')) {
        $limit = (int) substr($a, 8);
    }
}
$db = career_db();
$players = $db->fetchAll('SELECT id, first_name, last_name FROM pdc_players' . ($refresh ? '' : ' WHERE photo_checked_at IS NULL') . ' ORDER BY id' . ($limit ? ' LIMIT ' . $limit : ''));

/** Dotaz na API Wikimedia. Při omezení (429, prázdná odpověď) čeká a zkusí znovu; když nevyjde, vyhodí výjimku. */
$get = static function (string $url): array {
    $ctx = stream_context_create(['http' => ['header' => "User-Agent: DartiqoCareer/1.0 (darts career photo lookup)\r\n", 'timeout' => 20, 'ignore_errors' => true]]);
    for ($attempt = 1; $attempt <= 4; $attempt++) {
        usleep(700000);
        $raw = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m)) {
                $status = (int) $m[1];
            }
        }
        $data = $raw !== false && $status === 200 ? json_decode($raw, true) : null;
        if (is_array($data)) {
            return $data;
        }
        sleep(5 * $attempt);
    }
    throw new RuntimeException('Wikimedia neodpovídá');
};
$free = static fn (string $license): bool => (bool) preg_match('/^(CC[ -]BY(-SA)?( \d(\.\d)?)?|CC0|Public domain|PD)/i', trim($license));

$found = 0;
foreach ($players as $p) {
    $name = trim($p['first_name'] . ' ' . $p['last_name']);
    try {
    $search = $get('https://en.wikipedia.org/w/api.php?' . http_build_query([
        'action' => 'query', 'format' => 'json', 'generator' => 'search', 'gsrsearch' => $name . ' darts player', 'gsrlimit' => 3,
        'prop' => 'pageimages|description', 'piprop' => 'name',
    ]));
    $photo = null;
    foreach (($search['query']['pages'] ?? []) as $page) {
        $title = (string) ($page['title'] ?? '');
        $desc = strtolower((string) ($page['description'] ?? ''));
        // Článek o tomto hráči: příjmení v názvu a popis „… darts player“
        if (!isset($page['pageimage']) || stripos($title, (string) $p['last_name']) === false || !str_contains($desc, 'dart')) {
            continue;
        }
        $info = $get('https://commons.wikimedia.org/w/api.php?' . http_build_query([
            'action' => 'query', 'format' => 'json', 'titles' => 'File:' . $page['pageimage'],
            'prop' => 'imageinfo', 'iiprop' => 'url|extmetadata', 'iiurlwidth' => 480,
        ]));
        $file = $info['query']['pages'] ?? [];
        $file = reset($file) ?: [];
        $ii = $file['imageinfo'][0] ?? null;
        if ($ii === null) {
            break; // soubor není na Commons (nesvobodný obrázek z en.wikipedia) → nepoužít
        }
        $meta = $ii['extmetadata'] ?? [];
        $license = trim(strip_tags((string) ($meta['LicenseShortName']['value'] ?? '')));
        if (!$free($license)) {
            break;
        }
        $photo = [
            'photo_url' => (string) ($ii['thumburl'] ?? $ii['url']),
            'photo_page_url' => (string) ($ii['descriptionurl'] ?? ''),
            // „Sandro Halank, Wikimedia Commons“ → „Sandro Halank“ (Commons uvádíme zvlášť)
            'photo_author' => mb_substr(trim((string) preg_replace('/,?\s*Wikimedia Commons\s*$/i', '', trim(html_entity_decode(strip_tags((string) ($meta['Artist']['value'] ?? '')))))), 0, 255) ?: null,
            'photo_license' => mb_substr($license, 0, 80),
            'photo_license_url' => isset($meta['LicenseUrl']['value']) ? (string) $meta['LicenseUrl']['value'] : null,
        ];
        break;
    }
    } catch (RuntimeException $e) {
        fwrite(STDOUT, '  ! ' . $name . ": nepodařilo se ověřit, zkusí se příště\n");
        continue;
    }
    $db->update('pdc_players', ($photo ?? ['photo_url' => null, 'photo_page_url' => null, 'photo_author' => null, 'photo_license' => null, 'photo_license_url' => null]) + ['photo_checked_at' => gmdate('Y-m-d H:i:s')], 'id = :pid', ['pid' => (int) $p['id']]);
    $found += $photo !== null ? 1 : 0;
    fwrite(STDOUT, ($photo !== null ? '  ✓ ' : '  – ') . $name . ($photo !== null ? ' (' . $photo['photo_license'] . ', ' . ($photo['photo_author'] ?? '?') . ')' : '') . "\n");
}
fwrite(STDOUT, "Fotky: {$found} z " . count($players) . " hráčů.\n");
