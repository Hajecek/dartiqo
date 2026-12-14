<?php

declare(strict_types=1);

namespace App\Safety\Spam;

use App\Core\Database;
use App\Safety\SafetySettings;
use App\Safety\Severity;
use App\Safety\Text\TextNormalizer;

/**
 * Spam a podvody: opakovaný obsah, podezřelé odkazy (phishing, zkracovače, punycode, IP adresy,
 * napodobení značek), reklamní a podvodné soutěže. Odkazy se vyhodnocují jen staticky —
 * server je nikdy neotevírá (žádné SSRF, žádné stahování cizího obsahu).
 */
final class SpamGuard
{
    private const SHORTENERS = ['bit.ly', 'tinyurl.com', 't.co', 'goo.gl', 'is.gd', 'cutt.ly', 'ow.ly', 'rb.gy', 'shorturl.at', 'tiny.cc', 'buff.ly', 'rebrand.ly', 'lnkd.in', 's.id', 'v.gd'];
    private const BRANDS = [
        'paypal' => ['paypal.com', 'paypal.me'], 'apple' => ['apple.com', 'icloud.com'], 'google' => ['google.com', 'youtube.com', 'youtu.be'],
        'steam' => ['steampowered.com', 'steamcommunity.com'], 'revolut' => ['revolut.com'], 'binance' => ['binance.com'],
        'dartiqo' => ['dartiqo.com'], 'instagram' => ['instagram.com'], 'facebook' => ['facebook.com', 'fb.com'], 'netflix' => ['netflix.com'],
    ];
    private const RISKY_TLDS = ['zip', 'mov', 'xyz', 'top', 'click', 'country', 'gq', 'tk', 'ml', 'cf', 'work', 'support', 'rest'];
    /** Signály podvodných soutěží a reklam (po normalizaci, bez diakritiky). */
    private const SCAM_PATTERNS = [
        '/\b(giveaway|vyhra|vyhral[a]?|soutez|gewinnspiel|winactie|konkurs|nagroda)\b/u',
        '/\b(free|zdarma|gratis|kostenlos|darmo)\b.{0,30}\b(iphone|ps5|bitcoin|btc|crypto|krypto|robux|skin|v-?bucks|gift ?card)\b/u',
        '/\b(bitcoin|btc|eth|usdt|crypto|krypto|forex|investic[ei]|invest)\b.{0,40}\b(double|zdvojnasob|profit|zisk|garant)/u',
        '/\b(dm|pm|napis|whatsapp|telegram|signal)\b.{0,25}\b(me|mi|na|for|pro|win|vyhr|prize|cenu)\b/u',
        '/\b(click|klikni|klick|kliknij)\b.{0,20}\b(link|odkaz|here|zde|tady)\b/u',
        '/\b(earn|vydelej|verdien|zarabiaj)\b.{0,20}(\$|€|usd|eur|kc|czk|\d)/u',
        '/\b(verify|over|overte|bestatig)\b.{0,25}\b(account|ucet|konto|password|heslo)\b/u',
    ];

    public function __construct(private readonly Database $db, private readonly SafetySettings $settings)
    {
    }

    /**
     * @param ?int $accountAgeHours stáří účtu autora (null = neznámé)
     * @return list<array{stage: string, outcome: string, severity: string, category: string, detail: array<string, mixed>}>
     */
    public function check(string $type, int $authorId, string $text, ?int $accountAgeHours, bool $record = true): array
    {
        $results = [];
        if (trim($text) === '') {
            return $results;
        }
        if ($this->settings->bool('check_links')) {
            $results[] = $this->links($text, $accountAgeHours);
        }
        if ($this->settings->bool('check_spam')) {
            $results[] = $this->scam($text);
            $results[] = $this->duplicates($type, $authorId, $text, $record);
        }

        return array_values(array_filter($results, static fn (array $r): bool => $r['outcome'] !== 'pass'));
    }

