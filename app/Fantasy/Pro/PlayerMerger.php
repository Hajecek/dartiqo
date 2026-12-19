<?php

declare(strict_types=1);

namespace App\Fantasy\Pro;

use App\Core\Database;

/**
 * Sloučí hráče založeného podruhé pod jiným zápisem jména do původního záznamu.
 *
 * Jména, žebříčky a startovní listiny se převedou. Neověřené zápasy dané sezony se smažou, protože je následující import založí
 * znovu pod správným hráčem; odvozené údaje (ceny, hodnocení, body) spočítá přepočet sezony. Kdyby měl duplicitní hráč cokoli,
 * co import neobnoví (jinou sezonu, ověřený zápas, místo v něčím týmu), sloučení skončí chybou a nic nezmění.
 */
final class PlayerMerger
{
    /** Co udělali manažeři: to se nesmí ztratit */
    private const USER_TABLES = ['fantasy_squads', 'fantasy_squad_players', 'fantasy_transfers', 'fantasy_gameweek_lineup_players', 'fantasy_chip_usage', 'fantasy_mandatory_transfer_rights'];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return bool false, když duplicitní hráč neexistuje (sloučení už proběhlo) */
    public function merge(string $dropSlug, string $keepSlug, int $season): bool
    {
        $drop = $this->db->fetch('SELECT id FROM pro_players WHERE slug = ?', [$dropSlug]);
        $keep = $this->db->fetch('SELECT id FROM pro_players WHERE slug = ?', [$keepSlug]);
        if ($drop === null || $keep === null) {
            return false;
        }
        [$from, $to] = [(int) $drop['id'], (int) $keep['id']];
        $this->db->transaction(function () use ($from, $to, $season, $dropSlug): void {
            $refs = $this->db->fetchAll("SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'pro_players' AND TABLE_NAME <> 'pro_matches'");
            foreach ($refs as $r) {
                if (in_array($r['t'], self::USER_TABLES, true) && $this->db->fetch("SELECT 1 FROM `{$r['t']}` WHERE `{$r['c']}` = ? LIMIT 1", [$from]) !== null) {
                    throw new \RuntimeException("Hráč $dropSlug je v tabulce {$r['t']}, sloučit ho musí správce ručně.");
                }
            }
            $blocked = $this->db->fetch("SELECT m.id FROM pro_matches m JOIN pro_tournaments t ON t.id = m.tournament_id
                WHERE ? IN (m.player_a_id, m.player_b_id) AND (t.season <> ? OR m.verification_status = 'VERIFIED') LIMIT 1", [$from, $season]);
            if ($blocked !== null) {
                throw new \RuntimeException("Hráč $dropSlug má zápas, který import neobnoví (ID {$blocked['id']}).");
            }
            foreach (['fantasy_player_match_position_points', 'fantasy_player_match_points', 'fantasy_scoring_events', 'pro_match_statistics'] as $t) {
                $this->db->query("DELETE x FROM `$t` x JOIN pro_matches m ON m.id = x.match_id WHERE ? IN (m.player_a_id, m.player_b_id)", [$from]);
            }
            $this->db->query('DELETE FROM pro_matches WHERE ? IN (player_a_id, player_b_id)', [$from]);
            foreach (['pro_player_aliases', 'pro_player_rankings', 'pro_tournament_entries', 'pro_player_statistics'] as $t) {
                $this->db->query("UPDATE IGNORE `$t` SET player_id = ? WHERE player_id = ?", [$to, $from]);
            }
            foreach ($refs as $r) {
                if (!in_array($r['t'], self::USER_TABLES, true)) {
                    $this->db->query("DELETE FROM `{$r['t']}` WHERE `{$r['c']}` = ?", [$from]);
                }
            }
            $this->db->query('DELETE FROM pro_players WHERE id = ?', [$from]);
        });

        return true;
    }
}
