<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;
use App\Core\Database;

/**
 * Vygenerovaní (fiktivní) hráči: amatérská a regionální scéna, kvalifikanti Q-School a nové talenty.
 * Mají origin = 'generated' a v UI jsou tak označení. Jména jsou náhodné kombinace běžných jmen.
 */
final class WorldGenerator
{
    private const NAMES = [
        'ENG' => [['Jack', 'Harry', 'Tom', 'Callum', 'Liam', 'Josh', 'Dan', 'Kyle', 'Sam', 'Lewis', 'Craig', 'Reece', 'Ben', 'Jordan', 'Aaron'], ['Walker', 'Hughes', 'Barker', 'Turner', 'Pearson', 'Hollis', 'Fenton', 'Garside', 'Kirkby', 'Rowley', 'Ashby', 'Holloway', 'Mercer', 'Dawes', 'Tolley']],
        'NED' => [['Bas', 'Jeroen', 'Niels', 'Sem', 'Ruben', 'Thijs', 'Joost', 'Pim', 'Rick', 'Daan', 'Koen', 'Stijn'], ['de Wit', 'Bakker', 'Visser', 'Smit', 'Mulder', 'de Jong', 'van Dam', 'Kok', 'Hoekstra', 'Brouwer', 'Veenhof', 'Dekkers']],
        'GER' => [['Lukas', 'Jonas', 'Felix', 'Tobias', 'Florian', 'Kevin', 'Marcel', 'Dennis', 'Patrick', 'Sven', 'Timo', 'Nils'], ['Becker', 'Hoffmann', 'Wagner', 'Krüger', 'Lehmann', 'Hartmann', 'Franke', 'Seidel', 'Vogt', 'Brandt', 'Kessler', 'Lorenz']],
        'CZE' => [['Jakub', 'Tomáš', 'Ondřej', 'Lukáš', 'Martin', 'David', 'Petr', 'Jan', 'Filip', 'Vojtěch', 'Adam', 'Michal'], ['Novák', 'Dvořák', 'Horák', 'Kučera', 'Veselý', 'Krejčí', 'Pokorný', 'Marek', 'Pospíšil', 'Hájek', 'Jelínek', 'Růžička']],
        'SCO' => [['Ross', 'Euan', 'Fraser', 'Grant', 'Calum', 'Scott', 'Kieran', 'Jamie'], ['McLean', 'Fraser', 'Stewart', 'Murray', 'Reid', 'Cameron', 'Hendry', 'Lennox']],
        'BEL' => [['Wout', 'Kenny', 'Jelle', 'Pieter', 'Bram', 'Sander', 'Glenn', 'Joris'], ['Peeters', 'Claes', 'Goossens', 'Wouters', 'Maes', 'Hermans', 'Lemmens', 'Verbeke']],
        'POL' => [['Kamil', 'Piotr', 'Mateusz', 'Paweł', 'Bartosz', 'Michał', 'Szymon', 'Kacper'], ['Nowak', 'Wójcik', 'Kamiński', 'Zieliński', 'Szymański', 'Mazur', 'Krawczyk', 'Piątek']],
        'IRL' => [['Ciaran', 'Darragh', 'Sean', 'Niall', 'Eoin', 'Conor', 'Shane', 'Rory'], ['Byrne', 'Doyle', 'Kavanagh', 'Brennan', 'Quinn', 'Gallagher', 'Moran', 'Duffy']],
        'WAL' => [['Rhys', 'Gareth', 'Owain', 'Dylan', 'Ieuan', 'Aled', 'Huw', 'Iwan'], ['Pritchard', 'Evans', 'Morgan', 'Hopkins', 'Griffiths', 'Parry', 'Lloyd', 'Bowen']],
        'AUT' => [['Florian', 'Mario', 'Stefan', 'Markus', 'Dominik', 'Lukas'], ['Gruber', 'Huber', 'Bauer', 'Wimmer', 'Pichler', 'Moser']],
        'SWE' => [['Oskar', 'Viktor', 'Emil', 'Linus', 'Albin', 'Hugo'], ['Lindqvist', 'Berg', 'Holm', 'Sandberg', 'Lund', 'Ekström']],
        'ESP' => [['Javier', 'Alejandro', 'Sergio', 'Pablo', 'Diego', 'Raúl'], ['García', 'Moreno', 'Navarro', 'Ruiz', 'Ortega', 'Castillo']],
    ];
    private const COUNTRY_WEIGHTS = ['ENG' => 30, 'NED' => 14, 'GER' => 14, 'CZE' => 6, 'SCO' => 6, 'BEL' => 6, 'POL' => 5, 'IRL' => 5, 'WAL' => 4, 'AUT' => 4, 'SWE' => 3, 'ESP' => 3];

