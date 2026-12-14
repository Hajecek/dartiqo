<?php
use App\Safety\Admin\KeywordRepository as K;

/** @var array{items: list<array<string, mixed>>, total: int, page: int, pages: int, counts: array<string, int>} $keywords @var array<string, mixed> $filters @var array<string, mixed>|null $edit */
$query = array_diff_key($filters, ['page' => 1]);
$back = '/app/admin/safety/keywords?' . http_build_query(array_filter($query, static fn (mixed $v): bool => $v !== '') + ['page' => (int) $keywords['page']]);
$langLabel = ['any' => 'všechny', 'cs' => 'čeština', 'sk' => 'slovenština', 'en' => 'angličtina', 'de' => 'němčina', 'nl' => 'nizozemština', 'pl' => 'polština'];
$modeLabel = ['word' => 'celé slovo', 'prefix' => 'předpona', 'phrase' => 'fráze'];
$actionLabel = ['reject' => 'zamítnout', 'review' => 'ruční kontrola', 'flag' => 'jen zaznamenat'];
$f = $edit ?? ['id' => 0, 'list' => 'blacklist', 'term' => '', 'language' => 'cs', 'match_mode' => 'word', 'severity' => 'MEDIUM', 'action' => 'reject', 'category' => 'profanity', 'active' => 1, 'note' => ''];
$sel = static fn (string $name, array $options, string $current, array $labels = []): string => '<select name="' . $name . '">' . implode('', array_map(static fn (string $o): string => '<option value="' . e($o) . '"' . ($o === $current ? ' selected' : '') . '>' . e($labels[$o] ?? $o) . '</option>', $options)) . '</select>';
?>
<section class="mt-6 grid gap-4 lg:grid-cols-12">
<form method="post" action="<?= e(url('/app/admin/safety/keywords/save')) ?>" class="panel grid gap-3 lg:col-span-5" id="keyword-form">
<?= tsc_csrf($back) ?><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
<h2 class="text-lg"><?= $edit ? 'Upravit výraz #' . (int) $f['id'] : 'Nový výraz' ?></h2>
<p class="text-xs text-zinc-500">Výraz se před porovnáním normalizuje (malá písmena, bez diakritiky, náhrady číslic a symbolů), stačí základní tvar. Whitelist povolí výraz, který by jinak zachytil blacklist.</p>
<label class="m-0!"><span class="mb-1 block">Výraz</span><input name="term" value="<?= e((string) $f['term']) ?>" required minlength="2" maxlength="120"></label>
<div class="grid grid-cols-2 gap-3">
<label class="m-0!"><span class="mb-1 block">Seznam</span><?= $sel('list', K::LISTS, (string) $f['list']) ?></label>
<label class="m-0!"><span class="mb-1 block">Jazyk</span><?= $sel('language', K::LANGUAGES, (string) $f['language'], $langLabel) ?></label>
<label class="m-0!"><span class="mb-1 block">Shoda</span><?= $sel('match_mode', K::MODES, (string) $f['match_mode'], $modeLabel) ?></label>
<label class="m-0!"><span class="mb-1 block">Závažnost</span><?= $sel('severity', K::SEVERITIES, (string) $f['severity']) ?></label>
<label class="m-0!"><span class="mb-1 block">Akce</span><?= $sel('action', K::ACTIONS, (string) $f['action'], $actionLabel) ?></label>
<label class="m-0!"><span class="mb-1 block">Kategorie</span><input name="category" value="<?= e((string) $f['category']) ?>" required maxlength="40" pattern="[a-z0-9_/\-]{2,40}"></label>
</div>
<label class="m-0!"><span class="mb-1 block">Poznámka</span><input name="note" value="<?= e((string) ($f['note'] ?? '')) ?>" maxlength="255"></label>
<label class="m-0! flex items-center gap-2 text-sm text-zinc-300"><input type="checkbox" name="active" value="1"<?= (int) $f['active'] === 1 ? ' checked' : '' ?> class="accent-[#faff00]">Aktivní</label>
<div class="flex gap-2"><button class="btn-primary h-10!" type="submit"><?= $edit ? 'Uložit změny' : 'Přidat výraz' ?></button><?php if ($edit): ?><a class="btn-ghost h-10!" href="<?= e(tsc_url('keywords', $query)) ?>">Zrušit úpravu</a><?php endif; ?></div>
</form>

