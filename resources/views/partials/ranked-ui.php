<?php
/**
 * Společný vzhled rankedu na webu podle aplikace: barvy lig, odznaky a styly karet.
 * Styly jsou tady, ne v Tailwindu, ať se nemusí přebuildovat CSS.
 */
if (!function_exists('ranked_palette')) {
    /** Barvy lig stejné jako v aplikaci: světlá, střední, tmavá. */
    function ranked_palette(): array
    {
        return [
            'bronze' => ['#F3B985', '#B5683A', '#4E2711'],
            'silver' => ['#FFFFFF', '#A9B4C0', '#3D4550'],
            'gold' => ['#FFF0A0', '#F2B10C', '#6B4300'],
            'platinum' => ['#D8FFF7', '#3FC9B9', '#0E4B47'],
            'diamond' => ['#E2F1FF', '#4E9BFF', '#15277A'],
            'master' => ['#F8D6FF', '#A54BFF', '#33106B'],
            'legend' => ['#FFF6B0', '#FF7A1A', '#7A0A12'],
        ];
    }

    /** @return array{0:string,1:string,2:string} */
    function ranked_colors(string $key): array
    {
        $palette = ranked_palette();

        return $palette[$key] ?? $palette['bronze'];
    }

    function ranked_tagline(string $key): string
    {
        return [
            'bronze' => 'Tady začíná každý',
            'silver' => 'První stálé zásahy',
            'gold' => 'Jistota na doublech',
            'platinum' => 'Pravidelné stovky',
            'diamond' => 'Checkouty pod tlakem',
            'master' => 'Špička žebříčku',
            'legend' => 'Bez stropu, jen pořadí',
        ][$key] ?? '';
    }

    function ranked_roman(?int $division): string
    {
        return [1 => 'I', 2 => 'II', 3 => 'III'][$division ?? 0] ?? '';
    }

    function ranked_word(int $count, string $one, string $few, string $many): string
    {
        return $count === 1 ? $one : ($count >= 2 && $count <= 4 ? $few : $many);
    }

    /** Obrys odznaku v obdélníku. Každá liga má vlastní siluetu jako v aplikaci. */
    function ranked_shape(string $key, float $x, float $y, float $w, float $h): string
    {
        $p = static fn (float $fx, float $fy): string => round($x + $w * $fx, 2) . ' ' . round($y + $h * $fy, 2);
        $shield = static function (float $flare) use ($p): string {
            return 'M' . $p(0.16 - $flare, 0.04) . ' L' . $p(0.5, 0) . ' L' . $p(0.84 + $flare, 0.04) . ' L' . $p(0.96, 0.18)
                . ' C' . $p(0.98, 0.62) . ' ' . $p(0.78, 0.9) . ' ' . $p(0.5, 1)
                . ' C' . $p(0.22, 0.9) . ' ' . $p(0.02, 0.62) . ' ' . $p(0.04, 0.18) . ' Z';
        };
        $polygon = static function (int $points, float $inner) use ($x, $y, $w, $h): string {
            $cx = $x + $w / 2;
            $cy = $y + $h / 2;
            $outer = min($w, $h) / 2;
            $count = $inner < 1 ? $points * 2 : $points;
            $path = '';
            for ($i = 0; $i < $count; $i++) {
                $radius = ($inner < 1 && $i % 2 === 1) ? $outer * $inner : $outer;
                $angle = $i * (2 * M_PI / $count) - M_PI / 2;
                $path .= ($i === 0 ? 'M' : ' L') . round($cx + $radius * cos($angle), 2) . ' ' . round($cy + $radius * sin($angle), 2);
            }

            return $path . ' Z';
        };

        return match ($key) {
            'gold' => $shield(0.08),
            'platinum' => $polygon(6, 1),
            'diamond' => 'M' . $p(0.22, 0.04) . ' L' . $p(0.78, 0.04) . ' L' . $p(1, 0.32) . ' L' . $p(0.5, 1) . ' L' . $p(0, 0.32) . ' Z',
            'master' => 'M' . $p(0.04, 0.06) . ' L' . $p(0.27, 0.2) . ' L' . $p(0.5, 0) . ' L' . $p(0.73, 0.2) . ' L' . $p(0.96, 0.06) . ' L' . $p(0.96, 0.42)
                . ' C' . $p(0.96, 0.72) . ' ' . $p(0.74, 0.92) . ' ' . $p(0.5, 1)
                . ' C' . $p(0.26, 0.92) . ' ' . $p(0.04, 0.72) . ' ' . $p(0.04, 0.42) . ' Z',
            'legend' => $polygon(8, 0.78),
            default => $shield(0),
        };
    }

    /** Emblém ligy v poli 24×24, plný. */
    function ranked_emblem(string $key): string
    {
        return match ($key) {
            'silver' => '<path fill-rule="evenodd" d="M12 3a9 9 0 1 1 0 18 9 9 0 0 1 0-18Zm0 3a6 6 0 1 0 0 12 6 6 0 0 0 0-12Z"/><path d="M11 1h2v7h-2zM11 16h2v7h-2zM1 11h7v2H1zM16 11h7v2h-7z"/><circle cx="12" cy="12" r="2"/>',
            'gold' => '<path d="M12 2.5l2.9 6 6.6.8-4.9 4.5 1.3 6.5L12 17l-5.9 3.3 1.3-6.5-4.9-4.5 6.6-.8z"/>',
            'platinum' => '<path d="M13.5 1.5 4 13.5h6.5l-1.5 9 10-12.5h-6.7z"/>',
            'diamond' => '<path d="M12 1.5 22.5 12 12 22.5 1.5 12z"/>',
            'master' => '<path d="M2.5 7.5l5 4 4.5-7 4.5 7 5-4-1.8 11.5H4.3z"/>',
            'legend' => '<path d="M12 1.5s6.5 5.6 6.5 11.6a6.5 6.5 0 0 1-13 0c0-2 1-3.6 2-5 .3 2.3 1.4 3.7 2.8 4.3C9.6 8.3 12 5.6 12 1.5z"/>',
            default => '<path fill-rule="evenodd" d="M12 2.5a9.5 9.5 0 1 1 0 19 9.5 9.5 0 0 1 0-19Zm0 3.2a6.3 6.3 0 1 0 0 12.6 6.3 6.3 0 0 0 0-12.6Z"/><path fill-rule="evenodd" d="M12 8.2a3.8 3.8 0 1 1 0 7.6 3.8 3.8 0 0 1 0-7.6Zm0 2.2a1.6 1.6 0 1 0 0 3.2 1.6 1.6 0 0 0 0-3.2Z"/>',
        };
    }

    /**
     * Odznak ligy jako v aplikaci: kovový rám, tmavší pole, emblém a štítek s úrovní.
     * `locked` ukáže ligu, kam hráč ještě nedosáhl.
     */
    function ranked_badge(string $key, ?int $division, int $size, bool $locked = false): string
    {
        static $seq = 0;
        $seq++;
        $id = 'rkb' . $seq;
        [$light, $mid, $dark] = ranked_colors($key);
        $box = 136;
        $pw = in_array($key, ['legend'], true) ? 102 : 86;
        $ph = in_array($key, ['legend', 'platinum'], true) ? 102 : 100;
        $px = ($box - $pw) / 2;
        $py = ($box - $ph) / 2;
        $inset = 7.5;
        $outer = ranked_shape($key, $px, $py, $pw, $ph);
        $inner = ranked_shape($key, $px + $inset, $py + $inset, $pw - 2 * $inset, $ph - 2 * $inset);
        $emblemOffset = match ($key) {
            'diamond' => -10,
            'master' => 6,
            'bronze', 'silver', 'gold' => -3,
            default => 0,
        };
        $emblemSize = 36;
        $ex = $box / 2 - $emblemSize / 2;
        $ey = $box / 2 - $emblemSize / 2 + $emblemOffset;
        $laurels = in_array($key, ['master', 'legend'], true);
        $roman = $key === 'legend' ? '' : ranked_roman($division);
        $px1 = $size;
        $style = $locked ? ' style="filter: saturate(.35); opacity: .6"' : '';

        $svg = '<svg class="rk-badge" width="' . $px1 . '" height="' . $px1 . '" viewBox="0 0 ' . $box . ' ' . $box . '" aria-hidden="true"' . $style . '>';
        $svg .= '<defs>'
            . '<linearGradient id="' . $id . 'f" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $light . '"/><stop offset=".5" stop-color="' . $mid . '"/><stop offset="1" stop-color="' . $dark . '"/></linearGradient>'
            . '<radialGradient id="' . $id . 'i" cx=".5" cy=".3" r=".75"><stop offset="0" stop-color="' . $mid . '"/><stop offset="1" stop-color="' . $dark . '"/></radialGradient>'
            . '<linearGradient id="' . $id . 'g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".22"/><stop offset=".5" stop-color="#fff" stop-opacity="0"/></linearGradient>'
            . '<linearGradient id="' . $id . 'e" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff"/><stop offset="1" stop-color="' . $light . '"/></linearGradient>'
            . '<filter id="' . $id . 's" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="0" dy="3" stdDeviation="3" flood-color="#000" flood-opacity=".45"/></filter>'
            . '</defs>';
        if ($laurels) {
            $svg .= '<g fill="none" stroke="url(#' . $id . 'f)" stroke-width="5" stroke-linecap="round">';
            foreach ([-1, 1] as $side) {
                $cx = 68 + $side * 52;
                $svg .= '<path d="M' . (68 + $side * 30) . ' 122 Q' . $cx . ' 100 ' . $cx . ' 60 Q' . $cx . ' 34 ' . (68 + $side * 44) . ' 20"/>';
                foreach ([[100, 14], [80, 16], [60, 16], [40, 14]] as [$ly, $len]) {
                    $lx = 68 + $side * (48 - (100 - $ly) * 0.02);
                    $svg .= '<path d="M' . round($lx, 1) . ' ' . $ly . ' l' . ($side * -$len * 0.55) . ' ' . (-$len * 0.75) . '"/>';
                }
            }
            $svg .= '</g>';
        }
        $svg .= '<g filter="url(#' . $id . 's)">'
            . '<path d="' . $outer . '" fill="url(#' . $id . 'f)"/>'
            . '<path d="' . $inner . '" fill="url(#' . $id . 'i)"/>'
            . '<path d="' . $inner . '" fill="none" stroke="' . $light . '" stroke-opacity=".7" stroke-width="1.6"/>'
            . '<path d="' . $inner . '" fill="url(#' . $id . 'g)"/>'
            . '<g transform="translate(' . $ex . ' ' . $ey . ') scale(' . ($emblemSize / 24) . ')" fill="url(#' . $id . 'e)">' . ranked_emblem($key) . '</g>'
            . '</g>';
        if ($roman !== '') {
            $tw = 14 + strlen($roman) * 11;
            $svg .= '<rect x="' . (68 - $tw / 2) . '" y="' . ($py + $ph - 20) . '" width="' . $tw . '" height="22" rx="11" fill="' . $dark . '" stroke="' . $light . '" stroke-opacity=".8" stroke-width="2"/>'
                . '<text x="68" y="' . ($py + $ph - 3.5) . '" text-anchor="middle" font-size="16" font-weight="900" fill="' . $light . '" style="letter-spacing:.5px">' . $roman . '</text>';
        }
        if ($locked) {
            $svg .= '<circle cx="110" cy="26" r="13" fill="#292929"/><path d="M105 25v-3a5 5 0 0 1 10 0v3M103.5 25h13v9h-13z" fill="none" stroke="#fff" stroke-opacity=".85" stroke-width="2.4" stroke-linejoin="round"/>';
        }

        return $svg . '</svg>';
    }
}

