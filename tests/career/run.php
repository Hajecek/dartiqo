<?php

declare(strict_types=1);

/**
 * Testy kariérního režimu bez externích závislostí.
 *   php tests/career/run.php [filtr]
 *
 * Běží proti samostatné DB (CAREER_TEST_DB_DATABASE, výchozí dartiqo_carreer_test), kterou před během
 * vyprázdní a znovu zmigruje. Hlavní DB Dartiqo se jen čte.
 */

$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';
$testDb = getenv('CAREER_TEST_DB_DATABASE') ?: 'dartiqo_carreer_test';
if (!str_ends_with($testDb, '_test')) {
    fwrite(STDERR, "Testovací DB se musí jmenovat *_test (bezpečnostní pojistka).\n");
    exit(1);
}
// Konfigurace se čte až v Application::create(), proto stačí přepsat proměnnou tady.
putenv('CAREER_DB_DATABASE=' . $testDb);

use App\Career\Support\CareerMigrator;
use App\Core\Application;

$app = Application::create();
$db = career_db();
$current = (string) $db->pdo()->query('SELECT DATABASE()')->fetchColumn();
if ($current !== $testDb) {
    fwrite(STDERR, "Připojení nemíří do testovací DB ({$current}).\n");
    exit(1);
}

// Čistá testovací DB
$db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($db->fetchAll('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ?', [$testDb]) as $row) {
    $db->pdo()->exec('DROP TABLE `' . str_replace('`', '', $row['t']) . '`');
}
$db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
(new CareerMigrator($db, $testDb, (string) $app->config('database')['database'], $root . '/database/career/migrations'))->migrate();

final class AssertionFailed extends RuntimeException
{
}

/** @var array<string, callable> $tests */
$tests = [];
function test(string $name, callable $fn): void
{
    $GLOBALS['tests'][$name] = $fn;
}
function ok(bool $condition, string $message = 'očekávána pravda'): void
{
    if (!$condition) {
        throw new AssertionFailed($message);
    }
}
function same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionFailed(($message !== '' ? $message . ': ' : '') . 'očekáváno ' . var_export($expected, true) . ', dostal ' . var_export($actual, true));
    }
}
/** @return \App\Career\Support\CareerException */
function throws(callable $fn, ?string $code = null): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($code !== null && (!$e instanceof \App\Career\Support\CareerException || $e->errorCode !== $code)) {
            throw new AssertionFailed("Čekal jsem chybu '{$code}', dostal " . get_class($e) . ': ' . $e->getMessage());
        }

        return $e;
    }
    throw new AssertionFailed('Čekal jsem výjimku' . ($code ? " '{$code}'" : '') . ', žádná nenastala.');
}

foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    require $file;
}

$filter = $argv[1] ?? '';
$passed = 0;
$failed = 0;
foreach ($tests as $name => $fn) {
    if ($filter !== '' && !str_contains($name, $filter)) {
        continue;
    }
    try {
        $fn();
        $passed++;
        fwrite(STDOUT, "  ✓ {$name}\n");
    } catch (Throwable $e) {
        $failed++;
        $where = $e instanceof AssertionFailed ? '' : ' [' . get_class($e) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . ']';
        fwrite(STDOUT, "  ✗ {$name}\n      {$e->getMessage()}{$where}\n");
    }
}
fwrite(STDOUT, sprintf("\n%d prošlo, %d selhalo\n", $passed, $failed));
exit($failed > 0 ? 1 : 0);
