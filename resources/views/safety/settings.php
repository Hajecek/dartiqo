<?php
use App\Safety\Admin\SettingsEditor;

/** @var list<array<string, mixed>> $rules @var array<string, mixed> $settings @var int $rulesetVersion @var bool $aiConfigured */
$back = '/app/admin/safety/settings';
$labels = [
    'check_profanity' => 'Smart Profanity Filter (slovník)',
    'check_openai_text' => 'OpenAI kontrola textu',
    'check_openai_image' => 'OpenAI kontrola obrázků',
    'check_ocr' => 'OCR textu v obrázcích (Tesseract)',
    'check_video' => 'Kontrola videa (snímky přes ffmpeg)',
    'check_audio' => 'Přepis zvuku videa (placené OpenAI)',
    'check_spam' => 'Spam a duplicity',
    'check_links' => 'Kontrola odkazů',
    'inline_processing' => 'Kontrolovat hned při odeslání (bez čekání na worker)',
    'auto_strikes_enabled' => 'Automatické strikes',
    'ai_missing_policy' => 'Když OpenAI klíč chybí',
    'unverified_media_policy' => 'Média, která AI nezkontrolovala',
    'auto_strike_min_severity' => 'Automatický strike od závažnosti',
    'darts_context_boost' => 'Šipkový kontext: zvýšení prahů (0–0,5)',
    'openai_model' => 'Model OpenAI moderace',
    'openai_timeout_seconds' => 'Timeout OpenAI (s)',
    'cache_ttl_days' => 'Platnost cache odpovědí (dny)',
    'video_frame_count' => 'Počet snímků z videa',
    'max_attempts' => 'Max. pokusů o kontrolu',
    'backoff_base_seconds' => 'Základní odstup opakování (s)',
    'backoff_max_seconds' => 'Maximální odstup opakování (s)',
    'strike_expiry_steps' => 'Platnost 1., 2., 3.… strike (dny, 0 = trvale)',
    'strike_history_days' => 'Opakování se počítá za posledních (dny)',
    'report_review_weight' => 'Součet vah reportů → ruční kontrola',
    'report_hide_weight' => 'Součet vah reportů → dočasné skrytí',
    'report_min_account_age_hours' => 'Plná váha reportu od stáří účtu (h)',
    'reports_per_day' => 'Reportů na hráče za den',
    'rate_posts_per_hour' => 'Příspěvků za hodinu',
    'rate_comments_per_minute' => 'Komentářů za minutu',
    'rate_comments_per_hour' => 'Komentářů za hodinu',
    'rate_stories_per_hour' => 'Stories za hodinu',
    'rate_profile_changes_per_hour' => 'Změn profilu za hodinu',
    'duplicate_window_hours' => 'Okno pro duplicitní text (h)',
    'duplicate_max' => 'Max. stejných textů v okně',
    'max_links_per_text' => 'Max. odkazů v textu',
    'new_account_link_hours' => 'Nový účet bez odkazů (h)',
    'blocked_domains' => 'Blokované domény (jedna na řádek)',
    'allowed_domains' => 'Povolené domény (jedna na řádek)',
    'retention_rejected_days' => 'Zamítnutý obsah (dny)',
    'retention_results_days' => 'Výsledky kontrol (dny, min. 7)',
    'retention_audit_days' => 'Audit log (dny, min. 90)',
    'retention_api_calls_days' => 'Záznamy volání API (dny)',
    'critical_reviewer_ids' => 'ID kritických recenzentů (adminů, oddělená čárkou)',
    'contact_email' => 'Kontaktní e-mail Trust & Safety',
];
$enumLabels = [
    'local_only' => 'rozhodne místní filtr', 'hold' => 'obsah čeká (PENDING)',
    'review' => 'ruční kontrola', 'approve' => 'zveřejnit',
    'LOW' => 'LOW', 'MEDIUM' => 'MEDIUM', 'HIGH' => 'HIGH', 'CRITICAL' => 'CRITICAL',
];
$field = static function (string $key) use ($settings, $labels, $enumLabels): string {
    $def = SettingsEditor::SCHEMA[$key];
    $value = $settings[$key] ?? null;
    $label = e($labels[$key] ?? $key);
    $id = 'set-' . $key;
    switch ($def['type']) {
        case 'bool':
            return '<label class="m-0! flex items-center justify-between gap-3 py-1 text-sm text-zinc-200" for="' . $id . '"><span>' . $label . '</span><input class="switch" type="checkbox" id="' . $id . '" name="' . $key . '" value="1"' . ($value ? ' checked' : '') . '></label>';
        case 'enum':
            $opts = implode('', array_map(static fn (string $o): string => '<option value="' . e($o) . '"' . ($o === $value ? ' selected' : '') . '>' . e($enumLabels[$o] ?? $o) . '</option>', $def['values']));

            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block">' . $label . '</span><select id="' . $id . '" name="' . $key . '">' . $opts . '</select></label>';
        case 'int':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block">' . $label . '</span><input id="' . $id . '" name="' . $key . '" type="number" step="1" min="' . $def['min'] . '" max="' . $def['max'] . '" value="' . e((string) $value) . '" required></label>';
        case 'float':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block">' . $label . '</span><input id="' . $id . '" name="' . $key . '" type="number" step="0.01" min="' . $def['min'] . '" max="' . $def['max'] . '" value="' . e((string) $value) . '" required></label>';
        case 'domains':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block">' . $label . '</span><textarea id="' . $id . '" name="' . $key . '" rows="4" class="h-auto! py-2!">' . e(implode("\n", (array) $value)) . '</textarea></label>';
        case 'days':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block">' . $label . '</span><input id="' . $id . '" name="' . $key . '" value="' . e(implode(', ', array_map('strval', (array) $value))) . '" placeholder="1, 7, 30, 90, 0" required></label>';
        case 'admins':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block">' . $label . '</span><input id="' . $id . '" name="' . $key . '" value="' . e(implode(', ', array_map('strval', (array) $value))) . '" placeholder="např. 1, 4"></label>';
        case 'email':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block">' . $label . '</span><input id="' . $id . '" name="' . $key . '" type="email" value="' . e((string) $value) . '" required maxlength="191"></label>';
        case 'model':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block">' . $label . '</span><input id="' . $id . '" name="' . $key . '" value="' . e((string) $value) . '" required maxlength="64"></label>';
        case 'languages':
            $boxes = implode('', array_map(static fn (string $l): string => '<label class="m-0! flex items-center gap-1.5 text-sm text-zinc-300"><input type="checkbox" name="' . $key . '[]" value="' . $l . '"' . (in_array($l, (array) $value, true) ? ' checked' : '') . ' class="accent-[#faff00]">' . $l . '</label>', SettingsEditor::LANGUAGES));

            return '<fieldset><legend class="mb-2 text-xs font-medium text-zinc-400">Jazyky slovníku</legend><div class="flex flex-wrap gap-3">' . $boxes . '</div></fieldset>';
    }

    return '';
};
$section = static function (string $title, string $hint, array $keys, string $cols = 'sm:grid-cols-2') use ($field, $back): string {
    $html = '<form method="post" action="' . e(url('/app/admin/safety/settings')) . '" class="panel grid content-start gap-3">' . tsc_csrf($back)
        . '<input type="hidden" name="_keys" value="' . e(implode(',', $keys)) . '"><h3 class="text-base">' . e($title) . '</h3>'
        . ($hint !== '' ? '<p class="-mt-1 text-xs text-zinc-500">' . e($hint) . '</p>' : '');
    $toggles = array_filter($keys, static fn (string $k): bool => SettingsEditor::SCHEMA[$k]['type'] === 'bool');
    if ($toggles !== []) {
        $html .= '<div class="grid gap-1">' . implode('', array_map($field, $toggles)) . '</div>';
    }
    $rest = array_filter($keys, static fn (string $k): bool => SettingsEditor::SCHEMA[$k]['type'] !== 'bool');
    if ($rest !== []) {
        $html .= '<div class="grid gap-3 ' . $cols . '">' . implode('', array_map($field, $rest)) . '</div>';
    }

    return $html . '<button class="btn-primary h-10! justify-self-start" type="submit">Uložit</button></form>';
};
$ladder = array_values((array) $settings['strike_ladder']);
$ladderTypes = ['notice', 'warning', 'publish_ban', 'account_review', 'suspension'];
?>
<p class="mt-6 text-sm text-zinc-400">Verze pravidel <strong class="text-zinc-100">v<?= (int) $rulesetVersion ?></strong>. Každé uložení zvýší verzi, zapíše se do auditu a platí pro další kontroly. Již rozhodnutý obsah se zpětně nepřepočítává.</p>
<?php if (!$aiConfigured): ?><p class="mt-2 rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-200">OpenAI klíč není nastavený (OPENAI_API_KEY): prahy kategorií se teď nepoužijí, rozhoduje místní filtr podle politiky „Když OpenAI klíč chybí“.</p><?php endif; ?>

