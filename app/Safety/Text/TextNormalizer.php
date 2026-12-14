<?php

declare(strict_types=1);

namespace App\Safety\Text;

/**
 * Normalizace textu pro Smart Profanity Filter.
 *
 * Kroky: odstranění neviditelných znaků → Unicode skládání (NFKD, nebo vlastní tabulka, když chybí intl)
 * → odstranění diakritiky → záměna podobných znaků z cizích abeced (cyrilice, řečtina, fullwidth,
 * matematické písmo) → malá písmena. Z toho vznikají tokeny; u tokenů, které míchají písmena se
 * znaky typu 0/1/3/@/$, se použije i varianta s náhradou („leet“). Sekvence jednotlivých písmen
 * oddělených mezerami nebo tečkami („k u r v a“, „f.u.c.k“) se slepí do jednoho tokenu.
 *
 * Výsledek nese i příznaky obcházení (neviditelné znaky, míchání abeced, leet, rozdělená písmena),
 * protože nález získaný obcházením se posuzuje přísněji.
 */
final class TextNormalizer
{
    private const LEET = [
        '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '8' => 'b', '9' => 'g',
        '@' => 'a', '$' => 's', '!' => 'i', '|' => 'i', '€' => 'e', '+' => 't', '£' => 'l', '¡' => 'i', '*' => '',
    ];

    /** Znaky z jiných abeced, které vypadají jako latinka. */
    private const CONFUSABLES = [
        // cyrilice
        'а' => 'a', 'в' => 'b', 'е' => 'e', 'ё' => 'e', 'з' => '3', 'и' => 'u', 'й' => 'u', 'к' => 'k', 'м' => 'm', 'н' => 'h',
        'о' => 'o', 'р' => 'p', 'с' => 'c', 'т' => 't', 'у' => 'y', 'х' => 'x', 'ь' => 'b', 'ѕ' => 's', 'і' => 'i', 'ї' => 'i',
        'ј' => 'j', 'ԁ' => 'd', 'һ' => 'h', 'ԛ' => 'q', 'ԝ' => 'w', 'ѵ' => 'v', 'ү' => 'y', 'ӏ' => 'l', 'п' => 'n', 'г' => 'r',
        // řečtina
        'α' => 'a', 'β' => 'b', 'γ' => 'y', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'n', 'ι' => 'i', 'κ' => 'k', 'μ' => 'u',
        'ν' => 'v', 'ο' => 'o', 'ρ' => 'p', 'σ' => 'o', 'ς' => 's', 'τ' => 't', 'υ' => 'u', 'χ' => 'x', 'ω' => 'w', 'ϲ' => 'c',
        // latinka, kterou NFKD nerozloží
        'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'ł' => 'l', 'đ' => 'd', 'ð' => 'd', 'ħ' => 'h', 'ı' => 'i', 'ŀ' => 'l',
        'þ' => 'th', 'ŧ' => 't', 'ƒ' => 'f', 'ɑ' => 'a', 'ɡ' => 'g', 'ɩ' => 'i', 'ʀ' => 'r', 'ᴀ' => 'a', 'ʙ' => 'b', 'ᴄ' => 'c',
        'ᴅ' => 'd', 'ᴇ' => 'e', 'ɢ' => 'g', 'ʜ' => 'h', 'ɪ' => 'i', 'ᴊ' => 'j', 'ᴋ' => 'k', 'ʟ' => 'l', 'ᴍ' => 'm', 'ɴ' => 'n',
        'ᴏ' => 'o', 'ᴘ' => 'p', 'ꜱ' => 's', 'ᴛ' => 't', 'ᴜ' => 'u', 'ᴠ' => 'v', 'ᴡ' => 'w', 'ʏ' => 'y', 'ᴢ' => 'z',
    ];

