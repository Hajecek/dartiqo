<?php

declare(strict_types=1);

namespace App\Fantasy\Community;

use App\Core\Database;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\Money;

/**
 * Odvodí herní notifikace ze stavu hry (CRON). Nic si nepamatuje mimo dedupe_key notifikace, takže opakovaný běh
 * nic nezdvojí a výpadek CRONu se dožene. Opírá se jen o serverová data (kola, sestavy, ověřené výsledky, ceny);
 * nic nedomýšlí. Sloučení proti spamu:
 *  - 2 h před uzávěrkou dostane klub jedinou notifikaci: problém sestavy, jinak připomínku,
 *  - výsledek kola nese i rozpočtovou odměnu (samostatně jen když má výsledek vypnutý),
 *  - změny cen vlastněných hráčů po kole = jedna notifikace.
 */
final class NotificationSweep
{
    private const UNAVAILABLE = ['WITHDRAWN', 'NOT_QUALIFIED', 'NOT_PARTICIPATING'];

    public function __construct(private readonly Database $db, private readonly NotificationService $notifications, private readonly FantasySettings $settings)
    {
    }

    /** @return array<string, int> počet nových notifikací podle typu */
    public function run(): array
    {
        $now = Clock::now();
        $created = [];
        $add = function (int $userId, string $type, string $title, string $body, array $payload, string $key) use (&$created): void {
            if ($this->notifications->notify($userId, $type, $title, $body, $payload, $key)) {
                $created[$type] = ($created[$type] ?? 0) + 1;
            }
        };
        $nowSql = $now->format('Y-m-d H:i:s');

        // ── Otevřená kola: otevření, uzávěrka, odhlášení hráči ──
        foreach ($this->db->fetchAll("SELECT * FROM fantasy_gameweeks WHERE status = 'OPEN' AND competition = 'MAIN' AND deadline_at IS NOT NULL AND deadline_at > ?", [$nowSql]) as $gw) {
            $gid = (int) $gw['id'];
            $payload = ['gameweek_id' => $gid];
            $deadline = new \DateTimeImmutable((string) $gw['deadline_at'], new \DateTimeZone('UTC'));
            $left = $deadline->getTimestamp() - $now->getTimestamp();
            $when = self::local($deadline);
            $entries = [];
            foreach ($this->db->fetchAll('SELECT gp.player_id, gp.entry_status, p.display_name FROM fantasy_gameweek_players gp JOIN pro_players p ON p.id = gp.player_id WHERE gp.gameweek_id = ?', [$gid]) as $e) {
                $entries[(int) $e['player_id']] = $e;
            }
            $size = $this->settings->int('squad_size');
            foreach ($this->clubs((int) $gw['season_id']) as $c) {
                $uid = (int) $c['user_id'];
                $squad = $this->squad((int) $c['cs_id']);
                $out = array_values(array_filter($squad, static fn (int $pid): bool => in_array($entries[$pid]['entry_status'] ?? 'NOT_PARTICIPATING', self::UNAVAILABLE, true)));
                if ($gw['opened_at'] !== null && (string) $gw['opened_at'] >= $now->modify('-48 hours')->format('Y-m-d H:i:s')) {
                    $add($uid, 'GAMEWEEK_OPEN', 'Nové kolo: ' . $gw['name'], 'Sestavu můžeš měnit do ' . $when . '.', $payload, 'gw_open:' . $gid);
                }
                foreach ($out as $pid) {
                    if (($entries[$pid]['entry_status'] ?? '') === 'WITHDRAWN') {
                        $add($uid, 'PLAYER_WITHDRAWN', ($entries[$pid]['display_name'] ?? 'Hráč') . ' se odhlásil',
                            $entries[$pid]['display_name'] . ' v ' . $gw['name'] . ' nenastoupí. Výměna za odhlášeného hráče je zdarma.', $payload + ['player_id' => $pid], 'withdrawn:' . $gid . ':' . $pid);
                    }
                }
                if ($left <= 2 * 3600) {
                    // Jedna notifikace na klub: problém má přednost před připomínkou
                    if (count($squad) < $size) {
                        $add($uid, 'LINEUP_INVALID', 'Sestava není kompletní', 'Do uzávěrky ' . $gw['name'] . ' zbývají necelé 2 hodiny a v sestavě máš ' . count($squad) . ' z ' . $size . ' hráčů. Neúplná sestava se do kola nezapočítá.', $payload, 'deadline2:' . $gid);
                    } elseif ($out !== []) {
                        $names = array_map(static fn (int $pid): string => (string) ($entries[$pid]['display_name'] ?? 'Hráč'), $out);
                        $add($uid, 'PLAYER_UNAVAILABLE', 'Hráč v sestavě nenastoupí', implode(', ', $names) . ' v ' . $gw['name'] . ' nehraje. Do uzávěrky zbývají necelé 2 hodiny.', $payload, 'deadline2:' . $gid);
                    } else {
                        $add($uid, 'DEADLINE_2H', 'Uzávěrka za 2 hodiny', $gw['name'] . ': sestava se zamkne ' . $when . '.', $payload, 'deadline2:' . $gid);
                    }
                } elseif ($left <= 24 * 3600) {
                    $add($uid, 'DEADLINE_24H', 'Uzávěrka za 24 hodin', $gw['name'] . ': sestava se zamkne ' . $when . '.', $payload, 'deadline24:' . $gid);
                }
            }
        }

        // ── Probíhající kola: výjimečný výkon hráče z uzamčené sestavy (devítka, checkout 170) ──
        foreach ($this->db->fetchAll(
            "SELECT DISTINCT c.user_id, l.gameweek_id, g.name gw_name, s.match_id, s.player_id, s.nine_darters, s.checkouts_170, p.display_name
             FROM fantasy_gameweeks g
             JOIN fantasy_gameweek_lineups l ON l.gameweek_id = g.id AND l.status <> 'VOID'
             JOIN fantasy_gameweek_lineup_players lp ON lp.lineup_id = l.id
             JOIN fantasy_gameweek_tournaments gt ON gt.gameweek_id = g.id
             JOIN pro_matches m ON m.tournament_id = gt.tournament_id AND m.status = 'FINISHED' AND m.verification_status IN ('PROVISIONAL', 'VERIFIED')
             JOIN pro_match_statistics s ON s.match_id = m.id AND s.player_id = lp.player_id AND s.verification_status IN ('PROVISIONAL', 'VERIFIED')
             JOIN pro_players p ON p.id = s.player_id
             JOIN fantasy_club_seasons cs ON cs.id = l.club_season_id JOIN fantasy_clubs c ON c.id = cs.club_id AND c.status = 'ACTIVE'
             WHERE g.status IN ('LOCKED', 'IN_PROGRESS', 'VERIFYING') AND (COALESCE(s.nine_darters, 0) > 0 OR COALESCE(s.checkouts_170, 0) > 0)"
        ) as $r) {
            $feat = (int) $r['nine_darters'] > 0 ? 'hodil devítku (nine-darter)' : 'zavřel checkout 170';
            $add((int) $r['user_id'], 'PLAYER_PERFORMANCE', $r['display_name'] . ' ' . $feat . '!', 'Tvůj hráč v ' . $r['gw_name'] . '. Body se připíšou po ověření výsledku.',
                ['gameweek_id' => (int) $r['gameweek_id'], 'player_id' => (int) $r['player_id']], 'perf:' . $r['match_id'] . ':' . $r['player_id']);
        }

        // ── Vyhodnocená kola (poslední 3 dny): výsledek + odměna, oprava bodů, změny cen ──
        $since = $now->modify('-72 hours')->format('Y-m-d H:i:s');
        foreach ($this->db->fetchAll("SELECT * FROM fantasy_gameweeks WHERE status = 'COMPLETED' AND competition = 'MAIN' AND completed_at >= ?", [$since]) as $gw) {
            $gid = (int) $gw['id'];
            $payload = ['gameweek_id' => $gid];
            $participants = (int) ($this->db->fetch("SELECT COUNT(*) c FROM fantasy_club_gameweek_points WHERE gameweek_id = ? AND status = 'FINAL'", [$gid])['c'] ?? 0);
            foreach ($this->db->fetchAll(
                "SELECT p.*, c.user_id, r.granted_amount FROM fantasy_club_gameweek_points p
                 JOIN fantasy_club_seasons cs ON cs.id = p.club_season_id JOIN fantasy_clubs c ON c.id = cs.club_id AND c.status = 'ACTIVE'
                 LEFT JOIN fantasy_budget_rewards r ON r.club_season_id = p.club_season_id AND r.gameweek_id = p.gameweek_id AND r.status = 'GRANTED'
                 WHERE p.gameweek_id = ? AND p.status = 'FINAL'", [$gid]
            ) as $p) {
                $uid = (int) $p['user_id'];
                $points = self::points((float) $p['total_points']);
                $rank = $p['gameweek_rank'] === null ? '' : ', ' . $p['gameweek_rank'] . '. místo z ' . $participants;
                $reward = $p['granted_amount'] !== null && (int) $p['granted_amount'] > 0 ? Money::format((int) $p['granted_amount']) : null;
                if ($this->notifications->enabled($uid, 'GAMEWEEK_RESULT')) {
                    $add($uid, 'GAMEWEEK_RESULT', $gw['name'] . ': ' . $points . ' b.', 'Konečné body po ověření výsledků' . $rank . '.' . ($reward === null ? '' : ' Odměna ' . $reward . ' do rozpočtu.'), $payload, 'result:' . $gid);
                } elseif ($reward !== null) {
                    $add($uid, 'REWARD', 'Odměna ' . $reward, 'Za ' . $gw['name'] . $rank . '.', $payload, 'reward:' . $gid);
                }
                // Přepočet po uzavření kola (oprava ověřeného výsledku) – jedna notifikace na každý přepočet
                if ($gw['completed_at'] !== null && (string) $p['computed_at'] > (string) $gw['completed_at']) {
                    $add($uid, 'RESULTS_UPDATED', 'Body za ' . $gw['name'] . ' se změnily', 'Po opravě výsledků máš ' . $points . ' b.', $payload, 'rescore:' . $gid . ':' . $p['computed_at']);
                }
            }
            $this->priceChanges((int) $gw['season_id'], $gid, (string) $gw['name'], $add);
        }

        // ── Trofeje (posledních 7 dní) ──
        foreach ($this->db->fetchAll("SELECT t.*, c.user_id FROM fantasy_trophies t JOIN fantasy_clubs c ON c.id = t.club_id AND c.status = 'ACTIVE' WHERE t.awarded_at >= ?", [$now->modify('-7 days')->format('Y-m-d H:i:s')]) as $t) {
            $add((int) $t['user_id'], 'TROPHY', 'Nová trofej: ' . $t['title'], 'Tvůj klub získal trofej. Můžeš ji sdílet s přáteli.', ['trophy_id' => (int) $t['id']], 'trophy:' . $t['id']);
        }

        return $created;
    }

