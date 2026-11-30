<?php

declare(strict_types=1);

namespace App\Career\Import;

use App\Career\Support\GameDate;

/**
 * Validace souboru `dartiqo.pdc/1` (formát v CAREER_ROADMAP.md). Jen kontroluje strukturu a hodnoty;
 * odkazy na už importované záznamy v DB ověřuje PdcDataImporter.
 */
final class PdcDatasetValidator
{
    public const SCHEMA = 'dartiqo.pdc/1';
    public const SECTIONS = ['countries', 'venues', 'tournaments', 'editions', 'players', 'player_statistics', 'tour_card_holders', 'rankings'];
    private const TOP_LEVEL = ['schema', 'season', 'source', 'verification', 'notes', ...self::SECTIONS];
    private const STATUSES = ['verified', 'unverified', 'incomplete'];

    /** @var list<array{0:string,1:string}> */
    private array $errors = [];
    /** @var list<array{0:string,1:string}> */
    private array $warnings = [];

    /**
     * @param mixed $data dekódovaný JSON
     * @return array{errors:list<array{0:string,1:string}>, warnings:list<array{0:string,1:string}>}
     */
    public function validate(mixed $data): array
    {
        $this->errors = [];
        $this->warnings = [];
        if (!is_array($data) || array_is_list($data)) {
            $this->error('$', 'Kořen souboru musí být JSON objekt.');

            return $this->result();
        }
        if (($data['schema'] ?? null) !== self::SCHEMA) {
            $this->error('$.schema', 'Očekávám "' . self::SCHEMA . '".');
        }
        foreach (array_keys($data) as $key) {
            if (!in_array($key, self::TOP_LEVEL, true)) {
                $this->warning('$.' . $key, 'Neznámá sekce, importér ji přeskočí.');
            }
        }
        if (isset($data['season'])) {
            $this->season('$.season', $data['season']);
        }
        $source = $data['source'] ?? null;
        if (!is_array($source)) {
            $this->error('$.source', 'Každý soubor musí uvádět zdroj dat (code, name).');
        } else {
            $this->slug('$.source.code', $source['code'] ?? null);
            $this->text('$.source.name', $source['name'] ?? null, 160);
            if (isset($source['url']) && !preg_match('#^https?://#i', (string) $source['url'])) {
                $this->error('$.source.url', 'URL musí začínat http(s)://.');
            }
            if (isset($source['retrieved_at'])) {
                $this->date('$.source.retrieved_at', $source['retrieved_at']);
            }
        }
        $this->verification('$.verification', $data['verification'] ?? null);

        $has = false;
        foreach (self::SECTIONS as $section) {
            if (!array_key_exists($section, $data)) {
                continue;
            }
            $has = true;
            if (!is_array($data[$section]) || !array_is_list($data[$section])) {
                $this->error('$.' . $section, 'Sekce musí být pole záznamů.');
                continue;
            }
            $seen = [];
            foreach ($data[$section] as $i => $row) {
                $path = '$.' . $section . '[' . $i . ']';
                if (!is_array($row) || array_is_list($row)) {
                    $this->error($path, 'Záznam musí být objekt.');
                    continue;
                }
                $key = $this->{'row' . str_replace('_', '', ucwords($section, '_'))}($path, $row);
                if ($key !== null) {
                    if (isset($seen[$key])) {
                        $this->error($path, "Duplicitní záznam (stejný klíč jako {$seen[$key]}).");
                    }
                    $seen[$key] ??= $path;
                }
                if (isset($row['verification'])) {
                    $this->verification($path . '.verification', $row['verification']);
                }
            }
        }
        if (!$has) {
            $this->error('$', 'Soubor neobsahuje žádnou datovou sekci.');
        }

        return $this->result();
    }

    /** @param array<string, mixed> $r */
    private function rowCountries(string $p, array $r): ?string
    {
        $this->known($p, $r, ['code', 'name']);
        $ok = $this->country($p . '.code', $r['code'] ?? null, true);
        $this->text($p . '.name', $r['name'] ?? null, 120);

        return $ok ? (string) $r['code'] : null;
    }

    /** @param array<string, mixed> $r */
    private function rowVenues(string $p, array $r): ?string
    {
        $this->known($p, $r, ['slug', 'name', 'city', 'country']);
        $ok = $this->slug($p . '.slug', $r['slug'] ?? null);
        $this->text($p . '.name', $r['name'] ?? null, 160);
        $this->text($p . '.city', $r['city'] ?? null, 120, false);
        $this->country($p . '.country', $r['country'] ?? null, false);

        return $ok ? (string) $r['slug'] : null;
    }

