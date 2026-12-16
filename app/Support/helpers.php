<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Auth;
use App\Core\Database;

function app(): Application
{
    return Application::getInstance();
}

function db(): Database
{
    return app()->db();
}

/** Připojení ke kariérní databázi dartiqo_carreer. Nikdy nesahá na hlavní DB. */
function career_db(): Database
{
    return app()->careerDb();
}

/** Připojení k databázi Dartiqo Social (dartiqo_social). Nikdy nesahá na hlavní DB. */
function social_db(): Database
{
    return app()->socialDb();
}

/**
 * Započítá dohraný zápas hráče do jeho výzev v Social. Stejné zapojení pro nahrání lokálního
 * i dohrání online zápasu. Chybu jen zaloguje, takže uložení zápasu nikdy neshodí.
 */
function record_challenge_match(int $userId, string $clientId): void
{
    try {
        (new App\Social\ChallengeRecorder(
            new App\Social\SocialMatchReader(db()),
            new App\Social\MatchAudit(),
            new App\Social\SocialChallenges(social_db())
        ))->recordMatch($userId, $clientId);
    } catch (Throwable $e) {
        error_log('record_challenge_match: ' . $e->getMessage());
    }
    // Dart Battle ze zpráv: dohraný online zápas výzvy dostane výsledek a systémovou zprávu.
    try {
        (new App\Social\Messages\MessageService(
            new App\Social\Messages\MessageRepository(social_db()),
            new App\Social\SocialPeople(db())
        ))->cards()->battles()->recordMatch($clientId);
    } catch (Throwable $e) {
        error_log('record_battle_match: ' . $e->getMessage());
    }
    // Group League: dohraný online zápas ligy dostane výsledek, tabulka se přepočítá.
    try {
        (new App\Social\Messages\MessageService(
            new App\Social\Messages\MessageRepository(social_db()),
            new App\Social\SocialPeople(db())
        ))->leagues()->recordMatch($clientId);
    } catch (Throwable $e) {
        error_log('record_league_match: ' . $e->getMessage());
    }
    // Watch Together: sdílené karty dohraného zápasu uzavřou tipy.
    try {
        (new App\Social\Messages\MessageService(
            new App\Social\Messages\MessageRepository(social_db()),
            new App\Social\SocialPeople(db())
        ))->cards()->watch()->recordMatch($clientId);
    } catch (Throwable $e) {
        error_log('record_watch_match: ' . $e->getMessage());
    }
    // Dart Streak: dohraný online zápas dvojice je společná aktivita dne.
    try {
        (new App\Social\Messages\MessageService(
            new App\Social\Messages\MessageRepository(social_db()),
            new App\Social\SocialPeople(db())
        ))->cards()->streaks()->recordMatch(db(), $clientId);
    } catch (Throwable $e) {
        error_log('record_streak_match: ' . $e->getMessage());
    }
}

/** Načte KEY=VALUE řádky ze souboru. Už nastavenou proměnnou prostředí nepřepíše. */
function load_env_file(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $key) || getenv($key) !== false) {
            continue;
        }
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        putenv($key . '=' . $value);
    }
}

function auth(): Auth
{
    return app()->auth();
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return app()->url($path);
}

/** Portrét bota z aplikace, úrovně 1–20. Jinak prázdný řetězec. */
function bot_photo(mixed $level): string
{
    $level = (int) $level;
    if ($level < 1 || $level > 20) {
        return '';
    }

    return asset('images/bots/' . $level . '.jpg');
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = dirname(__DIR__, 2) . '/assets/' . $path;
    $version = is_file($file) ? '?v=' . filemtime($file) : '';

    return app()->url('/assets/' . $path) . $version;
}