    /** Latinka s diakritikou → základ (náhrada za NFKD, když PHP nemá intl). */
    private const DIACRITICS = [
        'a' => 'àáâãäåāăąǎȁȃạảấầẩẫậắằẳẵặ', 'c' => 'çćĉċč', 'd' => 'ď', 'e' => 'èéêëēĕėęěȅȇẹẻẽếềểễệ',
        'g' => 'ĝğġģ', 'h' => 'ĥ', 'i' => 'ìíîïĩīĭįǐȉȋịỉ', 'j' => 'ĵ', 'k' => 'ķ', 'l' => 'ĺļľ', 'n' => 'ñńņň',
        'o' => 'òóôõöōŏőǒȍȏọỏốồổỗộớờởỡợ', 'r' => 'ŕŗř', 's' => 'śŝşšș', 't' => 'ţťț',
        'u' => 'ùúûüũūŭůűųǔǖǘǚǜȕȗụủứừửữự', 'w' => 'ŵ', 'y' => 'ýÿŷỳỵỷỹ', 'z' => 'źżž',
    ];

    /** @var array<string, string>|null */
    private static ?array $diacritics = null;

    /**
     * @return array{
     *   folded: string,
     *   tokens: list<string>,
     *   variants: list<list<string>>,
     *   evasion: array{invisible: bool, mixed_scripts: bool, leet: bool, spaced: bool, confusables: bool}
     * }
     */
    public static function analyze(string $text): array
    {
        $text = mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $evasion = ['invisible' => false, 'mixed_scripts' => false, 'leet' => false, 'spaced' => false, 'confusables' => false];

        // Neviditelné a formátovací znaky (ZWSP, ZWJ, BOM, měkký spojovník, bidi, variační selektory, tagy).
        $stripped = (string) preg_replace('/[\p{Cf}\x{FE00}-\x{FE0F}\x{E0000}-\x{E007F}\x{115F}\x{1160}\x{3164}\x{FFA0}]/u', '', $text);
        if ($stripped !== $text) {
            $evasion['invisible'] = true;
        }
        $evasion['mixed_scripts'] = self::mixesScripts($stripped);

        $folded = self::fold($stripped, $evasion);
        $chunks = preg_split('/\s+/u', trim($folded), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Každý kus textu mezi mezerami dává seznam slov; leet varianta jen u kusů s písmenem.
        $plainChunks = [];
        $leetChunks = [];
        foreach ($chunks as $chunk) {
            $chunk = ltrim($chunk, '@#');
            $plainChunks[] = self::words($chunk);
            if (preg_match('/\p{L}/u', $chunk) === 1 && preg_match('/[0-9@$!|€+£¡*]/u', $chunk) === 1) {
                $mapped = strtr($chunk, self::LEET);
                if ($mapped !== $chunk) {
                    $evasion['leet'] = true;
                }
                $leetChunks[] = self::words($mapped);
            } else {
                $leetChunks[] = self::words($chunk);
            }
        }
        $tokens = array_merge([], ...$plainChunks);
        $leetTokens = array_merge([], ...$leetChunks);

        $variants = [$tokens];
        if ($leetTokens !== $tokens) {
            $variants[] = $leetTokens;
        }
        // Rozdělená písmena: „f.u.c.k“ v jednom kusu, nebo aspoň 3 kusy po jednom písmenu („k u r v a“).
        foreach ([$plainChunks, $leetChunks] as $list) {
            $joined = self::joinSpaced($list);
            if ($joined !== array_merge([], ...$list)) {
                $evasion['spaced'] = true;
                $variants[] = $joined;
            }
        }

        return [
            'folded' => $folded,
            'tokens' => $tokens,
            'variants' => array_values(array_unique($variants, SORT_REGULAR)),
            'evasion' => $evasion,
        ];
    }

    /** Normalizace výrazu ze slovníku: stejné skládání jako u textu, bez leet a bez spojování. */
    public static function term(string $term): string
    {
        $evasion = ['confusables' => false];
        $folded = self::fold(trim($term), $evasion);

        return implode(' ', self::words($folded));
    }

    /** Opakované znaky se slijí do jednoho („kurrrrva“ → „kurva“). Na obou stranách porovnání. */
    public static function collapse(string $token): string
    {
        return (string) preg_replace('/(.)\1+/u', '$1', $token);
    }

    /** Normalizovaný otisk textu pro detekci opakovaného obsahu. */
    public static function fingerprint(string $text): string
    {
        $analysis = self::analyze($text);

        return hash('sha256', implode(' ', array_map(self::collapse(...), $analysis['tokens'])));
    }

    /** @param array<string, bool> $evasion */
    private static function fold(string $text, array &$evasion): string
    {
        $text = self::wideAndMath($text, $evasion);
        if (class_exists(\Normalizer::class)) {
            $nfkd = \Normalizer::normalize($text, \Normalizer::FORM_KD);
            $text = is_string($nfkd) ? (string) preg_replace('/\p{Mn}+/u', '', $nfkd) : $text;
        } else {
            $text = (string) preg_replace('/\p{Mn}+/u', '', $text);
        }
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, self::diacritics());
        $before = $text;
        $text = strtr($text, self::CONFUSABLES);
        if ($text !== $before) {
            $evasion['confusables'] = true;
        }

        return $text;
    }

