<?php

declare(strict_types=1);

namespace App\Safety\Providers;

use App\Core\Database;

/**
 * OpenAI Moderation API (POST /v1/moderations, model omni-moderation-latest).
 * Klíč jen z prostředí serveru (OPENAI_API_KEY), nikdy ne z klienta.
 *
 * Odpovědi se ukládají do moderation_cache podle otisku vstupu a modelu: ukládají se skóre,
 * ne rozhodnutí, takže změna prahů platí okamžitě i pro výsledky z cache.
 * Každé volání (i z cache) se zapíše do moderation_api_calls kvůli System Health a počtu požadavků.
 */
final class OpenAiModeration implements ModerationProvider
{
    private const ENDPOINT = 'https://api.openai.com/v1/moderations';

    public function __construct(
        private readonly Database $db,
        private readonly string $apiKey,
        private readonly string $model = 'omni-moderation-latest',
        private readonly int $timeoutSeconds = 8,
        private readonly int $cacheDays = 30,
    ) {
    }

    public function configured(): bool
    {
        return $this->apiKey !== '';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function classify(string|array $input): array
    {
        if (!$this->configured()) {
            throw new ProviderUnavailable('OpenAI API klíč není nastavený.');
        }
        $isImage = is_array($input);
        $payloadInput = $isImage
            ? [['type' => 'image_url', 'image_url' => ['url' => (string) $input['image']]]]
            : (string) $input;
        $hash = hash('sha256', ($isImage ? 'image:' : 'text:') . ($isImage ? (string) $input['image'] : (string) $input));

        $cached = $this->db->fetch('SELECT response FROM moderation_cache WHERE input_hash = ? AND model = ? AND expires_at > UTC_TIMESTAMP()', [$hash, $this->model]);
        if ($cached !== null) {
            $this->db->query('UPDATE moderation_cache SET hits = hits + 1 WHERE input_hash = ? AND model = ?', [$hash, $this->model]);
            $this->log($isImage ? 'image' : 'text', true, null, 0, true, null, null);
            $result = json_decode((string) $cached['response'], true);

            return self::shape(is_array($result) ? $result : []) + ['cached' => true];
        }

        $started = microtime(true);
        $headers = [];
        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $this->apiKey],
            CURLOPT_POSTFIELDS => json_encode(['model' => $this->model, 'input' => $payloadInput], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_CONNECTTIMEOUT => min(5, $this->timeoutSeconds),
            CURLOPT_TIMEOUT => $this->timeoutSeconds + ($isImage ? 7 : 0),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        $latency = (int) round((microtime(true) - $started) * 1000);
        $remaining = isset($headers['x-ratelimit-remaining-requests']) ? (int) $headers['x-ratelimit-remaining-requests'] : null;
        $operation = $isImage ? 'image' : 'text';

        if ($body === false || $status === 0) {
            $this->log($operation, false, null, $latency, false, 'network: ' . mb_substr($curlError, 0, 200), $remaining);
            throw new ProviderUnavailable('OpenAI neodpovědělo: ' . $curlError);
        }
        if ($status === 429) {
            $retry = isset($headers['retry-after']) ? max(1, (int) $headers['retry-after']) : null;
            $this->log($operation, false, 429, $latency, false, 'rate limited', $remaining, true);
            throw new ProviderUnavailable('OpenAI rate limit.', true, $retry);
        }
        if ($status >= 500) {
            $this->log($operation, false, $status, $latency, false, 'server error', $remaining);
            throw new ProviderUnavailable('OpenAI vrátilo chybu ' . $status . '.');
        }
        $decoded = json_decode((string) $body, true);
        if ($status >= 400 || !is_array($decoded) || !isset($decoded['results'][0])) {
            $message = is_array($decoded) ? (string) ($decoded['error']['message'] ?? 'invalid response') : 'invalid response';
            $this->log($operation, false, $status, $latency, false, mb_substr($message, 0, 200), $remaining);
            if ($status === 401 || $status === 403) {
                // Neplatný klíč není chyba obsahu: zkusí se znovu, až admin klíč opraví.
                throw new ProviderUnavailable('OpenAI odmítlo klíč (' . $status . ').');
            }
            throw new ProviderRejected('OpenAI vstup odmítlo: ' . $message);
        }
        $result = (array) $decoded['results'][0];
        $this->log($operation, true, $status, $latency, false, null, $remaining);
        $this->db->query(
            'INSERT INTO moderation_cache (input_hash, model, response, expires_at) VALUES (?, ?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? DAY))
             ON DUPLICATE KEY UPDATE response = VALUES(response), expires_at = VALUES(expires_at)',
            [$hash, $this->model, json_encode([
                'flagged' => (bool) ($result['flagged'] ?? false),
                'category_scores' => $result['category_scores'] ?? [],
                'category_applied_input_types' => $result['category_applied_input_types'] ?? [],
            ], JSON_THROW_ON_ERROR), max(1, $this->cacheDays)]
        );

        return self::shape($result) + ['cached' => false];
    }

    /**
     * @param array<string, mixed> $result
     * @return array{scores: array<string, float>, flagged: bool, applied: array<string, list<string>>}
     */
    private static function shape(array $result): array
    {
        $scores = [];
        foreach ((array) ($result['category_scores'] ?? []) as $category => $score) {
            if (is_numeric($score)) {
                $scores[(string) $category] = (float) $score;
            }
        }
        $applied = [];
        foreach ((array) ($result['category_applied_input_types'] ?? []) as $category => $types) {
            $applied[(string) $category] = array_values(array_map('strval', (array) $types));
        }

        return ['scores' => $scores, 'flagged' => (bool) ($result['flagged'] ?? false), 'applied' => $applied];
    }

    private function log(string $operation, bool $ok, ?int $status, int $latency, bool $cached, ?string $error, ?int $remaining, bool $rateLimited = false): void
    {
        try {
            $this->db->insert('moderation_api_calls', [
                'provider' => 'openai',
                'operation' => $operation,
                'ok' => $ok ? 1 : 0,
                'http_status' => $status,
                'rate_limited' => $rateLimited ? 1 : 0,
                'cached' => $cached ? 1 : 0,
                'latency_ms' => $latency,
                'error' => $error,
                'remaining_requests' => $remaining,
            ]);
        } catch (\Throwable) {
            // Záznam statistik nesmí shodit kontrolu.
        }
    }
}