    /** @param array<string, mixed> $r */
    private function rowTournaments(string $p, array $r): ?string
    {
        $this->known($p, $r, ['slug', 'name', 'category', 'is_ranking', 'order_of_merit']);
        $ok = $this->slug($p . '.slug', $r['slug'] ?? null);
        $this->text($p . '.name', $r['name'] ?? null, 160);
        $this->text($p . '.category', $r['category'] ?? null, 60);
        if (isset($r['is_ranking']) && !is_bool($r['is_ranking'])) {
            $this->error($p . '.is_ranking', 'Musí být true/false.');
        }
        if (isset($r['order_of_merit']) && (!is_array($r['order_of_merit']) || !array_is_list($r['order_of_merit']) || array_filter($r['order_of_merit'], static fn ($v): bool => !is_string($v) || !preg_match('/^[a-z0-9_-]{2,40}$/', $v)) !== [])) {
            $this->error($p . '.order_of_merit', 'Pole kódů žebříčků, např. ["pdc","protour"].');
        }

        return $ok ? (string) $r['slug'] : null;
    }

    /** @param array<string, mixed> $r */
    private function rowEditions(string $p, array $r): ?string
    {
        $this->known($p, $r, ['tournament', 'season', 'edition', 'name', 'start_date', 'end_date', 'date_status', 'series', 'venue', 'field_size', 'entry_fee', 'currency', 'format', 'rounds', 'prize_fund', 'prize_money_status', 'ranking_system']);
        $ok = $this->slug($p . '.tournament', $r['tournament'] ?? null);
        $ok = $this->season($p . '.season', $r['season'] ?? null) && $ok;
        $edition = $r['edition'] ?? 1;
        if (!is_int($edition) || $edition < 1 || $edition > 999) {
            $this->error($p . '.edition', 'Pořadí edice v sezóně 1–999.');
            $ok = false;
        }
        $this->text($p . '.name', $r['name'] ?? null, 160);
        // Katalog může mít turnaj bez ověřeného data (oba údaje null)
        $start = isset($r['start_date']) ? $this->date($p . '.start_date', $r['start_date']) : false;
        $end = isset($r['end_date']) ? $this->date($p . '.end_date', $r['end_date']) : false;
        if (isset($r['start_date']) !== isset($r['end_date'])) {
            $this->error($p . '.end_date', 'Začátek a konec musí být zadané oba, nebo ani jeden.');
        }
        if (isset($r['prize_fund']) && (!is_int($r['prize_fund']) && !is_float($r['prize_fund']) || $r['prize_fund'] < 0)) {
            $this->error($p . '.prize_fund', 'Nezáporné číslo.');
        }
        foreach (['date_status' => 30, 'series' => 60, 'prize_money_status' => 40, 'ranking_system' => 60] as $k => $max) {
            $this->text($p . '.' . $k, $r[$k] ?? null, $max, false);
        }
        if ($start && $end && $r['end_date'] < $r['start_date']) {
            $this->error($p . '.end_date', 'Konec je před začátkem.');
        }
        if (isset($r['venue'])) {
            $this->slug($p . '.venue', $r['venue']);
        }
        $this->int($p . '.field_size', $r['field_size'] ?? null, 2, 2048);
        if (isset($r['entry_fee']) && (!is_int($r['entry_fee']) && !is_float($r['entry_fee']) || $r['entry_fee'] < 0)) {
            $this->error($p . '.entry_fee', 'Nezáporné číslo.');
        }
        if (isset($r['currency']) && !preg_match('/^[A-Z]{3}$/', (string) $r['currency'])) {
            $this->error($p . '.currency', 'Kód měny, např. GBP.');
        }
        if (isset($r['format']) && (!is_array($r['format']) || array_is_list($r['format']))) {
            $this->error($p . '.format', 'Formát musí být objekt.');
        }
        if (isset($r['rounds'])) {
            if (!is_array($r['rounds']) || !array_is_list($r['rounds'])) {
                $this->error($p . '.rounds', 'Kola musí být pole.');
            } else {
                $orders = [];
                $codes = [];
                foreach ($r['rounds'] as $i => $round) {
                    $rp = $p . '.rounds[' . $i . ']';
                    if (!is_array($round)) {
                        $this->error($rp, 'Kolo musí být objekt.');
                        continue;
                    }
                    $this->known($rp, $round, ['order', 'code', 'name', 'legs', 'sets', 'legs_per_set', 'prize']);
                    if ($this->int($rp . '.order', $round['order'] ?? null, 1, 40, true) && isset($orders[$round['order']])) {
                        $this->error($rp . '.order', 'Duplicitní pořadí kola.');
                    }
                    $orders[$round['order'] ?? ''] = true;
                    $code = $round['code'] ?? null;
                    if (!is_string($code) || !preg_match('/^[A-Za-z0-9_-]{1,20}$/', $code)) {
                        $this->error($rp . '.code', 'Kód kola, např. R128, QF, F.');
                    } elseif (isset($codes[$code])) {
                        $this->error($rp . '.code', 'Duplicitní kód kola.');
                    }
                    $codes[(string) $code] = true;
                    $this->text($rp . '.name', $round['name'] ?? null, 80);
                    foreach (['legs', 'sets', 'legs_per_set'] as $k) {
                        $this->int($rp . '.' . $k, $round[$k] ?? null, 1, 99);
                    }
                    if (isset($round['prize']) && (!is_int($round['prize']) && !is_float($round['prize']) || $round['prize'] < 0)) {
                        $this->error($rp . '.prize', 'Nezáporné číslo.');
                    }
                }
            }
        }

        return $ok ? $r['tournament'] . '#' . $r['season'] . '#' . $edition : null;
    }

