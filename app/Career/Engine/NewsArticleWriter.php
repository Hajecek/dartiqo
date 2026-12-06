<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\CareerException;
use App\Core\Database;

/**
 * Články ke zprávám kariéry. Při prvním otevření zprávy je napíše Claude (Anthropic API) z faktů,
 * které hra o zprávě zná, a uloží je; další čtení jde z DB. Fakta (skóre, jména, turnaje, místa)
 * dodává jen hra – AI je nesmí vymýšlet, píše jen podání, atmosféru a citace.
 *
 * Volá se přímo REST API přes cURL: backend nemá Composer, takže PHP SDK tu není k dispozici.
 */
final class NewsArticleWriter
{
    public const MODEL = 'claude-opus-5-5';
    private const API_URL = 'https://api.anthropic.com/v1/messages';
    private const SCENES = ['arena', 'board', 'trophy', 'card', 'sponsor', 'season'];
    /** Různé úhly pohledu, aby články nevypadaly stejně. Vybírá se podle id zprávy. */
    private const ANGLES = [
        'klasická zpráva: nejdůležitější fakt hned v první větě, pak průběh a souvislosti',
        'reportáž z haly: začni atmosférou nebo konkrétním momentem, fakta postupně',
        'článek postavený kolem citace hlavní postavy',
        'analytický pohled: co výsledek znamená pro žebříček, formu a další turnaje',
        'krátký portrét hlavní postavy s odbočkou k její cestě sezónou',
        'glosa s lehkým nadhledem, ale věcně přesná',
        'zpráva z pohledu soupeře nebo fanoušků',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed> článek pro API; napíše ho, pokud ještě neexistuje */
    public function article(array $career, int $newsId): array
    {
        $careerId = (int) $career['id'];
        $news = $this->db->fetch('SELECT * FROM career_news WHERE id = ? AND career_id = ?', [$newsId, $careerId])
            ?? throw new CareerException('Zpráva nenalezena.', 404, 'not_found');
        $row = $this->db->fetch('SELECT * FROM career_news_articles WHERE news_id = ?', [$newsId]);
        if ($row === null) {
            $this->write($career, $news);
            $row = $this->db->fetch('SELECT * FROM career_news_articles WHERE news_id = ?', [$newsId])
                ?? throw new CareerException('Článek se nepodařilo uložit.', 500, 'server_error');
        }

        return self::present($row);
    }

    /** @return array<string, mixed> */
    public static function present(array $row): array
    {
        return [
            'news_id' => (int) $row['news_id'],
            'kicker' => $row['kicker'],
            'headline' => $row['headline'],
            'lede' => $row['lede'],
            'paragraphs' => json_decode((string) $row['paragraphs'], true) ?: [],
            'quote' => ($row['quote_text'] ?? '') !== '' ? ['text' => $row['quote_text'], 'by' => (string) $row['quote_by']] : null,
            'caption' => $row['caption'],
            'scene' => $row['scene'],
            'subject' => $row['subject'],
        ];
    }

    private function write(array $career, array $news): void
    {
        $key = (string) (getenv('ANTHROPIC_API_KEY') ?: '');
        if ($key === '' || !function_exists('curl_init')) {
            throw new CareerException('Články s AI nejsou na serveru nastavené.', 503, 'ai_unavailable');
        }
        @set_time_limit(150);

        $facts = $this->facts($career, $news);
        $payload = [
            'model' => self::MODEL,
            'max_tokens' => 16000,
            'fallbacks' => 'default',
            'output_config' => [
                'effort' => 'medium',
                'format' => ['type' => 'json_schema', 'schema' => self::schema()],
            ],
            'system' => self::SYSTEM,
            'messages' => [['role' => 'user', 'content' => json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]],
        ];
        $response = $this->call($key, $payload);
        if (($response['stop_reason'] ?? '') === 'refusal') {
            throw new CareerException('AI článek odmítla napsat.', 502, 'ai_refused');
        }
        $text = '';
        foreach ($response['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= (string) $block['text'];
            }
        }
        $a = json_decode($text, true);
        if (!is_array($a) || trim((string) ($a['headline'] ?? '')) === '' || !is_array($a['paragraphs'] ?? null)) {
            throw new CareerException('AI vrátila neplatný článek.', 502, 'ai_invalid');
        }
        $paragraphs = array_values(array_filter(array_map(static fn ($p): string => trim((string) $p), $a['paragraphs']), static fn (string $p): bool => $p !== ''));
        $scene = in_array($a['scene'] ?? '', self::SCENES, true) ? $a['scene'] : 'arena';

        $this->db->query(
            'INSERT INTO career_news_articles (news_id, career_id, kicker, headline, lede, paragraphs, quote_text, quote_by, caption, scene, subject, model)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE news_id = news_id',
            [
                (int) $news['id'], (int) $career['id'],
                mb_substr(trim((string) ($a['kicker'] ?? 'Zprávy')), 0, 40),
                mb_substr(trim((string) $a['headline']), 0, 200),
                mb_substr(trim((string) ($a['lede'] ?? '')), 0, 600),
                json_encode($paragraphs, JSON_UNESCAPED_UNICODE),
                ($q = trim((string) ($a['quote_text'] ?? ''))) !== '' ? mb_substr($q, 0, 400) : null,
                $q !== '' ? mb_substr(trim((string) ($a['quote_by'] ?? '')), 0, 120) : null,
                mb_substr(trim((string) ($a['caption'] ?? '')), 0, 300),
                $scene,
                ($s = trim((string) ($a['subject'] ?? ''))) !== '' ? mb_substr($s, 0, 160) : null,
                (string) ($response['model'] ?? self::MODEL),
            ]
        );
    }

    /** @return array<string, mixed> */
    private function call(string $key, array $payload): array
    {
        $ch = curl_init(self::API_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'content-type: application/json',
                'x-api-key: ' . $key,
                'anthropic-version: 2026-10-21',
                'anthropic-beta: server-side-fallback-2026-07-01',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            throw new CareerException('AI není dostupná: ' . $error, 503, 'ai_unavailable');
        }
        $json = json_decode((string) $body, true);
        if ($status !== 200 || !is_array($json)) {
            $message = is_array($json) ? (string) ($json['error']['message'] ?? '') : '';
            error_log('NewsArticleWriter: HTTP ' . $status . ' ' . $message);
            throw new CareerException('AI článek se nepodařilo napsat.', $status === 429 || $status >= 500 ? 503 : 502, 'ai_unavailable');
        }

        return $json;
    }

    /**
     * Fakta, ze kterých AI píše: zpráva, turnaj, hráči v ní (se statistikami ze hry), hráč uživatele
     * a nedávné články kvůli opakování.
     *
     * @return array<string, mixed>
     */
    private function facts(array $career, array $news): array
    {
        $careerId = (int) $career['id'];
        $text = $news['title'] . ' ' . ($news['body'] ?? '');
        $user = $this->db->fetch(
            'SELECT p.*, a.three_dart_average, a.titles, r.position AS oom FROM career_players p
             JOIN career_player_attributes a ON a.career_player_id = p.id
             LEFT JOIN career_rankings r ON r.career_player_id = p.id AND r.career_id = p.career_id AND r.ranking_system = \'pdc_order_of_merit\'
             WHERE p.career_id = ? AND p.is_user = 1',
            [$careerId]
        );
        $people = $this->db->fetchAll(
            'SELECT p.first_name, p.last_name, p.nickname, p.country_code, p.birth_date, p.is_user, p.origin,
                    a.three_dart_average, a.titles, r.position AS oom
             FROM career_players p
             JOIN career_player_attributes a ON a.career_player_id = p.id
             LEFT JOIN career_rankings r ON r.career_player_id = p.id AND r.career_id = p.career_id AND r.ranking_system = \'pdc_order_of_merit\'
             WHERE p.career_id = ? AND p.is_user = 0 AND LOCATE(CONCAT(p.first_name, \' \', p.last_name), ?) > 0
             LIMIT 4',
            [$careerId, $text]
        );

        $previous = array_map(static fn (array $r): array => [
            'nadpis' => $r['headline'],
            'perex' => $r['lede'],
            'zacatky_odstavcu' => array_map(static fn (string $p): string => mb_substr($p, 0, 70), json_decode((string) $r['paragraphs'], true) ?: []),
            'citace' => $r['quote_text'],
        ], $this->db->fetchAll('SELECT * FROM career_news_articles WHERE career_id = ? ORDER BY created_at DESC LIMIT 12', [$careerId]));

        $newsDate = date_create((string) $news['game_date']);
        $person = static fn (array $p): array => array_filter([
            'jmeno' => $p['first_name'] . ' ' . $p['last_name'],
            'prezdivka' => $p['nickname'] ?: null,
            'zeme' => $p['country_code'] ?: null,
            'vek' => $p['birth_date'] ? (int) date_diff(date_create((string) $p['birth_date']), $newsDate)->y : null,
            'pozice_order_of_merit' => $p['oom'] !== null ? (int) $p['oom'] : null,
            'prumer_3_sipek' => round((float) $p['three_dart_average'], 1),
            'tituly' => (int) $p['titles'],
        ], static fn ($v): bool => $v !== null);

        return array_filter([
            'zprava' => [
                'typ' => $news['type'],
                'datum' => $news['game_date'],
                'titulek_ze_hry' => $news['title'],
                'text_ze_hry' => $news['body'],
                'dulezitost_1_az_3' => (int) $news['importance'],
                'tyka_se_hrace' => (bool) $news['about_user'],
            ],
            'turnaj' => $this->tournament($careerId, (string) $news['news_key']),
            'hrac_uzivatele' => $user !== null ? $person($user) + ['tour_card_do_sezony' => $user['tour_card_until'] !== null ? (int) $user['tour_card_until'] : null] : null,
            'dalsi_hraci_ve_zprave' => array_map($person, $people),
            'sezona' => (int) $career['current_season'],
            'uhel_clanku' => self::ANGLES[(int) $news['id'] % count(self::ANGLES)],
            'predchozi_clanky_neopakuj' => $previous,
        ], static fn ($v): bool => $v !== null && $v !== []);
    }

    /** @return array<string, mixed>|null turnaj, ke kterému se zpráva váže (podle klíče zprávy) */
    private function tournament(int $careerId, string $key): ?array
    {
        [$kind, $id] = array_pad(explode(':', $key, 2), 2, '');
        $id = (int) $id;
        $tid = match ($kind) {
            'winner', 'user-result', 'start-user', 'invite', 'cancel', 'qschool-cards' => $id,
            'user-match', 'withdraw' => (int) ($this->db->fetch('SELECT career_tournament_id FROM career_matches WHERE id = ? AND career_id = ?', [$id, $careerId])['career_tournament_id'] ?? 0),
            default => 0,
        };
        if ($tid < 1) {
            return null;
        }
        $t = $this->db->fetch('SELECT name, tier, start_date, end_date, venue_name, city, field_size FROM career_tournaments WHERE id = ? AND career_id = ?', [$tid, $careerId]);

        return $t === null ? null : array_filter([
            'nazev' => $t['name'], 'uroven' => $t['tier'], 'od' => $t['start_date'], 'do' => $t['end_date'],
            'hala' => $t['venue_name'], 'mesto' => $t['city'], 'hracu' => $t['field_size'] !== null ? (int) $t['field_size'] : null,
        ], static fn ($v): bool => $v !== null);
    }

    /** @return array<string, mixed> */
    private static function schema(): array
    {
        $str = ['type' => 'string'];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['kicker', 'headline', 'lede', 'paragraphs', 'quote_text', 'quote_by', 'caption', 'scene', 'subject'],
            'properties' => [
                'kicker' => $str,
                'headline' => $str,
                'lede' => $str,
                'paragraphs' => ['type' => 'array', 'items' => $str],
                'quote_text' => $str,
                'quote_by' => $str,
                'caption' => $str,
                'scene' => ['type' => 'string', 'enum' => self::SCENES],
                'subject' => $str,
            ],
        ];
    }

    private const SYSTEM = <<<'TXT'
Jsi sportovní novinář fiktivního webu Dartiqo Sport, který píše o šipkách (darts) ve hře „kariéra“ v aplikaci Dartiqo. Dostaneš fakta o jedné herní zprávě jako JSON a napíšeš k ní článek v češtině.

Fakta
- Používej jen fakta ze vstupu: jména, skóre, turnaje, města, haly, data, pořadí, průměry, tituly. Žádná čísla, výsledky, soupeře ani události si nevymýšlej. Když nějaký údaj chybí, napiš článek bez něj.
- Smíš doplnit obecnou atmosféru (hala, publikum, napětí), ale nic, co by šlo vydávat za konkrétní fakt (např. počet 180, checkout, průběh setů), pokud to není ve vstupu.
- Hráč uživatele je profesionální šipkař, o kterém píšeš ve třetí osobě jeho jménem.
- Někteří hráči jsou skuteční profesionálové. Piš o nich jen ve vztahu k dění ve hře, bez soukromí, kontroverzí nebo skutečných událostí mimo hru.

Jazyk
- Spisovná, živá čeština bez anglicismů tam, kde je běžný český výraz (leg, set, double, checkout a average jsou v šipkách v pořádku).
- Všechna jména správně skloňuj ve všech pádech, i cizí (např. „porazil Luka Littlera“, „s Gerwynem Pricem“, „proti Michaelu van Gerwenovi“, „Hájkův postup“). Ženská jména a přechýlení podle běžné české novinářské praxe.
- Názvy turnajů neskloňuj, když to zní nepřirozeně; použij „na turnaji X“, „v rámci X“.

Podoba článku
- kicker: rubrika, 1–2 slova (např. Výsledky, Reportáž, Analýza, Rozhovor, Kalendář, Byznys).
- headline: výstižný titulek, nejvýš 80 znaků, bez otazníků a vykřičníků kvůli efektu, bez uvozovek.
- lede: perex, 1–2 věty.
- paragraphs: 3–5 odstavců, celkem zhruba 150–260 slov.
- quote_text a quote_by: krátká, uvěřitelná citace hlavní postavy nebo soupeře k dění v článku; quote_by je jméno v 1. pádě. Když citace nedává smysl (např. zrušený turnaj), nech oba prázdné.
- caption: popisek fotky, jedna věta (co je na snímku).
- scene: motiv fotky – trophy (titul, vítězství), board (zápas u terče), arena (hala, start turnaje, obecně), card (Tour Card, kvalifikace, pozvánka), sponsor (smlouvy, peníze), season (konec sezóny, kalendář).
- subject: celé jméno hlavní postavy v 1. pádě přesně tak, jak je ve vstupu (hráč uživatele nebo někdo z dalších hráčů), jinak prázdné.

Neopakuj se
- Řiď se zadaným úhlem článku (uhel_clanku).
- Ve vstupu jsou předchozí články. Nepoužívej jejich začátky vět, obraty, stavbu titulků ani citace. Každý článek má mít jiný první odstavec a jiné formulace.
TXT;
}
