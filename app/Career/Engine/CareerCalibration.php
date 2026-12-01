<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Core\Database;

/**
 * Kalibrace kariéry založené bez skutečných statistik: úroveň uživatele je na startu odhad,
 * po prvních dohraných zápasech (šipka po šipce, ne dosimulovaných) se jednou přepočte síla
 * všech soupeřů podle skutečně hozeného průměru. Pak už se měřítko nemění.
 */
final class CareerCalibration
{
    /** Kolik dohraných zápasů stačí na kalibraci. */
    public const MATCHES = 3;

    public function __construct(
        private readonly Database $db,
        private readonly PlayerProfileFactory $profiles,
        private readonly CareerChronicle $chronicle,
    ) {
    }

    /** Volá se po každém dohraném zápasu uživatele. */
    public function afterPlayedMatch(array $career, string $date): void
    {
        $career = $this->db->fetch('SELECT * FROM career_saves WHERE id = ?', [(int) $career['id']]);
        if (($career['calibration'] ?? null) !== 'pending') {
            return;
        }
        $averages = $this->playedAverages((int) $career['id']);
        if (count($averages) < self::MATCHES) {
            return;
        }
        $this->calibrate($career, array_sum($averages) / count($averages), $date);
    }

    /** Dohrané zápasy uživatele s průměrem (jen hrané šipku po šipce). */
    public function playedCount(int $careerId): int
    {
        return count($this->playedAverages($careerId));
    }

    /** Přepočte soupeře na průměr uživatele. Jen jednou: hotová kalibrace se nemění. */
    public function calibrate(array $career, float $average, string $date): void
    {
        // Běží uvnitř transakce akce (SaveGameEngine); vlastní transakci neotevírá, PDO neumí vnořené.
        $careerId = (int) $career['id'];
        (function () use ($careerId, $average, $date): void {
            $career = $this->db->fetch('SELECT * FROM career_saves WHERE id = ?', [$careerId]);
            if (($career['calibration'] ?? null) !== 'pending') {
                return;
            }
            $average = round($average, 2);
            $k = $this->profiles->strengthScale($average, (string) $career['difficulty']);
            $user = $this->db->fetch(
                'SELECT a.* FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE a.career_id = ? AND p.is_user = 1',
                [$careerId]
            );
            if ($user !== null) {
                $ratio = (float) $user['three_dart_average'] > 0 ? (float) $user['first9_average'] / (float) $user['three_dart_average'] : 1.06;
                $snapshot = json_decode((string) $user['source_snapshot'], true) ?: [];
                $snapshot['calibrated'] = ['average' => $average, 'matches' => self::MATCHES, 'date' => $date];
                $this->db->update('career_player_attributes', [
                    'three_dart_average' => $average,
                    'first9_average' => round($average * $ratio, 2),
                    'source_snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                ], 'career_player_id = :pid', ['pid' => (int) $user['career_player_id']]);
            }
            $rows = $this->db->fetchAll(
                'SELECT a.* FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE a.career_id = ? AND p.is_user = 0',
                [$careerId]
            );
            foreach ($rows as $row) {
                $attrs = $this->profiles->scale($this->realAttributes($row), $k);
                $this->db->update('career_player_attributes', [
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
                    'source_snapshot' => json_encode($attrs['source_snapshot'], JSON_UNESCAPED_UNICODE),
                ], 'career_player_id = :pid', ['pid' => (int) $row['career_player_id']]);
            }
            $this->db->update('career_saves', ['strength_scale' => $k, 'calibration' => 'done'], 'id = :career_id', ['career_id' => $careerId]);
            $this->chronicle->news($careerId, $date, 'career', 'Kariéra se nastavila na tvůj průměr ' . number_format($average, 1, ',', ''),
                'Podle tvých prvních ' . self::MATCHES . ' dohraných zápasů se přepočítala síla soupeřů. Pořadí hráčů zůstává, skutečná data PDC se nemění.', 'calibration', 2, true);
        })();
    }

    /** @return list<float> průměry uživatele v prvních dohraných zápasech */
    private function playedAverages(int $careerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT IF(m.player1_id = p.id, m.p1_average, m.p2_average) AS avg
             FROM career_matches m JOIN career_players p ON p.career_id = m.career_id AND p.is_user = 1 AND (m.player1_id = p.id OR m.player2_id = p.id)
             WHERE m.career_id = ? AND m.status = \'completed\' AND JSON_EXTRACT(m.summary, \'$.played\') = true
             ORDER BY m.id LIMIT ' . self::MATCHES,
            [$careerId]
        );

        return array_values(array_map('floatval', array_filter(array_column($rows, 'avg'), static fn ($v): bool => $v !== null)));
    }

    /**
     * Skutečné hodnoty hráče: ze snapshotu, když byl přepočtený, jinak současné hodnoty (měřítko 1).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function realAttributes(array $row): array
    {
        $snapshot = json_decode((string) $row['source_snapshot'], true) ?: [];
        $real = $snapshot['real'] ?? [];
        unset($snapshot['real'], $snapshot['strength_scale']);
        $attrs = ['source_snapshot' => $snapshot];
        foreach (['three_dart_average', 'first9_average', 'checkout_pct', 'per_leg_180', 'scoring', 'finishing', 'consistency', 'pressure', 'mental', 'deciding_leg'] as $key) {
            $attrs[$key] = $real[$key] ?? $row[$key];
        }

        return $attrs;
    }
}