    public function __construct(private readonly Database $db, private readonly PlayerProfileFactory $profiles)
    {
    }

    /**
     * @param string $kind amateur | talent
     * @return int počet vytvořených hráčů
     */
    public function generate(int $careerId, int $seed, int $count, string $kind, int $season, string $tag, float $scale = 1.0): int
    {
        $rng = DeterministicRandom::for($seed, 'generate', $kind, $tag);
        $created = 0;
        for ($i = 0; $i < $count; $i++) {
            $country = self::weightedCountry($rng);
            [$firsts, $lasts] = self::NAMES[$country];
            $age = $kind === 'talent' ? $rng->int(16, 20) : $rng->int(19, 52);
            $birth = sprintf('%04d-%02d-%02d', $season - $age - 1, $rng->int(1, 12), $rng->int(1, 28));
            // Amatéři: průměr 50–84, talenti 58–86 (s potenciálem růstu ve vývoji hráčů)
            $avg = $kind === 'talent' ? $rng->gaussian(72, 6) : $rng->gaussian(68, 8);
            $avg = max(45.0, min(88.0, $avg));
            $co = max(12.0, min(42.0, 10 + ($avg - 45) * 0.55 + $rng->gaussian(0, 3)));
            $attrs = $this->profiles->derive($avg, $avg * 1.06, $co, max(0.0, (($avg - 45) / 55) ** 3 * 0.35), $rng, 'generated', ['kind' => $kind, 'season' => $season]);
            $attrs = $this->profiles->scale($attrs, $scale);
            $playerId = $this->db->insert('career_players', [
                'career_id' => $careerId,
                'is_user' => 0,
                'origin' => 'generated',
                'first_name' => $rng->pick($firsts),
                'last_name' => $rng->pick($lasts),
                'country_code' => $country,
                'birth_date' => $birth,
                'hand' => $rng->float() < 0.88 ? 'right' : 'left',
            ]);
            $this->db->insert('career_player_attributes', [
                'career_player_id' => $playerId,
                'career_id' => $careerId,
                'three_dart_average' => $attrs['three_dart_average'],
                'first9_average' => $attrs['first9_average'],
                'checkout_pct' => $attrs['checkout_pct'],
                'per_leg_180' => $attrs['per_leg_180'],
                'scoring' => $attrs['scoring'],
                'finishing' => $attrs['finishing'],
                'consistency' => $attrs['consistency'],
                'pressure' => $attrs['pressure'],
                'mental' => $attrs['mental'],
                'deciding_leg' => $attrs['deciding_leg'],
                'source' => 'generated',
                'source_snapshot' => json_encode($attrs['source_snapshot'], JSON_UNESCAPED_UNICODE),
            ]);
            $created++;
        }

        return $created;
    }

    private static function weightedCountry(DeterministicRandom $rng): string
    {
        $total = array_sum(self::COUNTRY_WEIGHTS);
        $r = $rng->float() * $total;
        foreach (self::COUNTRY_WEIGHTS as $code => $w) {
            $r -= $w;
            if ($r < 0) {
                return $code;
            }
        }

        return 'ENG';
    }
}