    /** @param array<string, mixed> $r */
    private function rowPlayers(string $p, array $r): ?string
    {
        $this->known($p, $r, ['slug', 'first_name', 'last_name', 'nickname', 'country', 'birth_date', 'hand']);
        $ok = $this->slug($p . '.slug', $r['slug'] ?? null);
        $this->text($p . '.first_name', $r['first_name'] ?? null, 80);
        $this->text($p . '.last_name', $r['last_name'] ?? null, 80);
        $this->text($p . '.nickname', $r['nickname'] ?? null, 80, false);
        $this->country($p . '.country', $r['country'] ?? null, false);
        if (isset($r['birth_date'])) {
            $this->date($p . '.birth_date', $r['birth_date']);
        }
        if (isset($r['hand']) && !in_array($r['hand'], ['right', 'left'], true)) {
            $this->error($p . '.hand', 'right nebo left.');
        }

        return $ok ? (string) $r['slug'] : null;
    }

    /** @param array<string, mixed> $r */
    private function rowPlayerStatistics(string $p, array $r): ?string
    {
        $this->known($p, $r, ['player', 'season', 'average', 'first9_average', 'checkout_pct', 'per_leg_180', 'legs_played']);
        $ok = $this->slug($p . '.player', $r['player'] ?? null);
        $ok = $this->season($p . '.season', $r['season'] ?? null) && $ok;
        $this->number($p . '.average', $r['average'] ?? null, 10, 130);
        $this->number($p . '.first9_average', $r['first9_average'] ?? null, 10, 140);
        $this->number($p . '.checkout_pct', $r['checkout_pct'] ?? null, 0, 100);
        $this->number($p . '.per_leg_180', $r['per_leg_180'] ?? null, 0, 5);
        $this->int($p . '.legs_played', $r['legs_played'] ?? null, 0, 100000);

        return $ok ? $r['player'] . '#' . $r['season'] : null;
    }

    /** @param array<string, mixed> $r */
    private function rowRankings(string $p, array $r): ?string
    {
        $this->known($p, $r, ['ranking_system', 'as_of', 'position', 'player', 'amount']);
        $system = $r['ranking_system'] ?? null;
        $ok = is_string($system) && preg_match('/^[a-z0-9_]{2,60}$/', $system) === 1;
        if (!$ok) {
            $this->error($p . '.ranking_system', 'Kód žebříčku, např. pdc_order_of_merit.');
        }
        $ok = $this->date($p . '.as_of', $r['as_of'] ?? null) && $ok;
        $this->int($p . '.position', $r['position'] ?? null, 1, 5000, true);
        $ok = $this->slug($p . '.player', $r['player'] ?? null) && $ok;
        $this->number($p . '.amount', $r['amount'] ?? null, 0, 100000000);

        return $ok ? $system . '#' . $r['as_of'] . '#' . $r['player'] : null;
    }

