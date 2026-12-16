<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\DiscoveryResult;
use App\Tournaments\Radar\HtmlText;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Support\SafeHttp;

/** Veřejné iCal kalendáře (turnajové, městské). Strukturovaný import bez AI. */
final class CalendarImportProvider implements SourceProvider
{
    public function key(): string
    {
        return 'calendar_import';
    }

    public function label(): string
    {
        return 'Calendar Import (iCal)';
    }

    public function description(): string
    {
        return 'Turnajové a městské kalendáře ve formátu iCal; přímý import bez AI.';
    }

    public function paid(): bool
    {
        return false;
    }

    public function unavailableReason(): ?string
    {
        return null;
    }

    public function scan(array $source, ?int $jobId = null): DiscoveryResult
    {
        $url = (string) ($source['structured_url'] ?: $source['url']);
        try {
            $res = SafeHttp::get($url, ['accept' => 'text/calendar']);
        } catch (\Throwable $e) {
            throw new ProviderUnavailable('Kalendář nedostupný: ' . $e->getMessage());
        }
        if ($res['status'] !== 200) {
            throw new ProviderUnavailable('HTTP ' . $res['status'], $res['status'] >= 500);
        }
        $result = new DiscoveryResult();
        $hash = hash('sha256', $res['body']);
        $result->note = 'hash:' . $hash;
        if (($source['content_hash'] ?? null) === $hash) {
            $result->unchanged = true;

            return $result;
        }

        // Kalendář šipkové organizace: všechny akce jsou šipkové, filtr na slovo „šipky“ by je vyřadil.
        $dedicated = HtmlText::isDarts((string) $source['name'] . ' ' . (string) $source['url']);

        return self::parse($res['body'], $url, (int) $source['trust'] + 5, $result, (string) ($source['country_code'] ?? ''), $dedicated);
    }

    public static function parse(string $ics, string $url, int $trust, DiscoveryResult $result, string $country = '', bool $dedicated = false): DiscoveryResult
    {
        $ics = preg_replace("/\r?\n[ \t]/", '', $ics) ?? $ics;
        if (preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $m) < 1) {
            return $result;
        }
        foreach (array_slice($m[1], 0, 500) as $block) {
            $props = [];
            foreach (preg_split('/\r?\n/', trim($block)) ?: [] as $line) {
                if (preg_match('/^([A-Z\-]+)(;[^:]*)?:(.*)$/', $line, $p) === 1) {
                    $props[$p[1]] = ['params' => $p[2] ?? '', 'value' => str_replace(['\\n', '\\,', '\;'], ["\n", ',', ';'], $p[3])];
                }
            }
            $summary = (string) ($props['SUMMARY']['value'] ?? '');
            $desc = (string) ($props['DESCRIPTION']['value'] ?? '');
            if (!$dedicated && !HtmlText::isDarts($summary . ' ' . $desc)) {
                continue;
            }
            [$startDate, $startTime] = self::dt($props['DTSTART'] ?? null);
            [$endDate] = self::dt($props['DTEND'] ?? null);
            if ($endDate !== null && ($props['DTEND']['params'] ?? '') !== '' && str_contains($props['DTEND']['params'], 'VALUE=DATE')) {
                $endDate = date('Y-m-d', strtotime($endDate . ' -1 day'));
            }
            $loc = self::location((string) ($props['LOCATION']['value'] ?? ''));
            $link = is_string($props['URL']['value'] ?? null) && str_starts_with($props['URL']['value'], 'http') ? $props['URL']['value'] : $url;
            $status = strtoupper((string) ($props['STATUS']['value'] ?? ''));
            $cats = mb_strtolower((string) ($props['CATEGORIES']['value'] ?? '') . ' ' . $summary);
            $category = match (true) {
                str_contains($cats, 'junior') || str_contains($cats, 'mládež') => 'youth',
                str_contains($cats, 'žen') || str_contains($cats, 'ladies') => 'women',
                str_contains($cats, 'master') => 'masters',
                str_contains($cats, 'liga') || str_contains($cats, 'league') => 'league_event',
                str_contains($cats, 'pohár') || str_contains($cats, 'cup') => 'cup',
                str_contains($cats, 'open') => 'open',
                default => null,
            };
            $result->add([
                'title' => $summary,
                'description' => $desc !== '' ? mb_substr($desc, 0, 300) : null,
                'dart_type' => HtmlText::dartType($summary . ' ' . $desc . ' ' . $url) ,
                'category' => $category,
                'start_date' => $startDate, 'end_date' => $endDate, 'start_time' => $startTime,
                'country_code' => $country !== '' ? $country : null,
                'city' => $loc['city'], 'venue_name' => $loc['venue'], 'street' => $loc['street'], 'postal_code' => $loc['postal'],
                'availability' => 'unknown',
                'event_status' => $status === 'CANCELLED' ? 'cancelled' : 'scheduled',
                'source_url' => $link, 'confidence' => null,
            ], $link, 'calendar', $trust, isset($props['UID']) ? 'ical:' . mb_substr((string) $props['UID']['value'], 0, 180) : null);
        }

        return $result;
    }

    /** @param array{params: string, value: string}|null $prop @return array{0: ?string, 1: ?string} */
    private static function dt(?array $prop): array
    {
        if ($prop === null || preg_match('/^(\d{4})(\d{2})(\d{2})(T(\d{2})(\d{2}))?/', $prop['value'], $m) !== 1) {
            return [null, null];
        }
        $date = $m[1] . '-' . $m[2] . '-' . $m[3];
        $time = isset($m[5]) ? $m[5] . ':' . $m[6] : null;
        if ($time !== null && str_ends_with($prop['value'], 'Z')) {
            $local = (new \DateTimeImmutable($date . ' ' . $time, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Prague'));
            [$date, $time] = [$local->format('Y-m-d'), $local->format('H:i')];
        }

        return [$date, $time === '00:00' ? null : $time];
    }

    /** „Hospoda U Šipky, Hlavní 12, 530 02 Pardubice“ → místo, ulice, PSČ, město. @return array{venue: ?string, street: ?string, postal: ?string, city: ?string} */
    public static function location(string $loc): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $loc)), static fn (string $s): bool => $s !== ''));
        $out = ['venue' => null, 'street' => null, 'postal' => null, 'city' => null];
        if ($parts === []) {
            return $out;
        }
        $last = array_pop($parts);
        if (preg_match('/^(\d{3}\s?\d{2})\s+(.+)$/u', $last, $m) === 1) {
            $out['postal'] = $m[1];
            $out['city'] = $m[2];
        } elseif (preg_match('/^(Czech|Česk|Slovak|Slovensk)/iu', $last) === 1 && $parts !== []) {
            return self::location(implode(', ', $parts));
        } else {
            $out['city'] = $last;
        }
        foreach ($parts as $p) {
            if ($out['street'] === null && preg_match('/\d+[a-z]?(\/\d+)?$/iu', $p) === 1) {
                $out['street'] = $p;
            } elseif ($out['venue'] === null) {
                $out['venue'] = $p;
            }
        }

        return $out;
    }
}