    /** Odkazy z textu: [host, celý odkaz]. @return list<array{host: string, url: string}> */
    public static function urls(string $text): array
    {
        preg_match_all('~\b((?:https?://|www\.)[^\s<>"\']+|(?:[a-z0-9-]+\.)+[a-z]{2,24}(?:/[^\s<>"\']*)?)~iu', $text, $m);
        $out = [];
        foreach ($m[1] ?? [] as $raw) {
            $url = rtrim((string) $raw, '.,!?;:)]}');
            $withScheme = preg_match('~^https?://~i', $url) === 1 ? $url : 'http://' . $url;
            $parts = parse_url($withScheme);
            $host = strtolower((string) ($parts['host'] ?? ''));
            // Bez tečky nebo jen číslo verze („v1.2“) to odkaz není.
            if ($host === '' || !str_contains($host, '.') || preg_match('/^v?\d+(\.\d+)+$/', $host) === 1) {
                continue;
            }
            $out[] = ['host' => $host, 'url' => $url, 'userinfo' => isset($parts['user'])];
        }

        return $out;
    }

    /** @return array{stage: string, outcome: string, severity: string, category: string, detail: array<string, mixed>} */
    private function links(string $text, ?int $accountAgeHours): array
    {
        $urls = self::urls($text);
        $signals = [];
        $severity = Severity::SAFE;
        $blocked = array_map('strtolower', (array) $this->settings->get('blocked_domains'));
        $allowed = array_map('strtolower', (array) $this->settings->get('allowed_domains'));
        $outsideAllowed = 0;
        foreach ($urls as $u) {
            $host = $u['host'];
            if (self::onDomain($host, $allowed)) {
                continue;
            }
            $outsideAllowed++;
            if (self::onDomain($host, $blocked)) {
                $signals[] = 'blocked_domain';
                $severity = Severity::max($severity, Severity::HIGH);
            }
            if (str_contains($host, 'xn--')) {
                $signals[] = 'punycode';
                $severity = Severity::max($severity, Severity::MEDIUM);
            }
            if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
                $signals[] = 'ip_host';
                $severity = Severity::max($severity, Severity::MEDIUM);
            }
            if (in_array($host, self::SHORTENERS, true)) {
                $signals[] = 'shortener';
                $severity = Severity::max($severity, Severity::LOW);
            }
            if ($u['userinfo']) {
                $signals[] = 'credentials_in_url';
                $severity = Severity::max($severity, Severity::HIGH);
            }
            $tld = substr((string) strrchr($host, '.'), 1);
            if (in_array($tld, self::RISKY_TLDS, true)) {
                $signals[] = 'risky_tld';
                $severity = Severity::max($severity, Severity::LOW);
            }
            foreach (self::BRANDS as $brand => $official) {
                if (str_contains(str_replace(['0', '1', '-'], ['o', 'l', ''], $host), $brand) && !self::onDomain($host, $official)) {
                    $signals[] = 'brand_lookalike';
                    $severity = Severity::max($severity, Severity::HIGH);
                }
            }
        }
        if (count($urls) > $this->settings->int('max_links_per_text')) {
            $signals[] = 'too_many_links';
            $severity = Severity::max($severity, Severity::MEDIUM);
        }
        if ($outsideAllowed > 0 && $accountAgeHours !== null && $accountAgeHours < $this->settings->int('new_account_link_hours')) {
            $signals[] = 'new_account_link';
            $severity = Severity::max($severity, Severity::LOW);
        }
        $signals = array_values(array_unique($signals));
        if ($signals === []) {
            return ['stage' => 'links', 'outcome' => 'pass', 'severity' => Severity::SAFE, 'category' => 'links', 'detail' => []];
        }
        $category = in_array('blocked_domain', $signals, true) || in_array('brand_lookalike', $signals, true) || in_array('credentials_in_url', $signals, true) ? 'scam' : 'links';
        $outcome = in_array('blocked_domain', $signals, true) ? 'reject' : 'review';

