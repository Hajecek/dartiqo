<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Support\Text;

/**
 * Převezme do Fantasy fotky hráčů z databáze kariéry (Wikimedia Commons, volná licence, dohledává je scripts/career-fetch-photos.php).
 * Páruje podle jména bez diakritiky; nejednoznačné jméno přeskočí. Spouští se po importu hráčů nebo dohledání nových fotek.
 *   php scripts/fantasy-sync-photos.php [--dry-run]
 */
require dirname(__DIR__) . '/bootstrap.php';
Application::create();

$dry = in_array('--dry-run', $argv, true);
$photos = [];
foreach (career_db()->fetchAll('SELECT first_name, last_name, photo_url, photo_author, photo_license FROM pdc_players') as $r) {
    $photos[Text::normalizeName($r['first_name'] . ' ' . $r['last_name'])][] = $r;
}
$db = fantasy_db();
$updated = 0;
$skipped = 0;
foreach ($db->fetchAll('SELECT id, display_name, photo_url, photo_license, photo_credit FROM pro_players') as $p) {
    $match = $photos[Text::normalizeName((string) $p['display_name'])] ?? [];
    $photo = $match[0] ?? null;
    // Bez autora a licence se fotka použít nesmí, příliš dlouhá adresa se do sloupce nevejde
    if (count($match) !== 1 || $photo['photo_url'] === null || $photo['photo_license'] === null || $photo['photo_author'] === null || strlen((string) $photo['photo_url']) > 500) {
        $skipped++;
        continue;
    }
    $new = [(string) $photo['photo_url'], mb_substr((string) $photo['photo_license'], 0, 80), mb_substr((string) $photo['photo_author'], 0, 255)];
    if ($new === [$p['photo_url'], $p['photo_license'], $p['photo_credit']]) {
        continue;
    }
    if (!$dry) {
        $db->query('UPDATE pro_players SET photo_url = ?, photo_license = ?, photo_credit = ? WHERE id = ?', [...$new, (int) $p['id']]);
    }
    $updated++;
}
fwrite(STDOUT, ($dry ? 'Doplnilo by se' : 'Doplněno') . " fotek: $updated, hráčů bez fotky: $skipped\n");
