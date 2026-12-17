<?php

declare(strict_types=1);

use App\Career\Support\CareerMigrator;
use App\Core\Application;

/** Migrace DB DARTIQO FANTASY: php scripts/fantasy-migrate.php */
require dirname(__DIR__) . '/bootstrap.php';

$app = Application::create();
$migrator = new CareerMigrator(
    fantasy_db(),
    (string) $app->config('fantasy')['database'],
    (string) $app->config('database')['database'],
    dirname(__DIR__) . '/database/fantasy/migrations',
    'fantasy_schema_migrations'
);
try {
    $ran = $migrator->migrate(static fn (string $line) => fwrite(STDOUT, $line . "\n"));
    fwrite(STDOUT, $ran === [] ? "DB DARTIQO FANTASY je aktuální.\n" : 'Aplikováno: ' . count($ran) . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'Chyba migrace: ' . $e->getMessage() . "\n");
    exit(1);
}
