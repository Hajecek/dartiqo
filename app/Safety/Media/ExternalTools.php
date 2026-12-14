<?php

declare(strict_types=1);

namespace App\Safety\Media;

/**
 * Bezplatné nástroje na serveru: Tesseract (OCR) a ffmpeg/ffprobe (snímky a zvuk z videa).
 * Cesty z prostředí (TESSERACT_PATH, FFMPEG_PATH, FFPROBE_PATH), jinak z běžných umístění.
 * Spouští se bez shellu (proc_open s polem argumentů) a s časovým limitem.
 */
final class ExternalTools
{
    private const SEARCH = ['/opt/homebrew/bin', '/usr/local/bin', '/usr/bin', '/bin'];

    public static function tesseract(): ?string
    {
        return self::find('TESSERACT_PATH', 'tesseract');
    }

    public static function ffmpeg(): ?string
    {
        return self::find('FFMPEG_PATH', 'ffmpeg');
    }

    public static function ffprobe(): ?string
    {
        return self::find('FFPROBE_PATH', 'ffprobe');
    }

    /**
     * @param list<string> $command program a argumenty (bez shellu)
     * @return array{ok: bool, stdout: string, stderr: string, timedOut: bool}
     */
    public static function run(array $command, int $timeoutSeconds = 20): array
    {
        $pipes = [];
        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return ['ok' => false, 'stdout' => '', 'stderr' => 'proc_open failed', 'timedOut' => false];
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + $timeoutSeconds;
        $timedOut = false;
        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($process, 9);
                break;
            }
            usleep(20_000);
            if (strlen($stdout) > 2_000_000) {
                proc_terminate($process, 9);
                break;
            }
        }
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = $status['running'] ? -1 : (int) $status['exitcode'];
        proc_close($process);

        return ['ok' => !$timedOut && $exit === 0, 'stdout' => $stdout, 'stderr' => mb_substr($stderr, 0, 500), 'timedOut' => $timedOut];
    }

    private static function find(string $env, string $name): ?string
    {
        $configured = getenv($env);
        if (is_string($configured) && $configured !== '') {
            return is_file($configured) && is_executable($configured) ? $configured : null;
        }
        foreach (self::SEARCH as $dir) {
            $path = $dir . '/' . $name;
            if (is_file($path) && is_executable($path)) {
                return $path;
            }
        }

        return null;
    }
}
