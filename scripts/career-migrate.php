<?php

declare(strict_types=1);

use App\Career\Support\CareerMigrator;
use App\Core\Application;

/** Migrace kariérní DB: php scripts/career-migrate.php */
require dirname(__DIR__) . '/bootstrap.php';

$app = Application::create();
$migrator = new CareerMigrator(
    career_db(),
    (string) $app->config('career')['database'],
    (string) $app->config('database')['database'],
    dirname(__DIR__) . '/database/career/migrations'
);
try {
    $ran = $migrator->migrate(static fn (string $line) => fwrite(STDOUT, $line . "\n"));
    fwrite(STDOUT, $ran === [] ? "Kariérní DB je aktuální.\n" : 'Aplikováno: ' . count($ran) . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'Chyba migrace: ' . $e->getMessage() . "\n");
    exit(1);
}
