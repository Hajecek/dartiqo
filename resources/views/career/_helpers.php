<?php

if (!function_exists('career_date')) {
    /** 2026-01-05 → „po 5. 1. 2026“ */
    function career_date(?string $date, bool $weekday = true, bool $year = true): string
    {
        if ($date === null || $date === '') {
            return '–';
        }
        $ts = strtotime($date . ' 12:00:00 UTC');
        $days = ['ne', 'po', 'út', 'st', 'čt', 'pá', 'so'];

        return ($weekday ? $days[(int) gmdate('w', $ts)] . ' ' : '') . (int) gmdate('j', $ts) . '. ' . (int) gmdate('n', $ts) . '.' . ($year ? ' ' . gmdate('Y', $ts) : '');
    }

    function career_month(string $date): string
    {
        $months = ['ledna', 'února', 'března', 'dubna', 'května', 'června', 'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];

        return $months[(int) substr($date, 5, 2) - 1];
    }

    function career_weekday(string $date): string
    {
        $days = ['neděle', 'pondělí', 'úterý', 'středa', 'čtvrtek', 'pátek', 'sobota'];

        return $days[(int) gmdate('w', strtotime($date . ' 12:00:00 UTC'))];
    }

    function career_label(string $group, ?string $value): string
    {
        $labels = [
            'level' => ['amateur' => 'Amatér', 'regional' => 'Regionální hráč', 'qschool' => 'Účastník Q-School', 'tour_card' => 'Profesionál s Tour Card'],
            'difficulty' => ['easy' => 'Lehká', 'normal' => 'Normální', 'hard' => 'Těžká', 'legend' => 'Legenda'],
            'type' => ['realistic' => 'Realistická', 'sandbox' => 'Volná (sandbox)'],
            'ability' => ['dartiqo_stats' => 'Moje statistiky z Dartiqo', 'beginner' => 'Začínající hráč', 'advanced' => 'Pokročilý hráč', 'professional' => 'Profesionál', 'custom' => 'Vlastní nastavení'],
            'tier' => ['amateur' => 'Amatérský', 'regional' => 'Regionální', 'qschool' => 'Q-School', 'development' => 'Development Tour', 'challenge' => 'Challenge Tour', 'protour' => 'ProTour', 'european' => 'European Tour', 'major' => 'Major', 'world_series' => 'World Series', 'other' => 'Ostatní'],
            'event' => ['registration' => 'Registrace', 'tournament_start' => 'Start turnaje', 'round' => 'Zápas v turnaji', 'season_end' => 'Konec sezóny', 'month' => 'Nový měsíc'],
            'status' => ['idle' => 'Připraveno', 'awaiting_decision' => 'Čeká na tvoje rozhodnutí', 'in_match' => 'Rozehraný zápas', 'simulating' => 'Probíhá simulace'],
            'requirement' => ['open' => 'Otevřený pro všechny', 'tour_card' => 'Jen s Tour Card', 'no_tour_card' => 'Jen bez Tour Card', 'invitation' => 'Kvalifikace z žebříčků'],
        ];

        return $labels[$group][$value ?? ''] ?? (string) $value;
    }

    function career_avatar(?string $avatar, string $initials, ?string $accountPhoto = null, string $class = 'size-12 text-base'): string
    {
        if ($avatar === 'account' && $accountPhoto) {
            return '<span class="grid shrink-0 place-items-center overflow-hidden rounded-2xl bg-accent ' . e($class) . '"><img class="size-full object-cover" src="' . e(url('/' . ltrim($accountPhoto, '/'))) . '" alt=""></span>';
        }
        $icons = ['dart' => 'target', 'target' => 'target', 'flame' => 'flame', 'crown' => 'trophy', 'bolt' => 'bolt', 'star' => 'flag'];
        $icon = $icons[$avatar ?? ''] ?? null;

        return '<span class="grid shrink-0 place-items-center rounded-2xl bg-accent font-bold text-black [&_svg]:size-1/2 ' . e($class) . '">' . ($icon !== null && $avatar !== 'dart' ? dartiqo_i($icon) : e($initials)) . '</span>';
    }

    /**
     * Fotka hráče kariéry: ty = fotka z účtu Dartiqo, skutečný hráč PDC = fotka z Wikimedia Commons,
     * jinak kolečko s iniciálami (barva podle hráče). Žádné vymyšlené obličeje.
     *
     * @param array<string, mixed> $player řádek hráče z API (id, name, is_user, photo)
     */
    function career_player_photo(array $player, ?string $accountPhoto = null, string $class = 'size-9 text-xs'): string
    {
        $name = (string) ($player['name'] ?? '');
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $initials = mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1) . mb_substr(end($parts) ?: '', 0, 1));
        $src = null;
        if (!empty($player['is_user']) && $accountPhoto) {
            $src = url('/' . ltrim($accountPhoto, '/'));
        } elseif (!empty($player['photo'])) {
            $src = (string) $player['photo'];
        }
        if ($src !== null) {
            return '<span class="block shrink-0 overflow-hidden rounded-full bg-white/[.06] ' . e($class) . '"><img class="size-full object-cover object-top" src="' . e($src) . '" alt="" loading="lazy" referrerpolicy="no-referrer"></span>';
        }
        $hue = ((int) ($player['id'] ?? 0) * 47) % 360;

        return '<span class="grid shrink-0 place-items-center rounded-full font-semibold text-white/90 ' . e($class) . '" style="background: hsl(' . $hue . ' 35% 30%)" aria-hidden="true">' . e($initials) . '</span>';
    }
}
