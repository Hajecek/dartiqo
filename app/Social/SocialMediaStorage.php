<?php

declare(strict_types=1);

namespace App\Social;

use App\Services\MomentStorage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Fotky a videa standardního příspěvku. Fotky jdou přes SocialPhotoStorage (čistý zmenšený JPEG),
 * videa se jen přesunou do storage/social/video. Jméno souboru nese uuid příspěvku, pozici média
 * a náhodnou část, takže dva souběžné pokusy se stejným uuid si soubory nepřepíšou ani nesmažou.
 * Třída není final jen kvůli testu souběhu (tests/social/run.php).
 */
class SocialMediaStorage
{
    public const VIDEO_DIR = SocialPhotoStorage::DIR . '/video';
    public const VIDEO_MIMES = ['video/mp4', 'video/quicktime'];
    public const AUDIO_DIR = SocialPhotoStorage::DIR . '/audio';
    /** AAC v kontejneru M4A (tak nahrává iPhone); finfo ho hlásí různě podle verze. */
    public const AUDIO_MIMES = ['audio/x-m4a', 'audio/mp4', 'audio/m4a', 'audio/aac', 'video/mp4'];
    public const MAX_AUDIO_BYTES = 10 * 1024 * 1024;

    public function __construct(private readonly SocialPhotoStorage $photos)
    {
    }

    /** @return array{path: string, width: int, height: int} */
    public function photo(int $userId, string $uuid, int $position, string $tmpFile): array
    {
        return $this->photos->store($userId, $this->name($uuid, $position), $tmpFile);
    }

    /** Náhled videa (poster) jako zmenšený JPEG; vrátí relativní cestu. */
    public function poster(int $userId, string $uuid, int $position, string $tmpFile): string
    {
        return $this->photos->store($userId, $this->name($uuid, $position) . '-poster', $tmpFile)['path'];
    }

    /** Uloží video (MP4/MOV) a vrátí relativní cestu. */
    public function video(int $userId, string $uuid, int $position, string $tmpFile): string
    {
        $size = (int) @filesize($tmpFile);
        if ($size <= 0 || $size > MomentStorage::MAX_VIDEO_BYTES) {
            throw new InvalidArgumentException('Video může mít nejvýše 30 MB.');
        }
        if (!in_array($this->mime($tmpFile), self::VIDEO_MIMES, true)) {
            throw new InvalidArgumentException('Soubor není video MP4 ani MOV.');
        }
        $relative = self::VIDEO_DIR . '/' . $userId . '/' . $this->name($uuid, $position) . '.mp4';
        $target = $this->absolute($relative);
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Nelze vytvořit složku pro videa.');
        }
        $moved = is_uploaded_file($tmpFile) ? move_uploaded_file($tmpFile, $target) : copy($tmpFile, $target);
        if (!$moved) {
            throw new RuntimeException('Video se nepodařilo uložit.');
        }

        return $relative;
    }

    /** Uloží hlasovou zprávu (M4A) a vrátí relativní cestu. */
    public function audio(int $userId, string $uuid, string $tmpFile): string
    {
        $size = (int) @filesize($tmpFile);
        if ($size <= 0 || $size > self::MAX_AUDIO_BYTES) {
            throw new InvalidArgumentException('Hlasová zpráva může mít nejvýše 10 MB.');
        }
        if (!in_array($this->mime($tmpFile), self::AUDIO_MIMES, true)) {
            throw new InvalidArgumentException('Soubor není zvuk M4A.');
        }
        $relative = self::AUDIO_DIR . '/' . $userId . '/' . $this->name($uuid, 0) . '.m4a';
        $target = $this->absolute($relative);
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Nelze vytvořit složku pro hlasové zprávy.');
        }
        $moved = is_uploaded_file($tmpFile) ? move_uploaded_file($tmpFile, $target) : copy($tmpFile, $target);
        if (!$moved) {
            throw new RuntimeException('Hlasovou zprávu se nepodařilo uložit.');
        }

        return $relative;
    }

    /** MIME uloženého videa pro odpověď (MOV zůstává MOV, i když má koncovku .mp4). */
    public function videoMime(string $absolute): string
    {
        $mime = $this->mime($absolute);

        return in_array($mime, self::VIDEO_MIMES, true) ? $mime : 'video/mp4';
    }

    public function absolute(string $relative): string
    {
        return $this->photos->absolute($relative);
    }

    public function delete(?string $relative): void
    {
        $this->photos->delete($relative);
    }

    private function name(string $uuid, int $position): string
    {
        return $uuid . '-' . $position . '-' . bin2hex(random_bytes(4));
    }

    private function mime(string $file): string
    {
        return (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file);
    }
}
