<?php

declare(strict_types=1);

/**
 * Jednorázové založení DB DARTIQO FANTASY a omezeného DB uživatele. Spouští správce databáze.
 *
 *   FANTASY_SETUP_ADMIN_USER=root FANTASY_SETUP_ADMIN_PASSWORD= php scripts/fantasy-setup-db.php
 *
 * Heslo uživatele DARTIQO FANTASY se bere z FANTASY_DB_PASSWORD (.env). Skript nic nemaže:
 * DB i uživatele jen vytvoří, pokud neexistují, a nastaví práva pouze na DB DARTIQO FANTASY.
 */
require dirname(__DIR__) . '/bootstrap.php';

$config = require dirname(__DIR__) . '/config/fantasy.php';
$main = require dirname(__DIR__) . '/config/database.php';
$adminUser = getenv('FANTASY_SETUP_ADMIN_USER') ?: 'root';
$adminPass = getenv('FANTASY_SETUP_ADMIN_PASSWORD') ?: '';
$testDb = getenv('FANTASY_TEST_DB_DATABASE') ?: $config['database'] . '_test';
// Oddělená DB pro simulace a zátěžové testy (scripts/fantasy-simulate.php, fantasy-loadtest.php)
$simDb = getenv('FANTASY_SIM_DB_DATABASE') ?: $config['database'] . '_sim';

foreach ([$config['database'], $testDb, $simDb, $config['username']] as $name) {
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
        fwrite(STDERR, "Neplatný název: {$name}\n");
        exit(1);
    }
}
if (in_array($main['database'], [$config['database'], $testDb, $simDb], true)) {
    fwrite(STDERR, "DB DARTIQO FANTASY se nesmí jmenovat stejně jako hlavní DB.\n");
    exit(1);
}
if ($config['password'] === '') {
    fwrite(STDERR, "Nastav FANTASY_DB_PASSWORD (v .env) před založením uživatele.\n");
    exit(1);
}

$pdo = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $config['host'], $config['port']), $adminUser, $adminPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$user = $config['username'];
$host = in_array($config['host'], ['127.0.0.1', 'localhost'], true) ? 'localhost' : '%';
$hosts = $host === 'localhost' ? ['localhost', '127.0.0.1'] : ['%'];

foreach ([$config['database'], $testDb, $simDb] as $database) {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    fwrite(STDOUT, "DB {$database}: ok\n");
}
foreach ($hosts as $h) {
    $exists = (int) $pdo->query('SELECT COUNT(*) FROM mysql.user WHERE User = ' . $pdo->quote($user) . ' AND Host = ' . $pdo->quote($h))->fetchColumn();
    if ($exists === 0) {
        $pdo->exec("CREATE USER '{$user}'@'{$h}' IDENTIFIED BY " . $pdo->quote($config['password']));
        fwrite(STDOUT, "Uživatel {$user}@{$h}: vytvořen\n");
    } else {
        fwrite(STDOUT, "Uživatel {$user}@{$h}: už existuje (heslo se nemění)\n");
    }
    foreach ([$config['database'], $testDb, $simDb] as $database) {
        // Jen DB fantasy. Na hlavní DB dartiqo ani na kariéru uživatel žádná práva nemá. TRIGGER kvůli append-only ledgeru.
        $pdo->exec("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, CREATE TEMPORARY TABLES, LOCK TABLES, TRIGGER ON `{$database}`.* TO '{$user}'@'{$h}'");
    }
}
$pdo->exec('FLUSH PRIVILEGES');
fwrite(STDOUT, "Hotovo. Dál: php scripts/fantasy-migrate.php\n");
