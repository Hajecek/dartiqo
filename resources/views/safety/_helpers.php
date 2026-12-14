<?php
/** Pomocné funkce šablon Trust & Safety Center. */

if (!function_exists('tsc_csrf')) {
    function tsc_csrf(string $back = ''): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(auth()->csrfToken()) . '">'
            . ($back !== '' ? '<input type="hidden" name="_back" value="' . e($back) . '">' : '');
    }

    /** Aktuální adresa (cesta + dotaz) pro návrat po POST. */
    function tsc_here(string $hash = ''): string
    {
        $path = app()->request()->path();
        $query = (string) ($_SERVER['QUERY_STRING'] ?? '');

        return $path . ($query !== '' ? '?' . $query : '') . ($hash !== '' ? '#' . $hash : '');
    }

    function tsc_url(string $tab, array $query = []): string
    {
        $query = array_filter($query, static fn (mixed $v): bool => $v !== '' && $v !== null && $v !== []);

        return url('/app/admin/safety' . ($tab === 'overview' ? '' : '/' . $tab)) . ($query !== [] ? '?' . http_build_query($query) : '');
    }

    function tsc_state(string $state): string
    {
        [$label, $class] = match ($state) {
            'APPROVED' => ['Schváleno', 'bg-emerald-500/15 text-emerald-300'],
            'REJECTED' => ['Zamítnuto', 'bg-rose-500/15 text-rose-300'],
            'REMOVED' => ['Odstraněno', 'bg-rose-500/15 text-rose-300'],
            'UNDER_REVIEW' => ['Ke kontrole', 'bg-amber-500/15 text-amber-200'],
            'APPEALED' => ['Odvolání', 'bg-sky-500/15 text-sky-300'],
            'ERROR' => ['Chyba', 'bg-orange-500/15 text-orange-300'],
            'SCANNING' => ['Kontroluje se', 'bg-white/10 text-zinc-300'],
            'PENDING' => ['Čeká', 'bg-white/10 text-zinc-300'],
            default => [$state, 'bg-white/10 text-zinc-300'],
        };

        return '<span class="chip ' . $class . '">' . e($label) . '</span>';
    }

    function tsc_severity(?string $severity): string
    {
        if ($severity === null || $severity === '') {
            return '<span class="text-xs text-zinc-500">–</span>';
        }
        $class = match ($severity) {
            'CRITICAL' => 'bg-rose-500/25 text-rose-300 ring-1 ring-rose-400/40 ring-inset',
            'HIGH' => 'bg-rose-500/15 text-rose-300',
            'MEDIUM' => 'bg-amber-500/15 text-amber-200',
            'LOW' => 'bg-sky-500/15 text-sky-300',
            default => 'bg-emerald-500/15 text-emerald-300',
        };

        return '<span class="chip ' . $class . '">' . e($severity) . '</span>';
    }

    function tsc_type(string $type): string
    {
        return match ($type) {
            'post' => 'Příspěvek', 'comment' => 'Komentář', 'story' => 'Story', 'bio' => 'Bio',
            'profile_name' => 'Jméno', 'avatar' => 'Profilová fotka', 'profile' => 'Profil',
            default => $type,
        };
    }

    function tsc_report_reason(string $reason): string
    {
        return match ($reason) {
            'spam' => 'Spam', 'offensive_language' => 'Vulgarity', 'harassment' => 'Obtěžování', 'hate_speech' => 'Nenávist',
            'nudity' => 'Nahota', 'violence' => 'Násilí', 'impersonation' => 'Vydávání se za jiného', 'scam' => 'Podvod',
            default => 'Jiné',
        };
    }

    function tsc_restriction(string $type): string
    {
        return match ($type) {
            'notice' => 'Upozornění', 'warning' => 'Varování', 'publish_ban' => 'Zákaz publikování',
            'account_review' => 'Přezkoumání účtu', 'suspension' => 'Pozastavení', 'permanent_ban' => 'Permanentní ban',
            default => $type,
        };
    }

    function tsc_outcome(string $outcome): string
    {
        $class = match ($outcome) {
            'reject' => 'text-rose-300', 'review' => 'text-amber-200', 'flag' => 'text-sky-300',
            'error' => 'text-orange-300', 'pass' => 'text-emerald-300', default => 'text-zinc-400',
        };

        return '<span class="font-semibold ' . $class . '">' . e($outcome) . '</span>';
    }

    /** Čas z DB (UTC) jako „14. 12. 2026 09:41“. */
    function tsc_time(?string $value, bool $withTime = true): string
    {
        if ($value === null || $value === '') {
            return '–';
        }
        $ts = strtotime($value . ' UTC');
        if ($ts === false) {
            return e($value);
        }
        $tz = new DateTimeZone(date_default_timezone_get());
        $dt = (new DateTimeImmutable('@' . $ts))->setTimezone($tz);

        return '<time datetime="' . e(gmdate('c', $ts)) . '" title="' . e(gmdate('Y-m-d H:i', $ts)) . ' UTC">' . e($dt->format($withTime ? 'j. n. Y H:i' : 'j. n. Y')) . '</time>';
    }

    /** Chybové hlášky služeb bez klíčů a tokenů (kdyby je služba vrátila v textu chyby). */
    function tsc_redact(string $text): string
    {
        return (string) preg_replace('/\b(sk|rk|pk)-[A-Za-z0-9_\-*]{6,}|Bearer\s+\S+/', '[skryto]', $text);
    }

    function tsc_age(int $seconds): string
    {
        return match (true) {
            $seconds < 120 => $seconds . ' s',
            $seconds < 7200 => intdiv($seconds, 60) . ' min',
            $seconds < 172800 => intdiv($seconds, 3600) . ' h',
            default => intdiv($seconds, 86400) . ' d',
        };
    }

    /** @param array<string, mixed>|null $user */
    function tsc_user(?array $user, ?int $fallbackId = null): string
    {
        if ($user === null) {
            return '<span class="text-zinc-500">' . ($fallbackId ? 'hráč #' . (int) $fallbackId . ' (smazaný)' : 'systém') . '</span>';
        }
        $badge = ($user['role'] ?? '') === 'admin' ? ' <span class="chip bg-accent/15 px-1.5! py-0! text-accent">admin</span>' : '';
        $badge .= ($user['status'] ?? '') === 'blocked' ? ' <span class="chip bg-rose-500/15 px-1.5! py-0! text-rose-300">blokovaný</span>' : '';

        return '<a class="font-medium text-zinc-100 hover:text-accent" href="' . e(tsc_url('users', ['id' => $user['public_id']])) . '">@' . e($user['username']) . '</a>' . $badge;
    }

    /** @param array<string, string|int|list<string>> $query */
    function tsc_pager(string $tab, array $query, int $page, int $pages): string
    {
        if ($pages <= 1) {
            return '';
        }
        $html = '<nav class="mt-5 flex items-center justify-between gap-3 text-sm" aria-label="Stránkování">';
        $html .= $page > 1 ? '<a class="btn-ghost h-9!" href="' . e(tsc_url($tab, ['page' => $page - 1] + $query)) . '">' . dartiqo_i('back') . 'Předchozí</a>' : '<span></span>';
        $html .= '<span class="text-xs text-zinc-500">Strana ' . $page . ' z ' . $pages . '</span>';
        $html .= $page < $pages ? '<a class="btn-ghost h-9!" href="' . e(tsc_url($tab, ['page' => $page + 1] + $query)) . '">Další' . dartiqo_i('chevron') . '</a>' : '<span></span>';

        return $html . '</nav>';
    }

    function tsc_stat(string $label, string $value, string $hint = '', string $tone = ''): string
    {
        return '<div class="tile p-4"><dt class="text-xs text-zinc-500">' . e($label) . '</dt><dd class="num mt-1 text-2xl ' . $tone . '">' . $value . '</dd>'
            . ($hint !== '' ? '<p class="mt-1 text-[11px] leading-snug text-zinc-500">' . e($hint) . '</p>' : '') . '</div>';
    }

    /**
     * Skládaný sloupcový graf (inline SVG, bez knihoven). Barvy: schváleno, ke kontrole, zamítnuto.
     *
     * @param list<array{label: string, approved: int, rejected: int, review: int}> $series
     */
    function tsc_chart(array $series): string
    {
        $w = 720;
        $h = 200;
        $pad = 22;
        $n = max(1, count($series));
        $max = 1;
        foreach ($series as $s) {
            $max = max($max, $s['approved'] + $s['rejected'] + $s['review']);
        }
        $slot = ($w - 8) / $n;
        $bar = max(2.0, $slot * .7);
        $every = (int) ceil($n / 12);
        $svg = '<svg viewBox="0 0 ' . $w . ' ' . ($h + $pad) . '" class="h-auto w-full" role="img" aria-label="Výsledky kontrol v čase">';
        foreach ([0.25, 0.5, 0.75, 1] as $g) {
            $y = round($h - $h * $g, 1);
            $svg .= '<line x1="0" x2="' . $w . '" y1="' . $y . '" y2="' . $y . '" stroke="#ffffff12" stroke-width="1"/>';
        }
        $svg .= '<text x="0" y="10" font-size="10" fill="currentColor" opacity=".5">' . $max . '</text>';
        foreach ($series as $i => $s) {
            $x = round(4 + $i * $slot + ($slot - $bar) / 2, 1);
            $y = $h;
            $title = $s['label'] . ': schváleno ' . $s['approved'] . ', ke kontrole ' . $s['review'] . ', zamítnuto ' . $s['rejected'];
            $svg .= '<g><title>' . e($title) . '</title>';
            foreach ([['approved', '#34d399'], ['review', '#fbbf24'], ['rejected', '#fb7185']] as [$key, $color]) {
                if ($s[$key] <= 0) {
                    continue;
                }
                $bh = max(1.5, $s[$key] / $max * ($h - 14));
                $y -= $bh;
                $svg .= '<rect x="' . $x . '" y="' . round($y, 1) . '" width="' . round($bar, 1) . '" height="' . round($bh, 1) . '" rx="2" fill="' . $color . '"/>';
            }
            if ($s['approved'] + $s['rejected'] + $s['review'] === 0) {
                $svg .= '<rect x="' . $x . '" y="' . ($h - 2) . '" width="' . round($bar, 1) . '" height="2" rx="1" fill="#ffffff12"/>';
            }
            $svg .= '</g>';
            if ($i % $every === 0) {
                $svg .= '<text x="' . round($x + $bar / 2, 1) . '" y="' . ($h + 15) . '" font-size="10" text-anchor="middle" fill="currentColor" opacity=".55">' . e($s['label']) . '</text>';
            }
        }

        return $svg . '</svg>';
    }

    /** Krátké shrnutí detailu kroku kontroly (kategorie, skóre, výrazy) — jen pro admina. */
    function tsc_detail(array $detail): string
    {
        $parts = [];
        if (!empty($detail['category'])) {
            $parts[] = '<span class="text-zinc-300">' . e((string) $detail['category']) . '</span>';
        }
        if (!empty($detail['scores']) && is_array($detail['scores'])) {
            arsort($detail['scores']);
            $hits = is_array($detail['hits'] ?? null) ? $detail['hits'] : [];
            $scores = [];
            foreach (array_slice($detail['scores'], 0, 6, true) as $k => $v) {
                $scores[] = '<span class="' . (isset($hits[$k]) ? 'text-rose-300' : 'text-zinc-400') . '">' . e((string) $k) . ' ' . number_format((float) $v, 3) . '</span>';
            }
            $parts[] = implode(' · ', $scores);
        }
        if (!empty($detail['terms']) && is_array($detail['terms'])) {
            $parts[] = 'výrazy: <span class="text-rose-300">' . e(implode(', ', array_slice(array_map('strval', $detail['terms']), 0, 8))) . '</span>';
        }
        if (!empty($detail['evasion']) && is_array($detail['evasion'])) {
            $parts[] = 'obcházení: ' . e(implode(', ', array_map('strval', $detail['evasion'])));
        }
        if (!empty($detail['darts_context']) && is_array($detail['darts_context'])) {
            $parts[] = 'šipkový kontext: ' . e(implode(', ', array_slice(array_map('strval', $detail['darts_context']), 0, 5)));
        }
        foreach (['signals' => 'signály', 'repeats' => 'opakování', 'accounts' => 'účty', 'error' => 'chyba', 'field' => 'pole'] as $key => $label) {
            if (isset($detail[$key]) && $detail[$key] !== '' && !is_array($detail[$key])) {
                $parts[] = $label . ': ' . e((string) $detail[$key]);
            }
        }
        if (!empty($detail['hosts']) && is_array($detail['hosts'])) {
            $parts[] = 'domény: ' . e(implode(', ', array_slice(array_map('strval', $detail['hosts']), 0, 5)));
        }
        if (!empty($detail['unverified'])) {
            $parts[] = 'neověřeno AI';
        }
        if (!empty($detail['cached'])) {
            $parts[] = 'z cache';
        }

        return implode(' <span class="text-zinc-600">|</span> ', $parts);
    }
}
