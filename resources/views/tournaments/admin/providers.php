<?php /** @var list<array<string, mixed>> $providers */ ?>
<p class="mt-6 text-sm text-zinc-400">API klíče jsou jen v <code>.env</code> na serveru (OPENAI_API_KEY, SERPAPI_KEY, APIFY_TOKEN) – administrace je nikdy nezobrazuje ani neukládá. Placené služby jsou volitelné a vypnuté, dokud je nezapneš.</p>
<div class="mt-4 grid gap-4 lg:grid-cols-2">
<?php foreach ($providers as $p): ?>
<section class="panel">
<div class="flex items-start justify-between gap-3">
<div><h2 class="text-base"><?= e($p['label']) ?> <?= $p['paid'] ? '<span class="ml-1 rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] text-amber-200">placený</span>' : '' ?></h2>
<p class="mt-1 text-xs text-zinc-400"><?= e($p['description']) ?></p>
<p class="mt-2 text-xs <?= $p['usable'] ? 'text-emerald-300' : 'text-zinc-500' ?>"><?= $p['enabled'] ? ($p['usable'] ? 'Zapnuto a připraveno' : 'Zapnuto, ale nedostupné: ' . e((string) $p['reason'])) : 'Vypnuto' . ($p['reason'] ? ' · ' . e((string) $p['reason']) : '') ?></p></div>
<?= tr_form('provider', tr_hidden(['key' => $p['key'], 'on' => $p['enabled'] ? '0' : '1']) . tr_btn($p['enabled'] ? 'Vypnout' : 'Zapnout', $p['enabled'] ? 'btn-ghost h-9!' : 'btn-primary h-9!'), 'inline', !$p['enabled'] && $p['paid'] ? 'Zapnout placený provider? Volání se počítají do rozpočtu.' : null) ?>
</div>
<?php if ($p['key'] === 'apify'): ?>
<?= tr_form('provider_config', tr_hidden(['key' => 'apify']) . '<label class="m-0! mt-3 block"><span class="mb-1 block text-xs">Konfigurace (JSON): actor, input, terms_confirmed=true jen pokud podmínky actoru i cílového webu dovolují použití</span><textarea name="config" rows="4" class="font-mono text-xs">' . e(json_encode($p['config'] ?: ['actor' => '', 'input' => new stdClass(), 'terms_confirmed' => false], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . '</textarea></label><div class="mt-2">' . tr_btn('Uložit konfiguraci') . '</div>', 'block') ?>
<?php elseif (in_array($p['key'], ['openai_web_search', 'facebook_discovery', 'serpapi'], true)): ?>
<?= tr_form('provider_config', tr_hidden(['key' => $p['key']]) . '<label class="m-0! mt-3 block"><span class="mb-1 block text-xs">Konfigurace (JSON, volitelné), např. {"allowed_domains": ["sipky.org"]}</span><textarea name="config" rows="2" class="font-mono text-xs">' . e(json_encode($p['config'] ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</textarea></label><div class="mt-2">' . tr_btn('Uložit konfiguraci') . '</div>', 'block') ?>
<?php endif; ?>
</section>
<?php endforeach; ?>
</div>