    /** @param array<string, mixed> $r */
    private function rowTourCardHolders(string $p, array $r): ?string
    {
        $this->known($p, $r, ['player', 'season_from', 'season_to', 'route']);
        $ok = $this->slug($p . '.player', $r['player'] ?? null);
        $from = $this->season($p . '.season_from', $r['season_from'] ?? null);
        $to = $this->season($p . '.season_to', $r['season_to'] ?? null);
        if ($from && $to && $r['season_to'] < $r['season_from']) {
            $this->error($p . '.season_to', 'Konec platnosti je před začátkem.');
        }
        $this->text($p . '.route', $r['route'] ?? null, 60, false);

        return $ok && $from ? $r['player'] . '#' . $r['season_from'] : null;
    }

    // ───────────── pomocné kontroly ─────────────

    /**
     * @param array<string, mixed> $row
     * @param list<string> $allowed
     */
    private function known(string $path, array $row, array $allowed): void
    {
        foreach (array_keys($row) as $key) {
            if ($key !== 'verification' && !in_array($key, $allowed, true)) {
                $this->warning($path . '.' . $key, 'Neznámá položka, importér ji přeskočí.');
            }
        }
    }

    private function verification(string $path, mixed $v): void
    {
        if ($v === null) {
            return;
        }
        if (!is_array($v) || !in_array($v['status'] ?? null, self::STATUSES, true)) {
            $this->error($path . '.status', 'verified, unverified nebo incomplete.');

            return;
        }
        if (isset($v['verified_at'])) {
            $this->date($path . '.verified_at', $v['verified_at']);
        } elseif ($v['status'] === 'verified') {
            $this->error($path . '.verified_at', 'Ověřený údaj musí mít datum ověření.');
        }
    }

    private function slug(string $path, mixed $v): bool
    {
        if (!is_string($v) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $v) || strlen($v) > 120) {
            $this->error($path, 'Klíč z malých písmen, číslic a pomlček (např. "world-championship").');

            return false;
        }

        return true;
    }

    private function text(string $path, mixed $v, int $max, bool $required = true): void
    {
        if ($v === null) {
            if ($required) {
                $this->error($path, 'Povinný údaj.');
            }

            return;
        }
        if (!is_string($v) || trim($v) === '' || mb_strlen($v) > $max) {
            $this->error($path, "Text 1–{$max} znaků.");
        }
    }

    private function country(string $path, mixed $v, bool $required): bool
    {
        if ($v === null && !$required) {
            return true;
        }
        if (!is_string($v) || !preg_match('/^[A-Z]{3}$/', $v)) {
            $this->error($path, 'Třípísmenný kód země velkými písmeny (např. ENG, NED).');

            return false;
        }

        return true;
    }

    private function season(string $path, mixed $v): bool
    {
        if (!is_int($v) || $v < 1970 || $v > 2100) {
            $this->error($path, 'Sezóna jako celé číslo (např. 2026).');

            return false;
        }

        return true;
    }

    private function date(string $path, mixed $v): bool
    {
        if (!is_string($v) || GameDate::parse($v) === null) {
            $this->error($path, 'Datum ve formátu YYYY-MM-DD.');

            return false;
        }

        return true;
    }

    private function int(string $path, mixed $v, int $min, int $max, bool $required = false): bool
    {
        if ($v === null) {
            if ($required) {
                $this->error($path, 'Povinný údaj.');
            }

            return !$required;
        }
        if (!is_int($v) || $v < $min || $v > $max) {
            $this->error($path, "Celé číslo {$min}–{$max}.");

            return false;
        }

        return true;
    }

    private function number(string $path, mixed $v, float $min, float $max): void
    {
        if ($v === null) {
            return;
        }
        if ((!is_int($v) && !is_float($v)) || $v < $min || $v > $max) {
            $this->error($path, "Číslo {$min}–{$max}.");
        }
    }

    private function error(string $path, string $message): void
    {
        $this->errors[] = [$path, $message];
    }

    private function warning(string $path, string $message): void
    {
        $this->warnings[] = [$path, $message];
    }

    /** @return array{errors:list<array{0:string,1:string}>, warnings:list<array{0:string,1:string}>} */
    private function result(): array
    {
        return ['errors' => $this->errors, 'warnings' => $this->warnings];
    }
}
