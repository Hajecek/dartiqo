<?php
/** Pole formuláře turnaje (úprava i přidání). @var array<string, mixed> $tv hodnoty */
$cats = \App\Tournaments\Ingest\Facts::CATEGORIES;
$v = static fn (string $k): string => e((string) ($tv[$k] ?? ''));
$input = static function (string $k, string $label, string $type = 'text', string $extra = '') use ($v): string {
    return '<label class="m-0!"><span class="mb-1 block text-xs">' . e($label) . '</span><input name="t[' . $k . ']" type="' . $type . '" value="' . $v($k) . '" ' . $extra . '></label>';
};
?>
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
<?= $input('title', 'Název *', 'text', 'maxlength="190" required') ?>
<label class="m-0!"><span class="mb-1 block text-xs">Typ šipek</span><select name="t[dart_type]"><?php foreach (['UNKNOWN', 'STEEL', 'SOFT', 'BOTH'] as $t): ?><option<?= ($tv['dart_type'] ?? 'UNKNOWN') === $t ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Kategorie</span><select name="t[category]"><option value="">–</option><?php foreach ($cats as $k => $l): ?><option value="<?= e($k) ?>"<?= ($tv['category'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
<?= $input('start_date', 'Datum začátku *', 'date') ?>
<?= $input('end_date', 'Datum konce', 'date') ?>
<?= $input('start_time', 'Čas začátku turnaje (ne registrace)', 'time') ?>
<?= $input('registration_time', 'Čas registrace', 'time') ?>
<?= $input('registration_deadline', 'Uzávěrka přihlášek (YYYY-MM-DD HH:MM)', 'text', 'placeholder="2027-01-10 18:00"') ?>
<label class="m-0!"><span class="mb-1 block text-xs">Země</span><select name="t[country_code]"><option value="">–</option><?php foreach (['CZ', 'SK', 'PL', 'AT', 'DE', 'HU'] as $c): ?><option<?= ($tv['country_code'] ?? '') === $c ? ' selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></label>
<?= $input('region', 'Kraj') ?>
<?= $input('city', 'Město *') ?>
<?= $input('venue_name', 'Místo konání (podnik)') ?>
<?= $input('street', 'Ulice a číslo') ?>
<?= $input('postal_code', 'PSČ') ?>
<?= $input('organizer_name', 'Pořadatel') ?>
<?= $input('website_url', 'Web turnaje', 'url') ?>
<?= $input('registration_url', 'Odkaz na registraci', 'url') ?>
<?= $input('contact_public', 'Veřejný kontakt pořadatele') ?>
<?= $input('entry_fee', 'Startovné', 'number', 'step="0.01" min="0"') ?>
<?= $input('currency', 'Měna (CZK, EUR)', 'text', 'maxlength="3"') ?>
<?= $input('max_players', 'Max. hráčů', 'number', 'min="1"') ?>
<?= $input('prize_money', 'Ceny / prize money') ?>
<?= $input('game_format', 'Herní formát (501 DO, cricket…)') ?>
<label class="m-0!"><span class="mb-1 block text-xs">Dostupnost</span><select name="t[availability]"><?php foreach (['unknown' => 'Neznámá', 'open' => 'Otevřený všem', 'qualified' => 'Jen kvalifikovaní', 'invite' => 'Na pozvání'] as $k => $l): ?><option value="<?= $k ?>"<?= ($tv['availability'] ?? 'unknown') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
</div>
<label class="m-0! mt-3 block"><span class="mb-1 block text-xs">Popis</span><textarea name="t[description]" rows="3" maxlength="2000"><?= $v('description') ?></textarea></label>
<label class="m-0! mt-3 block"><span class="mb-1 block text-xs">Pravidla</span><textarea name="t[rules]" rows="2" maxlength="2000"><?= $v('rules') ?></textarea></label>
