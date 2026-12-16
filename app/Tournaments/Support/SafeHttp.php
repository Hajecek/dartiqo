<?php

declare(strict_types=1);

namespace App\Tournaments\Support;

use RuntimeException;

/**
 * HTTP klient pro cizí URL s ochranou proti SSRF: jen http(s) a standardní porty, DNS se přeloží
 * a každá adresa se ověří (žádné privátní, loopback, link-local ani rezervované rozsahy), spojení
 * se připne na ověřenou IP (CURLOPT_RESOLVE), přesměrování se kontrolují znovu, velikost i čas jsou omezené.
 */
final class SafeHttp
{
    public const USER_AGENT = 'DartiqoTournamentRadar/1.0 (+https://dartiqo.cz/tournaments)';

    /** @var (callable(string, array<string, mixed>): array{status: int, body: string, type: string, headers: array<string, string>})|null */
    private static $fake = null;

    /** Testy: náhradní odpovědi místo sítě. */
    public static function fake(?callable $fn): void
    {
        self::$fake = $fn;
    }

    /**
     * @param array{max_bytes?: int, timeout?: int, accept?: string, headers?: list<string>} $options
     * @return array{status: int, body: string, type: string, headers: array<string, string>, url: string}
     */
    public static function get(string $url, array $options = []): array
    {
        $max = (int) ($options['max_bytes'] ?? 3_000_000);
        $timeout = (int) ($options['timeout'] ?? 15);
        $current = $url;
        for ($hop = 0; $hop < 5; $hop++) {
            $target = self::assertPublicUrl($current);
            if (self::$fake !== null) {
                $res = (self::$fake)($current, $options);

                return $res + ['url' => $current];
            }
            $headers = [];
            $body = '';
            $ch = curl_init($current);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => [$target['host'] . ':' . $target['port'] . ':' . ($target['ipv6'] ? '[' . $target['ip'] . ']' : $target['ip'])],
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => self::USER_AGENT,
                CURLOPT_ENCODING => '',
                CURLOPT_HTTPHEADER => array_merge(['Accept: ' . ($options['accept'] ?? 'text/html,application/xhtml+xml,application/xml,text/calendar,application/rss+xml,application/json;q=0.9,*/*;q=0.5'), 'Accept-Language: cs,sk;q=0.9,en;q=0.7'], $options['headers'] ?? []),
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                    if (str_contains($line, ':')) {
                        [$k, $v] = explode(':', $line, 2);
                        $headers[strtolower(trim($k))] = trim($v);
                    }

                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, $max): int {
                    $body .= $chunk;

                    return strlen($body) > $max ? 0 : strlen($chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($ok === false && strlen($body) <= $max) {
                throw new RuntimeException('Stažení selhalo: ' . $err);
            }
            if (strlen($body) > $max) {
                throw new RuntimeException('Odpověď je větší než povolený limit.');
            }
            if ($status >= 300 && $status < 400 && isset($headers['location'])) {
                $current = self::resolveRelative($current, $headers['location']);
                continue;
            }

            return ['status' => $status, 'body' => $body, 'type' => (string) ($headers['content-type'] ?? ''), 'headers' => $headers, 'url' => $current];
        }
        throw new RuntimeException('Příliš mnoho přesměrování.');
    }

    /**
     * Ověří URL a vrátí IP, na kterou se smí připojit.
     *
     * @return array{host: string, port: int, ip: string, ipv6: bool}
     */
    public static function assertPublicUrl(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('Povolené jsou jen veřejné http(s) adresy.');
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!in_array($port, [80, 443, 8080, 8443], true)) {
            throw new \InvalidArgumentException('Nepovolený port.');
        }
        if (in_array($host, ['localhost'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) {
            throw new \InvalidArgumentException('Interní adresy nejsou povolené.');
        }
        $bare = trim($host, '[]');
        if (filter_var($bare, FILTER_VALIDATE_IP)) {
            $ips = [$bare];
        } elseif (self::$fake !== null) {
            $ips = ['93.184.216.34'];
        } else {
            $ips = [];
            foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $rec) {
                $ips[] = $rec['ip'] ?? $rec['ipv6'] ?? null;
            }
            $ips = array_values(array_filter($ips));
            if ($ips === []) {
                $fallback = gethostbyname($host);
                $ips = $fallback !== $host ? [$fallback] : [];
            }
        }
        if ($ips === []) {
            throw new RuntimeException('Doménu se nepodařilo přeložit.');
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new \InvalidArgumentException('Adresa míří do neveřejné sítě.');
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $ips[0], 'ipv6' => str_contains($ips[0], ':')];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // Rozsahy, které filtr nezná: CGNAT, benchmark, IPv4-mapped IPv6, unique-local/link-local IPv6.
        foreach (['100.64.0.0/10', '198.18.0.0/15', '192.0.0.0/24', '0.0.0.0/8'] as $cidr) {
            if (!str_contains($ip, ':') && self::inCidr($ip, $cidr)) {
                return false;
            }
        }
        $lower = strtolower($ip);
        if (str_starts_with($lower, '::ffff:') || str_starts_with($lower, 'fc') || str_starts_with($lower, 'fd') || str_starts_with($lower, 'fe80')) {
            return false;
        }

        return true;
    }

    private static function inCidr(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $mask = -1 << (32 - (int) $bits);

        return (ip2long($ip) & $mask) === (ip2long($net) & $mask);
    }

    public static function resolveRelative(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }
        $p = parse_url($base);
        $root = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
        if (str_starts_with($location, '//')) {
            return ($p['scheme'] ?? 'https') . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $root . $location;
        }
        $dir = rtrim(dirname($p['path'] ?? '/'), '/');

        return $root . $dir . '/' . $location;
    }

    /** robots.txt: smí náš bot cestu číst? Při nedostupném robots.txt platí povolení. */
    public static function robotsAllows(string $url): bool
    {
        $p = parse_url($url);
        $robots = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . '/robots.txt';
        try {
            $res = self::get($robots, ['max_bytes' => 300_000, 'timeout' => 8, 'accept' => 'text/plain']);
        } catch (\Throwable) {
            return true;
        }
        if ($res['status'] !== 200) {
            return true;
        }

        return self::robotsParse($res['body'], $p['path'] ?? '/');
    }

    public static function robotsParse(string $txt, string $path): bool
    {
        $groups = [];
        $agents = [];
        $inRules = false;
        foreach (preg_split('/\R/', $txt) ?: [] as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'user-agent') {
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }
                $agents[] = strtolower($v);
                foreach ($agents as $a) {
                    $groups[$a] ??= [];
                }
            } elseif ($k === 'allow' || $k === 'disallow') {
                $inRules = true;
                foreach ($agents as $a) {
                    $groups[$a][] = [$k, $v];
                }
            }
        }
        $rules = $groups['dartiqotournamentradar'] ?? $groups['*'] ?? [];
        $best = ['allow', ''];
        foreach ($rules as [$k, $v]) {
            if ($v === '' ) {
                continue;
            }
            $prefix = rtrim(str_replace('*', '', $v), '$');
            if (str_starts_with($path, $prefix) && strlen($prefix) >= strlen($best[1])) {
                $best = [$k, $prefix];
            }
        }

        return $best[0] === 'allow';
    }
}