if (empty($GLOBALS['ranked_ui_styles'])):
    $GLOBALS['ranked_ui_styles'] = true;
?>
<style>
.rk-panel{background:#161616;border:1px solid rgb(255 255 255/.06);border-radius:24px;overflow:hidden;color:#fff}
.rk-eyebrow{font-size:13px;font-weight:500;color:#8e9098}
.rk-section{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin:0 4px 12px}
.rk-section h2{font-size:15px;font-weight:600;letter-spacing:0;font-stretch:100%;font-variation-settings:normal;color:var(--color-zinc-100);margin:0}
.rk-section a{font-size:13px;font-weight:500;color:#8e9098}
.rk-section a:hover{color:var(--color-zinc-100)}
.rk-expanded{font-weight:900;font-stretch:125%;letter-spacing:-.03em}
.rk-num{font-variant-numeric:tabular-nums}
.rk-row{display:flex;align-items:center;gap:12px;padding:12px 16px;transition:background .15s}
.rk-row+.rk-row{border-top:1px solid rgb(255 255 255/.06)}
a.rk-row:hover{background:rgb(255 255 255/.04)}
.rk-chip{display:grid;place-items:center;width:30px;height:30px;border-radius:9px;font-size:14px;font-weight:900;flex-shrink:0}
.rk-pill{display:inline-block;padding:2px 8px;border-radius:999px;background:#faff00;color:#000;font-size:10px;font-weight:800;letter-spacing:.06em}
.rk-bar{position:relative;height:14px;border-radius:999px;background:rgb(255 255 255/.08);overflow:hidden}
.rk-bar>span{position:absolute;inset:0 auto 0 0;border-radius:999px;min-width:14px}
.rk-stat{display:flex;flex-direction:column;gap:2px;padding:14px 16px;min-width:0}
.rk-stat strong{font-size:22px;line-height:1.1}
.rk-stat small{font-size:11px;color:rgb(255 255 255/.45)}
.rk-stats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));border-top:1px solid rgb(255 255 255/.06)}
.rk-stats .rk-stat+.rk-stat{border-left:1px solid rgb(255 255 255/.06)}
@media (min-width:640px){.rk-stats{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media (max-width:639px){.rk-stats .rk-stat:nth-child(3){border-left:0}.rk-stats .rk-stat:nth-child(n+3){border-top:1px solid rgb(255 255 255/.06)}}
.rk-grid{display:grid;gap:30px;margin-top:30px}
@media (min-width:1024px){.rk-grid{grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);align-items:start}}
.rk-avatar{display:grid;place-items:center;width:36px;height:36px;border-radius:999px;font-size:13px;font-weight:700;flex-shrink:0;overflow:hidden}
.rk-avatar img{width:100%;height:100%;object-fit:cover}
.rk-t13{font-size:13px}.rk-t15{font-size:15px}.rk-t17{font-size:17px}.rk-w7{width:28px}
.rk-muted{color:rgb(255 255 255/.45)}
.rk-rules li{display:flex;gap:12px;padding:12px 16px}
.rk-rules li+li{border-top:1px solid rgb(255 255 255/.06)}
.rk-rules b{color:#fff;font-weight:600}
</style>
<?php endif; ?>
