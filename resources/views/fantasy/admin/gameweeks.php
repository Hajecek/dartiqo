<?php
/** @var array<string, mixed>|null $detail */
$labels = ['UPCOMING' => 'Zveřejnit', 'OPEN' => 'Otevřít', 'LOCKED' => 'Uzamknout', 'COMPLETED' => 'Uzavřít', 'SUSPENDED' => 'Pozastavit', 'POSTPONED' => 'Odložit',
    'CANCELLED' => 'Zrušit', 'IN_PROGRESS' => 'Obnovit (probíhá)', 'VERIFYING' => 'Obnovit (ověřování)', 'DRAFT' => 'Zpět na DRAFT'];
$engine = ['UPCOMING' => 'publish', 'LOCKED' => 'lock', 'COMPLETED' => 'settle'];
/** Tlačítka přechodů: běžné kroky jdou přes engine (stejné kontroly jako CRON), mimořádné vyžadují důvod. */
$actions = static function (array $g, array $transitions) use ($labels, $engine): string {
    $id = (int) $g['id'];
    $html = '';
    foreach ($transitions as $to) {
        if ($to === 'OPEN' && in_array($g['status'], ['UPCOMING'], true)) {
            $html .= fa_form('gw_action', tr_hidden(['gameweek' => $id, 'do' => 'open']) . '<div class="flex gap-1">' . fa_reason('Jen při vynuceném otevření: důvod', 'w-56', false) . tr_btn('Otevřít', 'btn-primary h-8!') . '</div>', 'inline', 'Otevřít kolo? Zafixuje se snímek cen a pravidel.');
        } elseif (isset($engine[$to]) && !($to === 'LOCKED' && $g['status'] === 'SUSPENDED')) {
            $html .= fa_form('gw_action', tr_hidden(['gameweek' => $id, 'do' => $engine[$to]]) . tr_btn($labels[$to], $to === 'COMPLETED' ? 'btn-primary h-8!' : 'btn-ghost h-8!'), 'inline', $labels[$to] . ' kolo?');
        } elseif ($to !== 'DRAFT' || $g['status'] !== 'UPCOMING') {
            $html .= fa_form('gw_action', tr_hidden(['gameweek' => $id, 'do' => $to]) . '<div class="flex gap-1">' . fa_reason('Důvod', 'w-44') . tr_btn($labels[$to] ?? $to, $to === 'CANCELLED' ? 'btn-ghost h-8! text-rose-300!' : 'btn-ghost h-8!') . '</div>', 'inline',
                $to === 'CANCELLED' ? 'Zrušit kolo? Sestavy budou VOID, nasazení uvolněná a karty vrácené. Nelze vrátit.' : $labels[$to] . ' kolo?');
        }
    }

    return $html;
};
?>
<?php if ($detail !== null):
$g = $detail['gameweek'];
$r = $detail['readiness'];
?>
<p class="mt-6 text-sm"><a class="text-sky-300 hover:underline" href="<?= e(fa_url('gameweeks', ['season' => (int) $g['season_id']])) ?>">← Herní kola</a></p>
<section class="panel mt-3">
<div class="flex flex-wrap items-start justify-between gap-3">
<div><h2 class="text-lg">#<?= (int) $g['sequence'] ?> <?= e($g['name']) ?> <?= fa_badge($g['status']) ?></h2>
<p class="mt-1 text-xs text-zinc-500">Uzávěrka <?= e((string) ($g['deadline_at'] ?? '–')) ?> UTC · <?= e((string) ($g['starts_at'] ?? '–')) ?> – <?= e((string) ($g['ends_at'] ?? '–')) ?> · profil <?= e($g['scoring_profile']) ?> · násobič <?= e((string) $g['tournament_multiplier']) ?> · data <?= fa_badge($g['data_verification']) ?></p>
<?php if ($g['status_reason']): ?><p class="mt-1 text-xs text-amber-200">Důvod stavu: <?= e($g['status_reason']) ?></p><?php endif; ?></div>
<div class="flex flex-wrap gap-2"><?= $actions($g, $detail['transitions']) ?></div>
</div>
<?php if (in_array($g['status'], ['LOCKED', 'IN_PROGRESS', 'VERIFYING', 'COMPLETED'], true)): ?>
<div class="mt-4 border-t border-white/5 pt-3"><?= fa_form('gw_rescore', tr_hidden(['gameweek' => (int) $g['id']]) . '<div class="flex flex-wrap items-center gap-2">' . fa_reason('Důvod přepočtu') . tr_btn('Bezpečně přepočítat body', 'btn-ghost h-8!') . '<span class="text-[11px] text-zinc-500">Idempotentní; ze snímku sestav a uzamčených pravidel. U uzavřeného kola opraví i odměny.</span></div>', 'block', 'Přepočítat body kola?') ?></div>
<?php endif; ?>
</section>

