<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Core\Database;

/**
 * Fotky hráčů kariéry. Skuteční hráči PDC mají fotku z Wikimedia Commons (volná licence, viz pdc_players.photo_*),
 * fiktivní hráči a hráč uživatele fotku z kariérní DB nemají (aplikace i web je doplní samy).
 * Načítá se jednou za požadavek a kariéru.
 */
final class CareerPhotos
{
    /** @var array<int, array<int, string>> fotky podle kariéry a hráče */
    private static array $byCareer = [];
    /** @var array<int, string> */
    private static array $byPlayer = [];

    public static function load(Database $db, int $careerId): void
    {
        if (isset(self::$byCareer[$careerId])) {
            return;
        }
        $map = [];
        foreach ($db->fetchAll(
            'SELECT p.id, pp.photo_url FROM career_players p JOIN pdc_players pp ON pp.id = p.pdc_player_id
             WHERE p.career_id = ? AND pp.photo_url IS NOT NULL',
            [$careerId]
        ) as $r) {
            $map[(int) $r['id']] = (string) $r['photo_url'];
        }
        self::$byCareer[$careerId] = $map;
        self::$byPlayer = $map + self::$byPlayer;
    }

    public static function url(int $playerId): ?string
    {
        return self::$byPlayer[$playerId] ?? null;
    }

    /**
     * Autor a licence fotky (pro profil hráče).
     *
     * @return array{url:string,page_url:?string,author:?string,license:?string,license_url:?string}|null
     */
    public static function credit(Database $db, int $playerId): ?array
    {
        $r = $db->fetch(
            'SELECT pp.photo_url, pp.photo_page_url, pp.photo_author, pp.photo_license, pp.photo_license_url
             FROM career_players p JOIN pdc_players pp ON pp.id = p.pdc_player_id WHERE p.id = ? AND pp.photo_url IS NOT NULL',
            [$playerId]
        );

        return $r === null ? null : [
            'url' => (string) $r['photo_url'],
            'page_url' => $r['photo_page_url'],
            'author' => $r['photo_author'],
            'license' => $r['photo_license'],
            'license_url' => $r['photo_license_url'],
        ];
    }
}
