<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Repositories\ApiTokenRepository;

/** Mobilní API. Přihlášení jen tokenem v hlavičce Authorization, nikdy cookie. */
abstract class ApiController
{
    protected ApiTokenRepository $tokens;

    public function __construct()
    {
        $this->tokens = new ApiTokenRepository(db());
    }

    /** @return array<string, mixed> */
    protected function requireUser(Request $request): array
    {
        $user = $this->tokens->findUser($request->bearerToken());
        if ($user === null) {
            $this->json(['ok' => false, 'message' => 'Přihlášení vypršelo. Přihlas se v aplikaci znovu.'], 401);
        }

        return $user;
    }

    /** @param array<string, mixed> $payload */
    protected function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        // Místní HTTP/1.1 si jinak nechá spojení otevřené. URLSession ho pak
        // znovu použije už zavřené a požadavek čeká, dokud nevyprší čas.
        $client = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($client === '127.0.0.1' || $client === '::1') {
            header('Connection: close');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Odpověď na zásah Safety Shieldu (zákaz publikování, limit, zamítnutý obsah). */
    protected function safetyError(\App\Safety\Exceptions\SafetyException $e): never
    {
        if ($e instanceof \App\Safety\Exceptions\RateLimitedException) {
            header('Retry-After: ' . $e->retryAfter);
        }
        $this->json($e->body(), $e->status());
    }

    /**
     * Spustí akci a odpoví JSON; výjimky Social a Safety Shieldu mapuje na stavové kódy
     * (nenalezeno 404, kvóta 429, neplatný vstup 422, zásah Safety podle výjimky).
     *
     * @param callable(): array<string, mixed> $action
     */
    protected function run(callable $action): never
    {
        try {
            $this->json($action());
        } catch (\App\Social\SocialNotFound $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 404);
        } catch (\App\Social\SocialQuotaExceeded $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 429);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\App\Safety\Exceptions\SafetyException $e) {
            $this->safetyError($e);
        }
    }
}