<?php if (in_array($g['status'], ['DRAFT', 'UPCOMING'], true)): ?>
<section class="panel mt-4">
<h2 class="text-lg">Úprava kola</h2>
<?= fa_form('gw_update', tr_hidden(['gameweek' => (int) $g['id']]) . '<div class="mt-3 flex flex-wrap gap-2"><input name="name" value="' . e($g['name']) . '" required minlength="3" maxlength="120" class="w-80 text-sm"><select name="profile" class="w-auto! text-sm">'
    . implode('', array_map(static fn (string $p): string => '<option' . ($p === $g['scoring_profile'] ? ' selected' : '') . '>' . $p . '</option>', ['BASIC', 'ADVANCED'])) . '</select>' . tr_btn('Uložit', 'btn-primary h-9!') . '</div>', 'block') ?>
<p class="mt-2 text-xs text-zinc-500">Po otevření má kolo zafixovaný snímek pravidel a cen – pak už upravit nejde.</p>
</section>
<?php endif; ?>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
<section class="panel">
<h2 class="text-lg">Připravenost <?= $r['ready'] ? fa_badge('OK') : fa_badge('CHYBÍ') ?></h2>
<?php if ($r['reasons'] === []): ?><p class="mt-2 text-sm text-emerald-300">Kolo jde otevřít.</p><?php endif; ?>
<ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-zinc-300"><?php foreach ($r['reasons'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul>
</section>
<section class="panel">
<h2 class="text-lg">Startovní listiny</h2>
<?php foreach ($detail['entry_lists'] as $t): ?>
<div class="mt-3 border-t border-white/5 pt-3 first:border-0 first:pt-0">
<div class="flex flex-wrap items-center justify-between gap-2"><b class="text-sm"><?= e($t['name']) ?><?php if (in_array($g['status'], ['DRAFT', 'UPCOMING'], true) && count($detail['entry_lists']) > 1): ?> <?= fa_form('gw_remove_tournament', tr_hidden(['gameweek' => (int) $g['id'], 'tournament' => (int) $t['id']]) . tr_btn('odebrat z kola', 'text-[11px] text-rose-300 hover:underline'), 'inline', 'Odebrat turnaj z kola?') ?><?php endif; ?></b>
<?php if ($t['pending'] > 0): ?><?= fa_form('entry_approve', tr_hidden(['tournament' => (int) $t['id']]) . '<div class="flex gap-1"><input name="note" required minlength="5" maxlength="400" placeholder="Zdroj (URL oficiální listiny)" class="h-8! w-56 text-xs">' . tr_btn('Schválit (' . $t['pending'] . ')', 'btn-primary h-8!') . '</div>', 'inline', 'Schválit startovní listinu jako VERIFIED? Ověř ji podle oficiálního zdroje.') ?><?php endif; ?></div>
<p class="mt-1 text-xs text-zinc-400"><?php foreach ($t['counts'] as $c): ?><?= e($c['status']) ?> <?= fa_badge($c['verification']) ?> <?= (int) $c['n'] ?> &nbsp; <?php endforeach; ?><?= $t['counts'] === [] ? 'zatím nezveřejněná' : '' ?></p>
</div>
<?php endforeach; ?>
</section>
</div>

<section class="panel mt-4">
<h2 class="text-lg">Zafixovaná pravidla kola</h2>
<?php if ($detail['rules'] === null): ?><p class="mt-2 text-sm text-zinc-500">Zatím nezafixovaná – vzniknou při otevření kola.</p>
<?php else: ?><p class="mt-1 text-xs text-zinc-500">Zamčeno <?= e((string) $detail['rules']['locked_at']) ?> · otisk <code><?= e(substr((string) $detail['rules']['hash'], 0, 16)) ?>…</code>. Změny nastavení ani nové verze bodování tento snímek nemění.</p><?= fa_json($detail['rules']['json']) ?><?php endif; ?>
</section>

