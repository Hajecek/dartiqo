<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

/**
 * Kraje a větší města pro geografickou rotaci vyhledávání. ČR: všech 14 krajů, SR: všech 8 krajů.
 * Další země se přidají novým klíčem (architektura je připravená na globální rozšíření).
 */
final class Regions
{
    /** @var array<string, array{language: string, name: string, regions: array<string, list<string>>}> */
    public const COUNTRIES = [
        'CZ' => ['language' => 'cs', 'name' => 'Česká republika', 'regions' => [
            'Hlavní město Praha' => ['Praha'],
            'Středočeský kraj' => ['Kladno', 'Mladá Boleslav', 'Kolín', 'Příbram', 'Benešov', 'Beroun', 'Mělník', 'Kutná Hora'],
            'Jihočeský kraj' => ['České Budějovice', 'Tábor', 'Písek', 'Strakonice', 'Jindřichův Hradec', 'Český Krumlov'],
            'Plzeňský kraj' => ['Plzeň', 'Klatovy', 'Rokycany', 'Domažlice', 'Tachov'],
            'Karlovarský kraj' => ['Karlovy Vary', 'Cheb', 'Sokolov', 'Mariánské Lázně'],
            'Ústecký kraj' => ['Ústí nad Labem', 'Teplice', 'Most', 'Chomutov', 'Děčín', 'Litoměřice', 'Louny'],
            'Liberecký kraj' => ['Liberec', 'Jablonec nad Nisou', 'Česká Lípa', 'Turnov', 'Semily'],
            'Královéhradecký kraj' => ['Hradec Králové', 'Trutnov', 'Náchod', 'Jičín', 'Rychnov nad Kněžnou'],
            'Pardubický kraj' => ['Pardubice', 'Chrudim', 'Svitavy', 'Ústí nad Orlicí', 'Česká Třebová', 'Litomyšl'],
            'Kraj Vysočina' => ['Jihlava', 'Třebíč', 'Havlíčkův Brod', 'Žďár nad Sázavou', 'Pelhřimov'],
            'Jihomoravský kraj' => ['Brno', 'Znojmo', 'Hodonín', 'Břeclav', 'Vyškov', 'Blansko'],
            'Olomoucký kraj' => ['Olomouc', 'Přerov', 'Prostějov', 'Šumperk', 'Jeseník'],
            'Zlínský kraj' => ['Zlín', 'Uherské Hradiště', 'Kroměříž', 'Vsetín', 'Valašské Meziříčí'],
            'Moravskoslezský kraj' => ['Ostrava', 'Opava', 'Frýdek-Místek', 'Karviná', 'Havířov', 'Nový Jičín', 'Třinec'],
        ]],
        'SK' => ['language' => 'sk', 'name' => 'Slovensko', 'regions' => [
            'Bratislavský kraj' => ['Bratislava', 'Pezinok', 'Senec', 'Malacky'],
            'Trnavský kraj' => ['Trnava', 'Piešťany', 'Dunajská Streda', 'Galanta', 'Skalica'],
            'Trenčiansky kraj' => ['Trenčín', 'Prievidza', 'Považská Bystrica', 'Partizánske', 'Nové Mesto nad Váhom'],
            'Nitriansky kraj' => ['Nitra', 'Nové Zámky', 'Komárno', 'Levice', 'Topoľčany'],
            'Žilinský kraj' => ['Žilina', 'Martin', 'Ružomberok', 'Liptovský Mikuláš', 'Čadca'],
            'Banskobystrický kraj' => ['Banská Bystrica', 'Zvolen', 'Lučenec', 'Rimavská Sobota', 'Brezno'],
            'Prešovský kraj' => ['Prešov', 'Poprad', 'Bardejov', 'Humenné', 'Kežmarok'],
            'Košický kraj' => ['Košice', 'Michalovce', 'Spišská Nová Ves', 'Rožňava', 'Trebišov'],
        ]],
    ];

    /** Výrazy podle jazyka: [výraz, typ šipek nebo null]. */
    public const TERMS = [
        'cs' => [['šipkový turnaj', null], ['turnaj v šipkách', null], ['steel darts turnaj', 'STEEL'], ['soft šipky turnaj', 'SOFT'],
            ['elektronické šipky turnaj', 'SOFT'], ['klasické šipky turnaj', 'STEEL'], ['šipkový pohár', null], ['darts open', null],
            ['darts cup', null], ['amatérský šipkový turnaj', null], ['hospoda šipky turnaj', null]],
        'sk' => [['šípkarsky turnaj', null], ['turnaj v šípkach', null], ['šípky open', null], ['steel darts turnaj', 'STEEL'],
            ['soft šípky turnaj', 'SOFT'], ['elektronické šípky turnaj', 'SOFT'], ['šípkový pohár', null]],
        'en' => [['darts tournament', null], ['steel darts open', 'STEEL'], ['soft darts tournament', 'SOFT']],
    ];

    /** @return array{language: string, name: string, regions: array<string, list<string>>}|null */
    public static function country(string $code): ?array
    {
        return self::COUNTRIES[strtoupper($code)] ?? null;
    }

    public static function regionOf(string $country, string $city): ?string
    {
        foreach (self::COUNTRIES[$country]['regions'] ?? [] as $region => $cities) {
            if (in_array($city, $cities, true)) {
                return $region;
            }
        }

        return null;
    }

    /** Měsíc v jazyce dotazu (pro časové vymezení vyhledávání). */
    public static function month(int $month, string $lang): string
    {
        $cs = ['leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];
        $sk = ['január', 'február', 'marec', 'apríl', 'máj', 'jún', 'júl', 'august', 'september', 'október', 'november', 'december'];
        $en = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

        return match ($lang) { 'sk' => $sk[$month - 1], 'en' => $en[$month - 1], default => $cs[$month - 1] };
    }
}
