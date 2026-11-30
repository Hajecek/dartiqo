<?php

declare(strict_types=1);

/**
 * Vertikální průchod přes HTTP: přihlášený uživatel Dartiqo → založení kariéry → posun času →
 * rozhodnutí → opětovné načtení. Běží proti spuštěnému serveru a dvěma lokálním testovacím účtům.
 *
 *   CAREER_E2E_BASE=http://127.0.0.1:8097 php tests/career/e2e-api.php
 *
 * Účty: CAREER_E2E_USER_A / CAREER_E2E_PASS_A a *_B (v .env, jen lokální vývoj).
 */
require dirname(__DIR__, 2) . '/app/Support/helpers.php';
load_env_file(dirname(__DIR__, 2) . '/.env');

$base = rtrim(getenv('CAREER_E2E_BASE') ?: 'http://127.0.0.1:8097', '/');
$failures = 0;

function call(string $method, string $url, ?array $body = null, ?string $token = null, array $headers = []): array
{
    $h = ['Accept: application/json', 'Content-Type: application/json'];
    if ($token !== null) {
        $h[] = 'Authorization: Bearer ' . $token;
    }
    foreach ($headers as $k => $v) {
        $h[] = $k . ': ' . $v;
    }
    $ctx = stream_context_create(['http' => [
        'method' => $method,
        'header' => implode("\r\n", $h),
        'content' => $body !== null ? json_encode($body) : '',
        'ignore_errors' => true,
        'timeout' => 20,
    ]]);
    $raw = file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m)) {
            $status = (int) $m[1];
        }
    }

    return ['status' => $status, 'body' => json_decode((string) $raw, true) ?? ['raw' => $raw]];
}

function check(bool $ok, string $label): void
{
    global $failures;
    fwrite(STDOUT, ($ok ? '  ✓ ' : '  ✗ ') . $label . "\n");
    $failures += $ok ? 0 : 1;
}

$login = static function (string $who) use ($base): string {
    $r = call('POST', $base . '/api/v1/auth/login', ['identity' => getenv('CAREER_E2E_USER_' . $who), 'password' => getenv('CAREER_E2E_PASS_' . $who), 'device' => 'career-e2e']);
    if (($r['body']['token'] ?? '') === '') {
        fwrite(STDERR, "Přihlášení {$who} selhalo: " . json_encode($r) . "\n");
        exit(1);
    }

    return $r['body']['token'];
};

fwrite(STDOUT, "Vertikální průchod proti {$base}\n");
$a = $login('A');
$b = $login('B');
check(true, 'existující účty Dartiqo se přihlásí bez nové registrace');

$r = call('GET', $base . '/api/v1/careers', null, null);
check($r['status'] === 401, 'bez tokenu 401');

$key = 'e2e-create-' . bin2hex(random_bytes(4));
$payload = ['first_name' => 'E2E', 'last_name' => 'Pilot', 'country' => 'CZE', 'age' => 22, 'start_level' => 'amateur', 'ability_mode' => 'dartiqo_stats', 'start_season' => 2026];
$created = call('POST', $base . '/api/v1/careers', $payload, $a, ['Idempotency-Key' => $key]);
check($created['status'] === 200 && ($created['body']['created'] ?? false) === true, 'založení kariéry (201/200, created)');
$id = (string) ($created['body']['id'] ?? '');
$again = call('POST', $base . '/api/v1/careers', $payload, $a, ['Idempotency-Key' => $key]);
check(($again['body']['id'] ?? '') === $id && ($again['body']['created'] ?? true) === false, 'opakované založení se stejným klíčem nevytvoří druhou kariéru');
$second = call('POST', $base . '/api/v1/careers', $payload + ['name' => 'Druhá'], $a);
check(($second['body']['id'] ?? $id) !== $id, 'druhá nezávislá kariéra');