<section class="panel mt-4" id="rules">
<h2 class="text-lg">Pravidla kategorií</h2>
<p class="mt-1 text-xs text-zinc-500">Prahy jsou skóre 0–1 od OpenAI. Práh kontroly ≤ práh zamítnutí; prázdné = nepoužívá se. Šipkový kontext zvedne prahy u násilí a obtěžování (ne u výhrůžek).</p>
<div class="mt-4 grid gap-2">
<?php foreach ($rules as $r): ?>
<form method="post" action="<?= e(url('/app/admin/safety/rules')) ?>" class="tile grid items-end gap-2 p-3 lg:grid-cols-[minmax(0,11rem)_5rem_6.5rem_6.5rem_7.5rem_8rem_auto_auto_auto]">
<?= tsc_csrf($back . '#rules') ?><input type="hidden" name="category" value="<?= e((string) $r['category']) ?>">
<span class="text-sm"><code><?= e((string) $r['category']) ?></code><small class="block text-[11px] text-zinc-500"><?= e((string) $r['group_key']) ?></small></span>
<label class="m-0! flex items-center gap-2 text-xs"><input class="switch" type="checkbox" name="enabled" value="1"<?= (int) $r['enabled'] === 1 ? ' checked' : '' ?> aria-label="Zapnuto">zap.</label>
<label class="m-0!"><span class="mb-1 block text-[11px]">Kontrola od</span><input name="review_threshold" type="number" step="0.0001" min="0" max="1" value="<?= $r['review_threshold'] === null ? '' : e(rtrim(rtrim((string) $r['review_threshold'], '0'), '.')) ?>"></label>
<label class="m-0!"><span class="mb-1 block text-[11px]">Zamítnout od</span><input name="reject_threshold" type="number" step="0.0001" min="0" max="1" value="<?= $r['reject_threshold'] === null ? '' : e(rtrim(rtrim((string) $r['reject_threshold'], '0'), '.')) ?>"></label>
<label class="m-0!"><span class="mb-1 block text-[11px]">Závažnost</span><select name="severity"><?php foreach (['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'] as $sv): ?><option<?= $r['severity'] === $sv ? ' selected' : '' ?>><?= $sv ?></option><?php endforeach; ?></select></label>
<label class="m-0!"><span class="mb-1 block text-[11px]">Akce</span><select name="action"><?php foreach (['reject' => 'zamítnout', 'review' => 'ruční kontrola', 'allow' => 'povolit'] as $av => $al): ?><option value="<?= $av ?>"<?= $r['action'] === $av ? ' selected' : '' ?>><?= $al ?></option><?php endforeach; ?></select></label>
<label class="m-0! flex items-center gap-1.5 text-xs"><input type="checkbox" name="strike" value="1"<?= (int) $r['strike'] === 1 ? ' checked' : '' ?> class="accent-[#faff00]">strike</label>
<label class="m-0! flex items-center gap-1.5 text-xs"><input type="checkbox" name="darts_context" value="1"<?= (int) $r['darts_context'] === 1 ? ' checked' : '' ?> class="accent-[#faff00]">šipky</label>
<button class="btn-ghost h-10!" type="submit">Uložit</button>
</form>
<?php endforeach; ?>
</div>
</section>

