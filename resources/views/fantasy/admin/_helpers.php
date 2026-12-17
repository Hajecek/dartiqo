<?php
/** Pomocné funkce šablon Fantasy › Datové zdroje (tabulky, statistiky a data přebírá z Tournament Radar helperů). */
require_once __DIR__ . '/../../tournaments/admin/_helpers.php';

if (!function_exists('fa_url')) {
    function fa_url(string $tab = 'overview', array $query = []): string
    {
        $query = array_filter($query, static fn (mixed $v): bool => $v !== '' && $v !== null && $v !== 0);

        return url('/app/admin/fantasy' . ($tab === 'overview' ? '' : '/' . $tab)) . ($query !== [] ? '?' . http_build_query($query) : '');
    }

    function fa_form(string $op, string $inner, string $class = 'inline', ?string $confirm = null): string
    {
        return '<form method="post" class="' . $class . '" action="' . e(url('/app/admin/fantasy/action/' . $op)) . '"'
            . ($confirm !== null ? ' onsubmit="return confirm(' . e(json_encode($confirm, JSON_UNESCAPED_UNICODE)) . ')"' : '') . '>'
            . '<input type="hidden" name="_csrf" value="' . e(auth()->csrfToken()) . '"><input type="hidden" name="_back" value="' . e(tr_here()) . '">' . $inner . '</form>';
    }

    function fa_badge(?string $s): string
    {
        $s = (string) $s;
        $class = match ($s) {
            'VERIFIED', 'SUCCEEDED', 'OK', 'COMPLETED', 'PRIMARY', 'ALLOWED', 'CONFIRMED' => 'bg-emerald-500/15 text-emerald-300',
            'PROVISIONAL', 'QUEUED', 'PARTIAL', 'SECONDARY', 'DEGRADED', 'UNCONFIRMED', 'RETRY', 'WARN' => 'bg-amber-500/15 text-amber-200',
            'CONFLICT', 'FAILED', 'DEAD', 'DOWN', 'REJECTED', 'FORBIDDEN', 'RESTRICTED', 'WITHDRAWN', 'ERROR', 'CANCELLED' => 'bg-rose-500/15 text-rose-300',
            'RUNNING', 'IN_PROGRESS', 'INFO' => 'bg-sky-500/15 text-sky-300',
            default => 'bg-white/10 text-zinc-300',
        };

        return '<span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ' . $class . '">' . e($s === '' ? '–' : $s) . '</span>';
    }

    /** Zaškrtávátko s pomocným polem __present_*, aby šlo poznat i vypnutí. */
    function fa_check(string $field, bool $on, string $label, string $prefix = ''): string
    {
        $n = static fn (string $f): string => $prefix === '' ? $f : $prefix . '[' . $f . ']';

        return '<label class="m-0! flex items-center gap-2 text-xs"><input type="hidden" name="' . e($n('__present_' . $field)) . '" value="1"><input type="checkbox" name="' . e($n($field)) . '" value="1"' . ($on ? ' checked' : '') . '>' . e($label) . '</label>';
    }
}
