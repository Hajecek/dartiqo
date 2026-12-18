<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;

/**
 * Matice bodů Tactical Five. Instance drží jednu neměnnou verzi (z DB nebo ze snímku kola) a čistě počítá:
 * události zápasu → základní body + body všech pěti pozic. Kolo ukládá celou matici do svých pravidel, takže
 * pozdější změna v administraci otevřené ani odehrané kolo neovlivní.
 */
final class PositionScoring
{
    /** Statistika, na které závisí událost (kvůli jednotnému pokrytí). */
    public const EVENT_STAT = [
        'LEG_WON' => 'legs_won', 'MAXIMUM_180' => 'maximums_180', 'CHECKOUT_100_169' => 'checkouts_100_169', 'CHECKOUT_170' => 'checkouts_170',
        'AVERAGE_95' => 'average', 'AVERAGE_100' => 'average', 'AVERAGE_105' => 'average', 'AVERAGE_110' => 'average', 'NINE_DARTER' => 'nine_darters',
    ];
    public const EVENTS = ['MATCH_WIN', 'MATCH_LOSS', 'LEG_WON', 'MAXIMUM_180', 'CHECKOUT_100_169', 'CHECKOUT_170', 'AVERAGE_95', 'AVERAGE_100', 'AVERAGE_105', 'AVERAGE_110', 'NINE_DARTER', 'TOURNAMENT_WIN'];

    /** @param array<string, mixed> $snapshot version_id, version, base, positions, fallback, average_bands, normalization, major_multiplier */
    public function __construct(public readonly array $snapshot)
    {
    }

    /** Verze platná pro kolo s daným pořadím (nejnovější aktivní, jejíž účinnost už začala). */
    public static function current(Database $db, ?int $sequence = null): self
    {
        $v = $db->fetch(
            "SELECT id FROM fantasy_position_scoring_versions WHERE status = 'ACTIVE' AND (effective_from_sequence IS NULL OR effective_from_sequence <= ?) ORDER BY version DESC LIMIT 1",
            [$sequence ?? 0]
        ) ?? throw FantasyException::conflict('NO_POSITION_SCORING', 'Chybí aktivní bodování pozic.');

        return self::version($db, (int) $v['id']);
    }

    public static function version(Database $db, int $id): self
    {
        $v = $db->fetch('SELECT * FROM fantasy_position_scoring_versions WHERE id = ?', [$id]) ?? throw FantasyException::notFound('Verze bodování pozic neexistuje.');
        $base = $positions = $fallback = [];
        foreach ($db->fetchAll('SELECT scope, position_id, event_code, points FROM fantasy_position_scoring_rules WHERE version_id = ? ORDER BY id', [$id]) as $r) {
            $code = Positions::code($r['position_id']);
            if ($r['scope'] === 'BASE') {
                $base[(string) $r['event_code']] = (float) $r['points'];
            } elseif ($code !== null && $r['scope'] === 'POSITION') {
                $positions[$code][(string) $r['event_code']] = (float) $r['points'];
            } elseif ($code !== null) {
                $fallback[$code][(string) $r['event_code']] = (float) $r['points'];
            }
        }
        $config = (array) json_decode((string) $v['config_json'], true);

        return new self(['version_id' => $id, 'version' => (int) $v['version'], 'name' => (string) $v['name'], 'base' => $base, 'positions' => $positions, 'fallback' => $fallback] + $config);
    }

    public function versionId(): int
    {
        return (int) $this->snapshot['version_id'];
    }

    /** @return array<string, mixed> tvar pravidel, se kterým pracuje ScoringEngine (události = základní body) */
    public function engineRules(): array
    {
        return ['events' => $this->snapshot['base'], 'average_bands' => $this->snapshot['average_bands'], 'normalization' => $this->snapshot['normalization']];
    }

    /** Počítá se pozice v kole podle řádku FALLBACK? @param list<string> $disabled vypnuté události */
    public function isFallback(string $position, array $disabled): bool
    {
        foreach ($disabled as $e) {
            if (in_array(self::EVENT_STAT[$e] ?? '', Positions::KEY_STATS[$position], true)) {
                return isset($this->snapshot['fallback'][$position]);
            }
        }

        return false;
    }

    /** @param list<string> $disabled @return array<string, float> platný řádek matice pozice */
    public function row(string $position, array $disabled = []): array
    {
        return $this->isFallback($position, $disabled) ? $this->snapshot['fallback'][$position] : $this->snapshot['positions'][$position];
    }

    /**
     * Body jednoho zápasu podle typů událostí (normalizované, nezaokrouhlené) pro všechny pozice.
     *
     * @param array<string, float> $events typ => počet
     * @param list<string> $disabled
     * @return array<string, array<string, float>> pozice => typ => body
     */
    public function points(array $events, float $factor, array $disabled = []): array
    {
        $applies = (array) ($this->snapshot['normalization']['applies_to'] ?? []);
        $out = [];
        foreach (Positions::codes() as $code) {
            $row = $this->row($code, $disabled);
            $out[$code] = [];
            foreach ($events as $type => $qty) {
                $out[$code][$type] = $qty * ($row[$type] ?? 0.0) * (in_array($type, $applies, true) ? $factor : 1.0);
            }
        }

        return $out;
    }

    /** Základní body zápasu (neutrální řádek, normalizované). @param array<string, float> $events */
    public function basePoints(array $events, float $factor): float
    {
        $applies = (array) ($this->snapshot['normalization']['applies_to'] ?? []);
        $sum = 0.0;
        foreach ($events as $type => $qty) {
            $sum += $qty * ($this->snapshot['base'][$type] ?? 0.0) * (in_array($type, $applies, true) ? $factor : 1.0);
        }

        return $sum;
    }

    /** @return array<string, mixed> veřejná podoba matice */
    public function payload(): array
    {
        return ['version' => (int) $this->snapshot['version'], 'events' => self::EVENTS, 'base' => $this->snapshot['base'], 'positions' => $this->snapshot['positions'], 'fallback' => $this->snapshot['fallback'],
            'average_bands' => $this->snapshot['average_bands'], 'normalization' => $this->snapshot['normalization'], 'major_multiplier' => (float) ($this->snapshot['major_multiplier'] ?? 1.0)];
    }

    public function hash(): string
    {
        return hash('sha256', Text::json($this->snapshot));
    }
}