    /** Změny cen po kole pro hráče, které klub teď vlastní: jedna souhrnná notifikace. */
    private function priceChanges(int $seasonId, int $gameweekId, string $gwName, callable $add): void
    {
        $changes = [];
        foreach ($this->db->fetchAll("SELECT h.player_id, h.change_amount, p.display_name FROM fantasy_player_price_history h JOIN pro_players p ON p.id = h.player_id
            WHERE h.season_id = ? AND h.gameweek_id = ? AND h.kind = 'ENGINE' AND h.change_amount <> 0", [$seasonId, $gameweekId]) as $h) {
            $changes[(int) $h['player_id']] = $h;
        }
        if ($changes === []) {
            return;
        }
        foreach ($this->clubs($seasonId) as $c) {
            $mine = array_values(array_filter(array_map(static fn (int $pid) => $changes[$pid] ?? null, $this->squad((int) $c['cs_id']))));
            if ($mine === []) {
                continue;
            }
            usort($mine, static fn (array $a, array $b): int => abs((int) $b['change_amount']) <=> abs((int) $a['change_amount']));
            $parts = array_map(static fn (array $h): string => $h['display_name'] . ' ' . ((int) $h['change_amount'] > 0 ? '+' : '') . Money::format((int) $h['change_amount']), array_slice($mine, 0, 3));
            $more = count($mine) > 3 ? ' a další ' . (count($mine) - 3) : '';
            $add((int) $c['user_id'], 'PRICE_CHANGE', 'Ceny tvých hráčů po ' . $gwName, implode(', ', $parts) . $more . '.', ['gameweek_id' => $gameweekId], 'price:' . $gameweekId);
        }
    }

    /** @return list<array{user_id: int|string, cs_id: int|string}> */
    private function clubs(int $seasonId): array
    {
        return $this->db->fetchAll("SELECT c.user_id, cs.id cs_id FROM fantasy_club_seasons cs JOIN fantasy_clubs c ON c.id = cs.club_id AND c.status = 'ACTIVE' WHERE cs.season_id = ? AND cs.status = 'ACTIVE'", [$seasonId]);
    }

    /** @return list<int> hráči v aktuální sestavě klubu */
    private function squad(int $clubSeasonId): array
    {
        return array_map('intval', array_column($this->db->fetchAll('SELECT sp.player_id FROM fantasy_squads s JOIN fantasy_squad_players sp ON sp.squad_id = s.id WHERE s.club_season_id = ?', [$clubSeasonId]), 'player_id'));
    }

    /** Termín v českém čase: „so 19. 12. v 17:30“. */
    public static function local(\DateTimeImmutable $utc): string
    {
        $t = $utc->setTimezone(new \DateTimeZone('Europe/Prague'));
        $days = ['ne', 'po', 'út', 'st', 'čt', 'pá', 'so'];

        return $days[(int) $t->format('w')] . ' ' . $t->format('j. n.') . ' v ' . $t->format('G:i');
    }

    private static function points(float $p): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($p, 2, '.', ''), '0'), '.'));
    }
}
