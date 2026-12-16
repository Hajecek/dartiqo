<?php
/** Pomocné funkce šablon Tournament Radar Control Center. */

if (!function_exists('tr_url')) {
    function tr_url(string $tab = 'overview', array $query = []): string
    {
        $query = array_filter($query, static fn (mixed $v): bool => $v !== '' && $v !== null && $v !== []);

        return url('/app/admin/tournaments' . ($tab === 'overview' ? '' : '/' . $tab)) . ($query !== [] ? '?' . http_build_query($query) : '');
    }

    function tr_here(): string
    {
        $q = (string) ($_SERVER['QUERY_STRING'] ?? '');

        return app()->request()->path() . ($q !== '' ? '?' . $q : '');
    }

    function tr_form(string $op, string $inner, string $class = 'inline', ?string $confirm = null): string
    {
        return '<form method="post" class="' . $class . '" action="' . e(url('/app/admin/tournaments/action/' . $op)) . '"'
            . ($confirm !== null ? ' onsubmit="return confirm(' . e(json_encode($confirm, JSON_UNESCAPED_UNICODE)) . ')"' : '') . '>'
            . '<input type="hidden" name="_csrf" value="' . e(auth()->csrfToken()) . '"><input type="hidden" name="_back" value="' . e(tr_here()) . '">' . $inner . '</form>';
    }

    function tr_hidden(array $fields): string
    {
        $h = '';
        foreach ($fields as $k => $v) {
            $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
        }

        return $h;
    }

    function tr_btn(string $label, string $class = 'btn-ghost h-9!', string $name = '', string $value = ''): string
    {
        return '<button type="submit" class="' . $class . '"' . ($name !== '' ? ' name="' . e($name) . '" value="' . e($value) . '"' : '') . '>' . e($label) . '</button>';
    }

    function tr_stat(string $label, string $value, string $hint = '', string $tone = ''): string
    {
        return '<div class="tile p-4"><dt class="text-xs text-zinc-500">' . e($label) . '</dt><dd class="num mt-1 text-2xl ' . $tone . '">' . e($value) . '</dd>'
            . ($hint !== '' ? '<p class="mt-1 text-[11px] leading-snug text-zinc-500">' . e($hint) . '</p>' : '') . '</div>';
    }

    function tr_status(string $s): string
    {
        [$label, $class] = match ($s) {
            'published' => ['Publikováno', 'bg-emerald-500/15 text-emerald-300'],
            'updated' => ['Aktualizováno', 'bg-emerald-500/15 text-emerald-300'],
            'verified' => ['Ověřeno', 'bg-emerald-500/10 text-emerald-200'],
            'pending_review' => ['Ke kontrole', 'bg-amber-500/15 text-amber-200'],
            'postponed' => ['Odloženo', 'bg-sky-500/15 text-sky-300'],
            'cancelled' => ['Zrušeno', 'bg-rose-500/15 text-rose-300'],
            'rejected' => ['Zamítnuto', 'bg-rose-500/15 text-rose-300'],
            'archived' => ['Archiv', 'bg-white/10 text-zinc-400'],
            'active' => ['Aktivní', 'bg-emerald-500/15 text-emerald-300'],
            'pending' => ['Čeká', 'bg-amber-500/15 text-amber-200'],
            'failed' => ['Chyba', 'bg-rose-500/15 text-rose-300'],
            'blocked' => ['Blokováno', 'bg-rose-500/15 text-rose-300'],
            'paused' => ['Pozastaveno', 'bg-white/10 text-zinc-400'],
            'done' => ['Hotovo', 'bg-emerald-500/15 text-emerald-300'],
            'running' => ['Běží', 'bg-sky-500/15 text-sky-300'],
            'queued' => ['Ve frontě', 'bg-white/10 text-zinc-300'],
            'skipped' => ['Přeskočeno', 'bg-white/10 text-zinc-400'],
            'approved' => ['Schváleno', 'bg-emerald-500/15 text-emerald-300'],
            default => [$s, 'bg-white/10 text-zinc-300'],
        };

        return '<span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ' . $class . '">' . e($label) . '</span>';
    }

    function tr_type(string $t): string
    {
        $class = match ($t) { 'STEEL' => 'bg-sky-500/15 text-sky-300', 'SOFT' => 'bg-fuchsia-500/15 text-fuchsia-300', 'BOTH' => 'bg-violet-500/15 text-violet-300', default => 'bg-white/10 text-zinc-400' };

        return '<span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ' . $class . '">' . e($t) . '</span>';
    }

    function tr_date(?string $d, ?string $time = null): string
    {
        if ($d === null) {
            return '<span class="text-zinc-500">bez data</span>';
        }

        return e(date('j. n. Y', strtotime($d)) . ($time !== null ? ' ' . substr($time, 0, 5) : ''));
    }

    function tr_ago(?string $utc): string
    {
        if ($utc === null) {
            return '–';
        }
        $s = time() - strtotime($utc . ' UTC');
        if ($s < 90) {
            return 'před chvílí';
        }
        if ($s < 5400) {
            return 'před ' . round($s / 60) . ' min';
        }
        if ($s < 172800) {
            return 'před ' . round($s / 3600) . ' h';
        }

        return 'před ' . round($s / 86400) . ' dny';
    }

    function tr_usd(float $v): string
    {
        return '$' . number_format($v, $v < 1 ? 4 : 2, '.', ' ');
    }

    function tr_link(?string $url, int $max = 48): string
    {
        if ($url === null || $url === '') {
            return '<span class="text-zinc-500">–</span>';
        }
        $label = preg_replace('#^https?://(www\.)?#', '', $url) ?? $url;

        return '<a class="text-sky-300 hover:underline" href="' . e($url) . '" target="_blank" rel="noopener noreferrer nofollow">' . e(mb_strimwidth($label, 0, $max, '…')) . '</a>';
    }

    function tr_table_class(): string
    {
        return 'w-full text-left text-sm [&_td]:py-2 [&_td]:pr-3 [&_td]:align-top [&_th]:pb-2 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500 [&_tr]:border-b [&_tr]:border-white/5';
    }
}
