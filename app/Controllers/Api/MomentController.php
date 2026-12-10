<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Repositories\MomentRepository;
use App\Services\MomentPayload;
use App\Services\MomentStorage;
use InvalidArgumentException;

/** Moments z aplikace: údaje v tabulce moments, video a náhled v storage/moments. */
final class MomentController extends ApiController
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $this->json(['ok' => true, 'moments' => (new MomentRepository(db()))->forUser((int) $user['id'])]);
    }

    /** Údaje Momentu (JSON). Opakované poslání je přepíše, třeba po úpravě komentáře. */
    public function store(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $clientId = $this->clientId($params);
        try {
            $columns = MomentPayload::parse($request->all());
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        (new MomentRepository(db()))->save((int) $user['id'], $clientId, $columns);
        $this->json(['ok' => true]);
    }

    /** Video (pole video) a náhled (pole thumbnail) jako multipart/form-data. */
    public function media(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $userId = (int) $user['id'];
        $clientId = $this->clientId($params);
        $moments = new MomentRepository(db());
        $existing = $moments->find($userId, $clientId);
        if ($existing === null) {
            $this->json(['ok' => false, 'message' => 'Nejdřív pošli údaje Momentu.'], 404);
        }
        $video = $_FILES['video'] ?? null;
        if (!is_array($video) || ($video['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->json(['ok' => false, 'message' => 'Chybí video.'], 422);
        }

        $storage = new MomentStorage();
        try {
            $videoPath = $storage->storeVideo($userId, $clientId, (string) $video['tmp_name']);
            $thumbPath = $existing['thumbnail_path'];
            $thumb = $_FILES['thumbnail'] ?? null;
            if (is_array($thumb) && ($thumb['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $thumbPath = $storage->storeThumbnail($userId, $clientId, (string) $thumb['tmp_name']);
            }
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        $moments->attachFiles($userId, $clientId, $videoPath, (int) filesize($storage->absolute($videoPath)), $thumbPath);
        $this->json(['ok' => true]);
    }

    /** @param array<string, string> $params */
    public function destroy(Request $request, array $params = []): void
    {
        $user = $this->requireUser($request);
        $row = (new MomentRepository(db()))->delete((int) $user['id'], $this->clientId($params));
        if ($row !== null) {
            $storage = new MomentStorage();
            $storage->delete($row['video_path']);
            $storage->delete($row['thumbnail_path']);
        }
        $this->json(['ok' => true]);
    }

    /** @param array<string, string> $params */
    public function video(Request $request, array $params = []): void
    {
        $this->serve($request, $params, 'video_path', 'video/mp4');
    }

    /** @param array<string, string> $params */
    public function thumbnail(Request $request, array $params = []): void
    {
        $this->serve($request, $params, 'thumbnail_path', 'image/jpeg');
    }

    /**
     * Vydá soubor majiteli, s podporou Range (přehrávač videa si bere části).
     *
     * @param array<string, string> $params
     */
    private function serve(Request $request, array $params, string $column, string $type): never
    {
        $user = $this->requireUser($request);
        $row = (new MomentRepository(db()))->find((int) $user['id'], $this->clientId($params));
        $file = $row !== null && $row[$column] !== null ? (new MomentStorage())->absolute((string) $row[$column]) : null;
        if ($file === null || !is_file($file)) {
            $this->json(['ok' => false, 'message' => 'Soubor Momentu tu není.'], 404);
        }

        $size = (int) filesize($file);
        $start = 0;
        $end = $size - 1;
        if (preg_match('/^bytes=(\d*)-(\d*)$/', $request->header('Range'), $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $end : min($end, (int) $m[2]);
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header("Content-Range: bytes */{$size}");
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes {$start}-{$end}/{$size}");
        }
        header('Content-Type: ' . $type);
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        header('Cache-Control: private, max-age=86400');
        $handle = fopen($file, 'rb');
        fseek($handle, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($handle)) {
            $chunk = fread($handle, min(65536, $left));
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            $left -= strlen($chunk);
        }
        fclose($handle);
        exit;
    }

    /** @param array<string, string> $params */
    private function clientId(array $params): string
    {
        $clientId = strtolower((string) ($params['id'] ?? ''));
        if (!MomentPayload::isUuid($clientId)) {
            $this->json(['ok' => false, 'message' => 'Neplatné id Momentu.'], 422);
        }

        return $clientId;
    }
}