    /** Fullwidth, matematické písmo, písmena a číslice v kroužku → ASCII. */
    private static function wideAndMath(string $text, array &$evasion): string
    {
        $out = '';
        $changed = false;
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            $cp = mb_ord($char, 'UTF-8');
            $mapped = null;
            if ($cp >= 0xFF01 && $cp <= 0xFF5E) {
                $mapped = chr($cp - 0xFEE0);
            } elseif ($cp >= 0x1D400 && $cp <= 0x1D6A3) {
                $i = ($cp - 0x1D400) % 52;
                $mapped = $i < 26 ? chr(65 + $i) : chr(97 + $i - 26);
            } elseif ($cp >= 0x1D7CE && $cp <= 0x1D7FF) {
                $mapped = (string) (($cp - 0x1D7CE) % 10);
            } elseif ($cp >= 0x24B6 && $cp <= 0x24CF) {
                $mapped = chr(65 + $cp - 0x24B6);
            } elseif ($cp >= 0x24D0 && $cp <= 0x24E9) {
                $mapped = chr(97 + $cp - 0x24D0);
            } elseif ($cp >= 0x1F130 && $cp <= 0x1F189) {
                $mapped = chr(65 + ($cp - 0x1F130) % 26);
            } elseif ($cp >= 0x1F1E6 && $cp <= 0x1F1FF) {
                // Regionální indikátory (vlajková písmena) použitá jako písmena.
                $mapped = chr(97 + $cp - 0x1F1E6);
            } elseif ($cp >= 0x2460 && $cp <= 0x2468) {
                $mapped = (string) ($cp - 0x2460 + 1);
            }
            if ($mapped !== null) {
                $changed = true;
                $out .= $mapped;
            } else {
                $out .= $char;
            }
        }
        if ($changed) {
            $evasion['confusables'] = true;
        }

        return $out;
    }

    /** @return list<string> slova z písmen a číslic */
    private static function words(string $chunk): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', $chunk, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @param list<list<string>> $chunks slova po kusech textu
     * @return list<string>
     */
    private static function joinSpaced(array $chunks): array
    {
        $single = static fn (string $t): bool => mb_strlen($t) === 1 && preg_match('/\p{L}/u', $t) === 1;
        $out = [];
        $run = [];
        $flush = static function () use (&$out, &$run): void {
            if (count($run) >= 3) {
                $out[] = implode('', $run);
            } else {
                array_push($out, ...$run);
            }
            $run = [];
        };
        foreach ($chunks as $words) {
            if (count($words) === 1 && $single($words[0])) {
                $run[] = $words[0];
                continue;
            }
            $flush();
            if (count($words) >= 2 && count(array_filter($words, $single)) === count($words)) {
                $out[] = implode('', $words);
                continue;
            }
            array_push($out, ...$words);
        }
        $flush();

        return $out;
    }

    /** Slovo, které míchá latinku s cyrilicí nebo řečtinou (typické obcházení filtru). */
    private static function mixesScripts(string $text): bool
    {
        foreach (preg_split('/[^\p{L}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $latin = preg_match('/\p{Latin}/u', $word) === 1;
            $other = preg_match('/[\p{Cyrillic}\p{Greek}]/u', $word) === 1;
            if ($latin && $other) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> */
    private static function diacritics(): array
    {
        if (self::$diacritics === null) {
            self::$diacritics = [];
            foreach (self::DIACRITICS as $base => $chars) {
                foreach (preg_split('//u', $chars, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
                    self::$diacritics[$char] = $base;
                }
            }
        }

        return self::$diacritics;
    }
}
