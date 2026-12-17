<?php
/** Pomocné funkce šablon Fantasy › Datové zdroje (tabulky, statistiky a data přebírá z Tournament Radar helperů). */
require_once __DIR__ . '/../../tournaments/admin/_helpers.php';

if (!function_exists('fa_url')) {
    function fa_url(string $tab = 'game', array $query = []): string
    {
        $query = array_filter($query, static fn (mixed $v): bool => $v !== '' && $v !== null && $v !== 0);

        return url('/app/admin/fantasy' . ($tab === 'game' ? '' : '/' . $tab)) . ($query !== [] ? '?' . http_build_query($query) : '');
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
            'VERIFIED', 'SUCCEEDED', 'OK', 'COMPLETED', 'PRIMARY', 'ALLOWED', 'CONFIRMED', 'ACTIVE', 'OPEN', 'FINAL', 'APPLIED' => 'bg-emerald-500/15 text-emerald-300',
            'PROVISIONAL', 'QUEUED', 'PARTIAL', 'SECONDARY', 'DEGRADED', 'UNCONFIRMED', 'RETRY', 'WARN', 'DRAFT', 'UPCOMING', 'VERIFYING', 'SUSPENDED', 'POSTPONED', 'PENDING', 'MANUAL_REVIEW' => 'bg-amber-500/15 text-amber-200',
            'CONFLICT', 'FAILED', 'DEAD', 'DOWN', 'REJECTED', 'FORBIDDEN', 'RESTRICTED', 'WITHDRAWN', 'ERROR', 'CANCELLED' => 'bg-rose-500/15 text-rose-300',
            'RUNNING', 'IN_PROGRESS', 'INFO', 'LOCKED', 'ADMIN' => 'bg-sky-500/15 text-sky-300',
            default => 'bg-white/10 text-zinc-300',
        };

        return '<span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ' . $class . '">' . e($s === '' ? '–' : $s) . '</span>';
    }

    function fa_money(int|string|null $v): string
    {
        return $v === null ? '–' : '£' . number_format(((int) $v) / 1_000_000, 2, '.', ' ') . 'M';
    }

    /** Pole „důvod“ pro auditované zásahy (min. 5 znaků). */
    function fa_reason(string $placeholder = 'Důvod (zapíše se do auditu)', string $width = 'w-64', bool $required = true): string
    {
        return '<input name="reason"' . ($required ? ' required minlength="5"' : '') . ' maxlength="400" placeholder="' . e($placeholder) . '" class="h-8! ' . $width . ' text-xs">';
    }

    function fa_json(mixed $v): string
    {
        return '<pre class="mt-2 max-h-80 overflow-auto rounded-xl bg-black/30 p-3 text-[11px]">' . e((string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . '</pre>';
    }

    /** Zaškrtávátko s pomocným polem __present_*, aby šlo poznat i vypnutí. */
    function fa_check(string $field, bool $on, string $label, string $prefix = ''): string
    {
        $n = static fn (string $f): string => $prefix === '' ? $f : $prefix . '[' . $f . ']';

        return '<label class="m-0! flex items-center gap-2 text-xs"><input type="hidden" name="' . e($n('__present_' . $field)) . '" value="1"><input type="checkbox" name="' . e($n($field)) . '" value="1"' . ($on ? ' checked' : '') . '>' . e($label) . '</label>';
    }
}
