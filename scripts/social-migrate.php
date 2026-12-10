<?php

declare(strict_types=1);

use App\Career\Support\CareerMigrator;
use App\Core\Application;

/** Migrace DB Dartiqo Social: php scripts/social-migrate.php */
require dirname(__DIR__) . '/bootstrap.php';

$app = Application::create();
$migrator = new CareerMigrator(
    social_db(),
    (string) $app->config('social')['database'],
    (string) $app->config('database')['database'],
    dirname(__DIR__) . '/database/social/migrations',
    'social_schema_migrations'
);
try {
    $ran = $migrator->migrate(static fn (string $line) => fwrite(STDOUT, $line . "\n"));
    fwrite(STDOUT, $ran === [] ? "DB Social je aktuální.\n" : 'Aplikováno: ' . count($ran) . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'Chyba migrace: ' . $e->getMessage() . "\n");
    exit(1);
}
