<?php

declare(strict_types=1);

namespace App\Safety\Media;

/**
 * OCR přes Tesseract (zdarma, běží na serveru). Text z obrázku pak prochází stejným
 * Safety Shield Enginem jako běžný text. Bez Tesseractu vrací null a stav „není k dispozici“.
 */
class Ocr
{
    public function available(): bool
    {
        return ExternalTools::tesseract() !== null;
    }

    /** Text z obrázku, nebo null (OCR není k dispozici / selhalo). */
    public function extract(string $imageFile): ?string
    {
        $binary = ExternalTools::tesseract();
        if ($binary === null || !is_file($imageFile)) {
            return null;
        }
        $langs = (string) (getenv('OCR_LANGS') ?: 'eng');
        $result = ExternalTools::run([$binary, $imageFile, 'stdout', '-l', $langs, '--psm', '11'], 25);
        if (!$result['ok'] && $langs !== 'eng') {
            // Chybějící jazyková data: zkusí se aspoň angličtina.
            $result = ExternalTools::run([$binary, $imageFile, 'stdout', '-l', 'eng', '--psm', '11'], 25);
        }
        if (!$result['ok']) {
            return null;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $result['stdout']));

        return mb_substr($text, 0, 4000);
    }
}
