<?php

declare(strict_types=1);

/**
 * Jednorázové založení DB Dartiqo Tournament Hub a omezeného DB uživatele. Spouští správce databáze.
 *
 *   TOURNAMENTS_SETUP_ADMIN_USER=root TOURNAMENTS_SETUP_ADMIN_PASSWORD= php scripts/tournaments-setup-db.php
 *
 * Heslo uživatele Tournament Hub se bere z TOURNAMENTS_DB_PASSWORD (.env). Skript nic nemaže:
 * DB i uživatele jen vytvoří, pokud neexistují, a nastaví práva pouze na DB Tournament Hub.
 */
require dirname(__DIR__) . '/bootstrap.php';

$config = require dirname(__DIR__) . '/config/tournaments.php';
$main = require dirname(__DIR__) . '/config/database.php';
$adminUser = getenv('TOURNAMENTS_SETUP_ADMIN_USER') ?: 'root';
$adminPass = getenv('TOURNAMENTS_SETUP_ADMIN_PASSWORD') ?: '';
$testDb = getenv('TOURNAMENTS_TEST_DB_DATABASE') ?: $config['database'] . '_test';

foreach ([$config['database'], $testDb, $config['username']] as $name) {
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
        fwrite(STDERR, "Neplatný název: {$name}\n");
        exit(1);
    }
}
if ($config['database'] === $main['database'] || $testDb === $main['database']) {
    fwrite(STDERR, "DB Tournament Hub se nesmí jmenovat stejně jako hlavní DB.\n");
    exit(1);
}
if ($config['password'] === '') {
    fwrite(STDERR, "Nastav TOURNAMENTS_DB_PASSWORD (v .env) před založením uživatele.\n");
    exit(1);
}

$pdo = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $config['host'], $config['port']), $adminUser, $adminPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$user = $config['username'];
$host = in_array($config['host'], ['127.0.0.1', 'localhost'], true) ? 'localhost' : '%';
$hosts = $host === 'localhost' ? ['localhost', '127.0.0.1'] : ['%'];

foreach ([$config['database'], $testDb] as $database) {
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
    foreach ([$config['database'], $testDb] as $database) {
        // Jen DB Tournament Hub. Na hlavní DB dartiqo uživatel žádná práva nemá.
        $pdo->exec("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, CREATE TEMPORARY TABLES, LOCK TABLES ON `{$database}`.* TO '{$user}'@'{$h}'");
    }
}
$pdo->exec('FLUSH PRIVILEGES');
fwrite(STDOUT, "Hotovo. Dál: php scripts/tournaments-migrate.php\n");
