<?php
/**
 * Karta rankedu do profilu ve stylu aplikace: odznak ligy, body do postupu a bilance.
 * Čeká $ranked z RankedRepository::overview(). Celá karta vede na detail rankedu.
 */
require __DIR__ . '/ranked-ui.php';

$rs = $ranked['standing'];
$rsKey = (string) $rs['league'];
[$rsLight, $rsMid] = ranked_colors($rsKey);
$rsPromote = $rs['promoteAt'];
$rsProgress = $rsPromote ? max(0, min(100, $rs['points'] / max(1, $rsPromote) * 100)) : 100;
$rsStreak = (int) $rs['streak'];
?>
<a class="rk-panel flex flex-col gap-4 p-5 sm:flex-row sm:items-center" href="<?= e(url('/app/ranked')) ?>" style="color:inherit;background-image:radial-gradient(50% 120% at 0% 0%, <?= e($rsMid) ?>3a, transparent 70%)">
<?= ranked_badge($rsKey, $rs['division'] !== null ? (int) $rs['division'] : null, 96) ?>
<span class="min-w-0 flex-1">
<span class="flex items-center justify-between gap-3"><span class="rk-eyebrow">Ranked · <?= e($ranked['season']['name'] ?? '') ?></span><span class="text-xs font-semibold" style="color:#8e9098">Detail ›</span></span>
<span class="rk-expanded mt-1 block" style="font-size:26px;line-height:1.1;background:linear-gradient(90deg, <?= e($rsLight) ?>, <?= e($rsMid) ?>);-webkit-background-clip:text;background-clip:text;color:transparent"><?= e($rs['title']) ?></span>
<span class="mt-3 flex items-center gap-3">
<span class="rk-bar flex-1" style="height:10px"><span style="width:<?= round($rsProgress, 1) ?>%;min-width:10px;background:linear-gradient(90deg, <?= e($rsLight) ?>, <?= e($rsMid) ?>);box-shadow:0 0 10px <?= e($rsMid) ?>80"></span></span>
<span class="rk-num text-sm font-bold" style="color:<?= e($rsLight) ?>"><?= (int) $rs['points'] ?><?= $rsPromote ? '<span class="rk-muted"> / ' . (int) $rsPromote . '</span>' : '' ?></span>
</span>
<span class="rk-num mt-2 block text-xs rk-muted"><span style="color:#34d399"><?= (int) $rs['wins'] ?> V</span> · <span style="color:#fb6b6b"><?= (int) $rs['losses'] ?> P</span><?= $rsStreak > 1 ? ' · <span style="color:#faff00">🔥' . $rsStreak . '</span>' : '' ?><?= $rs['position'] !== null ? ' · ' . (int) $rs['position'] . '. celkově' : ' · odehraj první zápas' ?></span>
</span>
</a>
