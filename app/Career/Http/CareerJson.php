<?php

declare(strict_types=1);

namespace App\Career\Http;

use App\Career\Support\CareerException;
use App\Core\Request;
use Throwable;

/** Společné JSON odpovědi kariérních endpointů (web i mobilní API). */
final class CareerJson
{
    /** @param array<string, mixed> $payload */
    public static function send(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $client = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($client === '127.0.0.1' || $client === '::1') {
            header('Connection: close');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Spustí akci a převede chyby na JSON. Neočekávaná chyba se zaloguje, klient dostane obecnou zprávu.
     *
     * @param callable(): array<string, mixed> $action
     */
    public static function run(callable $action): never
    {
        try {
            $result = $action();
        } catch (CareerException $e) {
            self::send(['ok' => false, 'error' => $e->errorCode, 'message' => $e->getMessage()] + $e->context, $e->status);
        } catch (Throwable $e) {
            error_log('[career] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            self::send(['ok' => false, 'error' => 'server', 'message' => 'Kariéru se nepodařilo uložit. Zkus to znovu.'], 500);
        }
        self::send(['ok' => true] + $result);
    }

    public static function idempotencyKey(Request $request): ?string
    {
        $key = $request->header('Idempotency-Key');
        if ($key === '') {
            $value = $request->all()['idempotency_key'] ?? null;
            $key = is_string($value) ? $value : '';
        }

        return \App\Career\Support\CareerInput::idempotencyKey($key === '' ? null : $key);
    }
}
