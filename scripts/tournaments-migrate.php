<?php

declare(strict_types=1);

use App\Career\Support\CareerMigrator;
use App\Core\Application;

/** Migrace DB Tournament Hub: php scripts/tournaments-migrate.php */
require dirname(__DIR__) . '/bootstrap.php';

$app = Application::create();
$migrator = new CareerMigrator(
    tournaments_db(),
    (string) $app->config('tournaments')['database'],
    (string) $app->config('database')['database'],
    dirname(__DIR__) . '/database/tournaments/migrations',
    'tournament_schema_migrations'
);
try {
    $ran = $migrator->migrate(static fn (string $line) => fwrite(STDOUT, $line . "\n"));
    fwrite(STDOUT, $ran === [] ? "DB Tournament Hub je aktuální.\n" : 'Aplikováno: ' . count($ran) . "\n");
    (new App\Tournaments\Radar\SourceCatalog(tournaments_db()))->seed();
    fwrite(STDOUT, "Výchozí zdroje a dotazy: ok\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'Chyba migrace: ' . $e->getMessage() . "\n");
    exit(1);
}
