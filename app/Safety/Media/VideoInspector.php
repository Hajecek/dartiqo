<?php

declare(strict_types=1);

namespace App\Safety\Media;

/**
 * Samostatná pipeline pro video: rovnoměrně rozložené snímky z celého videa (ne jen náhled)
 * přes ffmpeg; volitelně zvuková stopa pro přepis. Soubory vznikají v dočasné složce
 * storage/safety/tmp a po kontrole se mažou.
 */
class VideoInspector
{
    public function available(): bool
    {
        return ExternalTools::ffmpeg() !== null && ExternalTools::ffprobe() !== null;
    }

    /**
     * Snímky videa jako JPEG soubory (volající je po použití smaže přes cleanup()).
     *
     * @return list<string>|null null = video nejde rozebrat (chybí ffmpeg, poškozený soubor)
     */
    public function frames(string $video, int $count): ?array
    {
        $ffmpeg = ExternalTools::ffmpeg();
        $ffprobe = ExternalTools::ffprobe();
        if ($ffmpeg === null || $ffprobe === null || !is_file($video)) {
            return null;
        }
        $probe = ExternalTools::run([$ffprobe, '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=noprint_wrappers=1:nokey=1', $video], 15);
        $duration = (float) trim($probe['stdout']);
        if (!$probe['ok'] || $duration <= 0) {
            return null;
        }
        $dir = self::tempDir();
        $frames = [];
        $count = max(1, min(20, $count));
        for ($i = 0; $i < $count; $i++) {
            // Snímky v intervalech přes celé video, i úplně na začátku a těsně před koncem.
            $at = $count === 1 ? $duration / 2 : min($duration - 0.05, $duration * $i / ($count - 1));
            $target = $dir . '/' . bin2hex(random_bytes(8)) . '.jpg';
            $run = ExternalTools::run([$ffmpeg, '-nostdin', '-v', 'error', '-ss', sprintf('%.2f', max(0, $at)), '-i', $video, '-frames:v', '1', '-vf', 'scale=640:-2', '-q:v', '4', '-y', $target], 20);
            if ($run['ok'] && is_file($target) && filesize($target) > 0) {
                $frames[] = $target;
            }
        }

        return $frames === [] ? null : $frames;
    }

    /** Zvuková stopa jako MP3 pro přepis, nebo null (bez zvuku / bez ffmpeg). */
    public function audio(string $video): ?string
    {
        $ffmpeg = ExternalTools::ffmpeg();
        if ($ffmpeg === null || !is_file($video)) {
            return null;
        }
        $target = self::tempDir() . '/' . bin2hex(random_bytes(8)) . '.mp3';
        $run = ExternalTools::run([$ffmpeg, '-nostdin', '-v', 'error', '-i', $video, '-vn', '-ac', '1', '-ar', '16000', '-b:a', '48k', '-t', '120', '-y', $target], 40);

        return $run['ok'] && is_file($target) && filesize($target) > 1000 ? $target : null;
    }

    /** @param list<string> $files */
    public static function cleanup(array $files): void
    {
        foreach ($files as $file) {
            if (str_starts_with($file, self::tempDir() . '/')) {
                @unlink($file);
            }
        }
    }

    public static function tempDir(): string
    {
        $dir = dirname(__DIR__, 3) . '/storage/safety/tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }

        return $dir;
    }
}
