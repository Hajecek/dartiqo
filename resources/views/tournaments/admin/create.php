<?php $tv = []; ?>
<section class="panel mt-6">
<h2 class="text-lg">Přidat turnaj ručně</h2>
<p class="mt-1 text-sm text-zinc-400">Projde stejnou deduplikací a ověřením jako automatický import. Zdroj je povinný – turnaj bez zdroje se nezveřejní.</p>
<?= tr_form('create', '<label class="m-0! mt-4 block"><span class="mb-1 block text-xs">Odkaz na zdroj *</span><input name="t[source_url]" type="url" required placeholder="https://…"></label><div class="mt-4">'
    . (static function () use ($tv): string { ob_start(); require __DIR__ . '/_fields.php'; return (string) ob_get_clean(); })()
    . '</div><label class="m-0! mt-3 flex items-center gap-2 text-xs"><input type="checkbox" name="t[is_test]" value="1">Testovací záznam (nezobrazí se hráčům)</label><div class="mt-4">' . tr_btn('Uložit turnaj', 'btn-primary h-10!') . '</div>', 'block') ?>
</section>