$list = call('GET', $base . '/api/v1/careers', null, $a);
$ids = array_column($list['body']['careers'] ?? [], 'id');
check(in_array($id, $ids, true) && in_array($second['body']['id'], $ids, true), 'seznam obsahuje obě kariéry');

$state = call('GET', $base . '/api/v1/careers/' . $id, null, $a)['body']['state'];
check($state['career']['current_game_date'] === '2026-01-01' && $state['career']['state_version'] === 1, 'výchozí herní datum 2026-01-01, verze 1');

check(call('GET', $base . '/api/v1/careers/' . $id, null, $b)['status'] === 404, 'cizí uživatel kariéru nevidí (404)');
check(call('POST', $base . '/api/v1/careers/' . $id . '/advance', ['mode' => 'day'], $b)['status'] === 404, 'cizí uživatel nemůže posunout čas (404)');
check(!in_array($id, array_column(call('GET', $base . '/api/v1/careers', null, $b)['body']['careers'] ?? [], 'id'), true), 'kariéra není v seznamu jiného uživatele');

$adv = call('POST', $base . '/api/v1/careers/' . $id . '/advance', ['mode' => 'next_event', 'expected_version' => 1], $a, ['Idempotency-Key' => 'e2e-adv-' . $id]);
$pending = $adv['body']['state']['pending_decision'] ?? null;
check($adv['status'] === 200 && $pending !== null && $pending['type'] === 'registration', 'Pokračovat se zastaví na registraci');
$replay = call('POST', $base . '/api/v1/careers/' . $id . '/advance', ['mode' => 'next_event', 'expected_version' => 1], $a, ['Idempotency-Key' => 'e2e-adv-' . $id]);
check(($replay['body']['replayed'] ?? false) === true && $replay['body']['state_version'] === $adv['body']['state_version'], 'opakovaný požadavek se nezpracuje znovu');
$stale = call('POST', $base . '/api/v1/careers/' . $id . '/advance', ['mode' => 'day', 'expected_version' => 1], $a);
check($stale['status'] === 409, 'zastaralá verze → 409');
check(call('POST', $base . '/api/v1/careers/' . $id . '/advance', ['mode' => 'day'], $a)['status'] === 409, 'čas stojí, dokud čeká rozhodnutí');

$dec = call('POST', $base . '/api/v1/careers/' . $id . '/events/' . $pending['event_id'] . '/decide', ['choice' => 'register'], $a);
check($dec['status'] === 200 && count($dec['body']['state']['registrations']) === 1, 'přihláška na turnaj');
$version = $dec['body']['state_version'];
$date = $dec['body']['state']['career']['current_game_date'];

// „Odhlášení a návrat“: nový token, nový stav z DB
$a2 = $login('A');
$restored = call('GET', $base . '/api/v1/careers/' . $id, null, $a2)['body']['state'];
check($restored['career']['state_version'] === $version && $restored['career']['current_game_date'] === $date && count($restored['registrations']) === 1, 'po novém přihlášení kariéra pokračuje přesně ve stejném stavu');

$other = call('GET', $base . '/api/v1/careers/' . $second['body']['id'], null, $a)['body']['state'];
check($other['career']['current_game_date'] === '2026-01-01' && $other['career']['state_version'] === 1, 'druhá kariéra zůstala nedotčená');

$bad = call('POST', $base . '/api/v1/careers', ['first_name' => ''], $a);
check($bad['status'] === 422 && isset($bad['body']['fields']['first_name']), 'neplatný vstup → 422 s poli');

check(call('POST', $base . '/api/v1/careers/' . $second['body']['id'] . '/delete', [], $b)['status'] === 404, 'cizí uživatel nemůže smazat');
check(call('POST', $base . '/api/v1/careers/' . $second['body']['id'] . '/delete', [], $a)['status'] === 200, 'vlastník smaže druhou kariéru');

fwrite(STDOUT, $failures === 0 ? "\nVertikální průchod OK\n" : "\n{$failures} kontrol selhalo\n");
exit($failures === 0 ? 0 : 1);