        return ['stage' => 'links', 'outcome' => $outcome, 'severity' => $severity, 'category' => $category, 'detail' => ['signals' => $signals, 'hosts' => array_values(array_unique(array_column($urls, 'host')))]];
    }

    /** @return array{stage: string, outcome: string, severity: string, category: string, detail: array<string, mixed>} */
    private function scam(string $text): array
    {
        $plain = implode(' ', TextNormalizer::analyze($text)['tokens']);
        // Znaky $ a € se při normalizaci ztratí; pro vzory „earn $“ se přidají zpět z originálu.
        $plain .= preg_match('/[$€]/u', $text) === 1 ? ' $' : '';
        $hits = 0;
        foreach (self::SCAM_PATTERNS as $pattern) {
            if (preg_match($pattern, $plain) === 1) {
                $hits++;
            }
        }
        $hasLink = self::urls($text) !== [];
        // Jeden signál bez odkazu je běžná řeč („vyhrál jsem turnaj“); podvod = víc signálů nebo signál s odkazem.
        if ($hits >= 2 || ($hits >= 1 && $hasLink)) {
            return ['stage' => 'scam', 'outcome' => 'review', 'severity' => $hits >= 3 ? Severity::HIGH : Severity::MEDIUM, 'category' => 'scam', 'detail' => ['signals' => $hits, 'link' => $hasLink]];
        }

        return ['stage' => 'scam', 'outcome' => 'pass', 'severity' => Severity::SAFE, 'category' => 'scam', 'detail' => []];
    }

    /** @return array{stage: string, outcome: string, severity: string, category: string, detail: array<string, mixed>} */
    private function duplicates(string $type, int $authorId, string $text, bool $record): array
    {
        $pass = ['stage' => 'duplicate', 'outcome' => 'pass', 'severity' => Severity::SAFE, 'category' => 'spam', 'detail' => []];
        // Krátké texty („gg“, „180!“) se opakují přirozeně.
        if (mb_strlen(trim($text)) < 16) {
            return $pass;
        }
        $fingerprint = TextNormalizer::fingerprint($text);
        $since = gmdate('Y-m-d H:i:s', time() - 3600 * max(1, $this->settings->int('duplicate_window_hours')));
        $mine = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM moderation_fingerprints WHERE user_id = ? AND fingerprint = ? AND created_at >= ?', [$authorId, $fingerprint, $since])['n'] ?? 0);
        $everyone = (int) ($this->db->fetch('SELECT COUNT(DISTINCT user_id) AS n FROM moderation_fingerprints WHERE fingerprint = ? AND created_at >= ?', [$fingerprint, $since])['n'] ?? 0);
        if ($record) {
            $this->db->insert('moderation_fingerprints', ['user_id' => $authorId, 'fingerprint' => $fingerprint, 'content_type' => $type]);
        } else {
            // Opakovaná kontrola stejného jobu se nepočítá jako další výskyt.
            $mine = max(0, $mine - 1);
        }
        if ($mine >= $this->settings->int('duplicate_max')) {
            return ['stage' => 'duplicate', 'outcome' => 'reject', 'severity' => Severity::LOW, 'category' => 'spam', 'detail' => ['repeats' => $mine + 1]];
        }
        if ($everyone >= 10) {
            // Stejný text od mnoha účtů: pravděpodobně koordinovaný spam nebo boti.
            return ['stage' => 'duplicate', 'outcome' => 'review', 'severity' => Severity::MEDIUM, 'category' => 'spam', 'detail' => ['accounts' => $everyone + 1]];
        }

        return $pass;
    }

    /** @param list<string> $domains */
    private static function onDomain(string $host, array $domains): bool
    {
        foreach ($domains as $domain) {
            if ($domain !== '' && ($host === $domain || str_ends_with($host, '.' . $domain))) {
                return true;
            }
        }

        return false;
    }
}