<?php else: ?>
<section class="panel mt-6 overflow-x-auto">
<div class="flex flex-wrap items-center justify-between gap-2">
<h2 class="text-lg">Herní kola <?= $season ? '· ' . e($season['name']) : '' ?></h2>
<nav class="flex flex-wrap gap-1 text-xs"><?php foreach ($seasons as $s): ?><a class="rounded-full px-2 py-1 <?= $season && (int) $s['id'] === (int) $season['id'] ? 'bg-white/15' : 'bg-white/5' ?>" href="<?= e(fa_url('gameweeks', ['season' => (int) $s['id']])) ?>"><?= e($s['code']) ?></a><?php endforeach; ?></nav>
</div>
<?php if ($season === null): ?><p class="mt-3 text-sm text-zinc-500">Nejdřív založ sezónu.</p><?php else: ?>
<table class="mt-3 <?= tr_table_class() ?> min-w-[980px]">
<tr><th>#</th><th>Kolo</th><th>Stav</th><th>Uzávěrka (UTC)</th><th>Turnaje</th><th>Pravidla</th><th>Sestavy</th><th>Akce</th></tr>
<?php foreach ($gameweeks as $g): ?>
<tr><td class="num"><?= (int) $g['sequence'] ?></td><td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('gameweeks', ['id' => (int) $g['id']])) ?>"><?= e($g['name']) ?></a><div class="text-[11px] text-zinc-500"><?= e($g['competition']) ?> · <?= e($g['scoring_profile']) ?></div></td>
<td><?= fa_badge($g['status']) ?></td><td class="text-xs"><?= e((string) ($g['deadline_at'] ?? '–')) ?></td>
<td class="text-xs"><?php foreach ($g['tournaments'] as $t): ?><div><?= e($t['name']) ?> <?= $t['verification_status'] !== 'VERIFIED' ? fa_badge($t['verification_status']) : '' ?></div><?php endforeach; ?></td>
<td class="text-xs"><?= $g['rules_hash'] ? 'v' . (int) $g['rule_version'] . ' · <code>' . e(substr((string) $g['rules_hash'], 0, 8)) . '</code>' : '<span class="text-zinc-500">–</span>' ?></td>
<td class="num"><?= (int) $g['lineups'] ?></td>
<td><div class="flex flex-wrap gap-1"><?= $actions($g, array_values(array_intersect($g['transitions'], ['UPCOMING', 'OPEN', 'LOCKED', 'SUSPENDED']))) ?></div></td></tr>
<?php endforeach; ?>
<?php if ($gameweeks === []): ?><tr><td colspan="8" class="text-zinc-500">Žádná kola. Založ je níže nebo z návrhu kalendáře v Turnaje a data.</td></tr><?php endif; ?>
</table>
<?php endif; ?>
</section>

<?php if ($season !== null): ?>
<section class="panel mt-4">
<h2 class="text-lg">Nové kolo</h2>
<p class="mt-1 text-xs text-zinc-500">Jen z turnajů sezóny PDC <?= (int) $season['pro_season'] ?>, které jsou pro Fantasy povolené a nejsou v jiném kole. Termíny se nedomýšlejí: kolo jde zveřejnit až s ověřenými termíny.</p>
<?php if ($free_tournaments === []): ?><p class="mt-3 text-sm text-zinc-500">Žádné volné turnaje.</p><?php else: ?>
<?= fa_form('gw_create', tr_hidden(['season' => (int) $season['id']]) . '<div class="mt-3 flex flex-wrap gap-2"><input name="name" required minlength="3" maxlength="120" placeholder="Název kola" class="w-80 text-sm"><select name="profile" class="w-auto! text-sm"><option>BASIC</option><option>ADVANCED</option></select><select name="special" class="w-auto! text-sm"><option value="">Hlavní soutěž</option><option value="PREMIER_LEAGUE">Premier League Fantasy</option></select></div>'
    . '<div class="mt-3 grid max-h-72 gap-1 overflow-auto sm:grid-cols-2">' . implode('', array_map(static fn (array $t): string => '<label class="m-0! flex items-center gap-2 text-xs"><input type="checkbox" name="tournaments[]" value="' . (int) $t['id'] . '"> ' . e($t['name']) . ' <span class="text-zinc-500">' . e((string) ($t['start_date'] ?? 'TBC')) . '</span> ' . ($t['verification_status'] !== 'VERIFIED' ? fa_badge($t['verification_status']) : '') . '</label>', $free_tournaments)) . '</div>'
    . '<div class="mt-3">' . tr_btn('Založit kolo (DRAFT)', 'btn-primary h-9!') . '</div>', 'block') ?>
<?php endif; ?>
</section>
<?php endif; ?>
<?php endif; ?>