<div class="panel lg:col-span-7">
<h2 class="text-lg">Slovník</h2>
<dl class="mt-3 grid grid-cols-4 gap-3 text-sm [&_dt]:text-xs [&_dt]:text-zinc-500 [&_dd]:num [&_dd]:text-xl">
<div><dt>Celkem</dt><dd><?= (int) $keywords['counts']['total'] ?></dd></div>
<div><dt>Blacklist</dt><dd><?= (int) $keywords['counts']['blacklist'] ?></dd></div>
<div><dt>Whitelist</dt><dd><?= (int) $keywords['counts']['whitelist'] ?></dd></div>
<div><dt>Vypnuté</dt><dd><?= (int) $keywords['counts']['inactive'] ?></dd></div>
</dl>
<form method="get" action="<?= e(tsc_url('keywords')) ?>" class="mt-4 grid gap-2 sm:grid-cols-[minmax(0,1fr)_8rem_8rem_7rem_auto] sm:items-end">
<label class="m-0!"><span class="mb-1 block">Hledat</span><input name="q" value="<?= e((string) $filters['q']) ?>" maxlength="120" placeholder="výraz, kategorie, poznámka"></label>
<label class="m-0!"><span class="mb-1 block">Seznam</span><select name="list"><option value="">vše</option><?php foreach (K::LISTS as $l): ?><option<?= $filters['list'] === $l ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
<label class="m-0!"><span class="mb-1 block">Jazyk</span><select name="language"><option value="">vše</option><?php foreach (K::LANGUAGES as $l): ?><option value="<?= $l ?>"<?= $filters['language'] === $l ? ' selected' : '' ?>><?= e($langLabel[$l]) ?></option><?php endforeach; ?></select></label>
<label class="m-0!"><span class="mb-1 block">Stav</span><select name="active"><option value="">vše</option><option value="1"<?= $filters['active'] === '1' ? ' selected' : '' ?>>aktivní</option><option value="0"<?= $filters['active'] === '0' ? ' selected' : '' ?>>vypnuté</option></select></label>
<button class="btn-ghost h-12!" type="submit">Filtrovat</button>
</form>
</div>
</section>

<section class="panel mt-4">
<p class="text-sm text-zinc-400">Nalezeno: <strong class="text-zinc-100"><?= (int) $keywords['total'] ?></strong></p>
<?php if ($keywords['items'] === []): ?>
<p class="mt-3 text-sm text-zinc-400">Žádný výraz neodpovídá filtru.</p>
<?php else: ?>
<div class="mt-3 overflow-x-auto">
<table class="w-full min-w-[820px] text-left text-sm [&_td]:py-2 [&_td]:pr-3 [&_th]:pb-2 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>Výraz</th><th>Seznam</th><th>Jazyk</th><th>Shoda</th><th>Závažnost</th><th>Akce</th><th>Kategorie</th><th>Stav</th><th></th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($keywords['items'] as $k): ?>
<tr class="<?= (int) $k['active'] === 1 ? '' : 'opacity-55' ?>">
<td><strong><?= e((string) $k['term']) ?></strong><?= $k['note'] ? '<small class="block text-xs text-zinc-500">' . e((string) $k['note']) . '</small>' : '' ?></td>
<td class="<?= $k['list'] === 'whitelist' ? 'text-emerald-300' : '' ?>"><?= e((string) $k['list']) ?></td>
<td><?= e((string) $k['language']) ?></td>
<td class="text-xs"><?= e($modeLabel[(string) $k['match_mode']] ?? (string) $k['match_mode']) ?></td>
<td><?= tsc_severity((string) $k['severity']) ?></td>
<td class="text-xs"><?= e($actionLabel[(string) $k['action']] ?? (string) $k['action']) ?></td>
<td><code class="text-xs"><?= e((string) $k['category']) ?></code></td>
<td>
<form method="post" action="<?= e(url('/app/admin/safety/keywords/' . (int) $k['id'] . '/toggle')) ?>"><?= tsc_csrf($back) ?><input type="hidden" name="active" value="<?= (int) $k['active'] === 1 ? '0' : '1' ?>"><button class="text-xs font-semibold <?= (int) $k['active'] === 1 ? 'text-emerald-300' : 'text-zinc-500' ?> hover:underline" type="submit" title="Přepnout"><?= (int) $k['active'] === 1 ? 'aktivní' : 'vypnutý' ?></button></form>
</td>
<td class="whitespace-nowrap">
<a class="text-xs font-semibold text-zinc-300 hover:text-accent" href="<?= e(tsc_url('keywords', ['edit' => (int) $k['id']] + $query + ['page' => $keywords['page']])) ?>#keyword-form">Upravit</a>
<details class="relative inline-block">
<summary class="ml-2 cursor-pointer list-none text-xs font-semibold text-rose-300">Smazat</summary>
<form method="post" action="<?= e(url('/app/admin/safety/keywords/' . (int) $k['id'] . '/delete')) ?>" class="absolute right-0 z-10 mt-1 grid w-56 gap-2 rounded-2xl bg-zinc-900 p-3 shadow-xl ring-1 ring-white/10">
<?= tsc_csrf($back) ?>
<p class="text-xs text-zinc-300">Smazat výraz „<?= e((string) $k['term']) ?>“? Změna se zapíše do auditu. Místo smazání ho můžeš jen vypnout.</p>
<button class="btn-ghost h-9! border-rose-400/40! text-rose-300!" type="submit">Ano, smazat</button>
</form>
</details>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?= tsc_pager('keywords', $query, $keywords['page'], $keywords['pages']) ?>
<?php endif; ?>
</section>