<section class="mt-4 grid gap-4 lg:grid-cols-2">
<?= $section('Kontroly', 'Které kroky kontroly běží a co se stane, když AI není k dispozici.', ['check_profanity', 'check_openai_text', 'check_openai_image', 'check_ocr', 'check_video', 'check_audio', 'check_spam', 'check_links', 'profanity_languages', 'ai_missing_policy', 'unverified_media_policy', 'darts_context_boost']) ?>
<?= $section('Zpracování a OpenAI', 'Výpadek služby se opakuje s exponenciálním odstupem až do maxima pokusů, pak job skončí ve stavu ERROR.', ['inline_processing', 'openai_model', 'openai_timeout_seconds', 'cache_ttl_days', 'video_frame_count', 'max_attempts', 'backoff_base_seconds', 'backoff_max_seconds']) ?>

<form method="post" action="<?= e(url('/app/admin/safety/settings')) ?>" class="panel grid content-start gap-3">
<?= tsc_csrf($back) ?><input type="hidden" name="_keys" value="strike_ladder,strike_expiry_steps,strike_history_days,auto_strikes_enabled,auto_strike_min_severity">
<h3 class="text-base">Strikes a sankce</h3>
<p class="-mt-1 text-xs text-zinc-500">N-tý aktivní strike vyvolá N-tý krok žebříčku (poslední krok platí i pro další). Permanentní ban nikdy automaticky. Prázdný řádek se vynechá. Každý další prohřešek platí déle (první třeba den), opakovaný může platit trvale.</p>
<div class="grid gap-1"><?= $field('auto_strikes_enabled') ?></div>
<ol class="grid gap-2">
<?php for ($i = 0; $i < min(10, max(count($ladder) + 2, 5)); $i++): $step = $ladder[$i] ?? ['type' => '', 'hours' => 0]; ?>
<li class="grid grid-cols-[2rem_minmax(0,1fr)_7rem] items-center gap-2"><span class="num text-sm text-zinc-500"><?= $i + 1 ?>.</span>
<select name="strike_ladder[<?= $i ?>][type]" aria-label="Sankce <?= $i + 1 ?>. strike"><option value="">–</option><?php foreach ($ladderTypes as $lt): ?><option value="<?= $lt ?>"<?= ($step['type'] ?? '') === $lt ? ' selected' : '' ?>><?= e(tsc_restriction($lt)) ?></option><?php endforeach; ?></select>
<input name="strike_ladder[<?= $i ?>][hours]" type="number" min="0" max="8760" value="<?= (int) ($step['hours'] ?? 0) ?>" aria-label="Hodin" title="Hodin (jen u zákazu publikování a pozastavení)"></li>
<?php endfor; ?>
</ol>
<div class="grid gap-3 sm:grid-cols-2"><?= $field('strike_expiry_steps') ?><?= $field('strike_history_days') ?><?= $field('auto_strike_min_severity') ?></div>
<button class="btn-primary h-10! justify-self-start" type="submit">Uložit</button>
</form>

<?= $section('Reporty', 'Každý report má váhu 1 (nový nebo nespolehlivý nahlašující 0,25). Součet vah rozhoduje o ruční kontrole a dočasném skrytí.', ['report_review_weight', 'report_hide_weight', 'report_min_account_age_hours', 'reports_per_day']) ?>
<?= $section('Spam a rate limity', 'Limity na jednoho hráče, vynucuje je server.', ['rate_posts_per_hour', 'rate_comments_per_minute', 'rate_comments_per_hour', 'rate_stories_per_hour', 'rate_profile_changes_per_hour', 'duplicate_window_hours', 'duplicate_max', 'max_links_per_text', 'new_account_link_hours', 'blocked_domains', 'allowed_domains']) ?>
<?= $section('Retence dat', 'Údržba (worker) maže starší data. Kritické případy a obsah s otevřeným odvoláním se nemažou.', ['retention_rejected_days', 'retention_results_days', 'retention_audit_days', 'retention_api_calls_days']) ?>
<?= $section('Kritické případy a kontakt', 'Kritický obsah (karanténa) v náhledu uvidí jen uvedení administrátoři; každý přístup se zapisuje do auditu.', ['critical_reviewer_ids', 'contact_email'], '') ?>
</section>
