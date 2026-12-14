<?php

declare(strict_types=1);

namespace App\Safety\Providers;

use App\Core\Database;

/**
 * Přepis zvukové stopy videa (OpenAI /v1/audio/transcriptions). Je placený, proto je ve výchozím
 * nastavení vypnutý (check_audio) a zapíná ho admin. Přepis pak prochází textovou moderací.
 */
final class OpenAiTranscriber
{
    private const ENDPOINT = 'https://api.openai.com/v1/audio/transcriptions';

    public function __construct(
        private readonly Database $db,
        private readonly string $apiKey,
        private readonly string $model = 'gpt-4o-mini-transcribe',
    ) {
    }

    public function transcribe(string $audioFile): string
    {
        if ($this->apiKey === '') {
            throw new ProviderUnavailable('OpenAI API klíč není nastavený.');
        }
        $started = microtime(true);
        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey],
            CURLOPT_POSTFIELDS => ['model' => $this->model, 'response_format' => 'json', 'file' => new \CURLFile($audioFile, 'audio/mpeg', 'audio.mp3')],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 60,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $latency = (int) round((microtime(true) - $started) * 1000);
        $decoded = is_string($body) ? json_decode($body, true) : null;
        $ok = $status === 200 && is_array($decoded) && isset($decoded['text']);
        try {
            $this->db->insert('moderation_api_calls', [
                'provider' => 'openai', 'operation' => 'transcribe', 'ok' => $ok ? 1 : 0, 'http_status' => $status ?: null,
                'rate_limited' => $status === 429 ? 1 : 0, 'latency_ms' => $latency, 'error' => $ok ? null : 'transcription failed',
            ]);
        } catch (\Throwable) {
        }
        if ($status === 0 || $status === 429 || $status >= 500) {
            throw new ProviderUnavailable('Přepis zvuku teď nejde.', $status === 429);
        }
        if (!$ok) {
            throw new ProviderRejected('Přepis zvuku selhal.');
        }

        return mb_substr((string) $decoded['text'], 0, 8000);
    }
}
