<?php

declare(strict_types=1);

use App\Career\Import\PdcDataImporter;
use App\Core\Application;

/**
 * Import referenčních dat PDC (formát dartiqo.pdc/1, viz CAREER_ROADMAP.md).
 *   php scripts/career-import.php soubor.json [další.json …] [--dry-run]
 * Opakovaný import stejného souboru se přeskočí; rozehrané kariéry se nemění.
 */
require dirname(__DIR__) . '/bootstrap.php';

$args = array_slice($argv, 1);
$dryRun = in_array('--dry-run', $args, true);
$files = array_values(array_filter($args, static fn (string $a): bool => !str_starts_with($a, '--')));
if ($files === []) {
    fwrite(STDERR, "Použití: php scripts/career-import.php soubor.json [--dry-run]\n");
    exit(1);
}
Application::create();
$importer = new PdcDataImporter(career_db());
$failed = false;
foreach ($files as $file) {
    $result = $importer->importFile($file, $dryRun);
    fwrite(STDOUT, sprintf("%s: %s (dávka %s)\n", $file, $result['status'], $result['batch_id'] ?? '–'));
    foreach ($result['counts'] as $section => $c) {
        fwrite(STDOUT, "  {$section}: " . json_encode($c) . "\n");
    }
    foreach ($result['errors'] as [$path, $message]) {
        fwrite(STDOUT, "  CHYBA {$path}: {$message}\n");
    }
    foreach ($result['warnings'] as [$path, $message]) {
        fwrite(STDOUT, "  varování {$path}: {$message}\n");
    }
    $failed = $failed || $result['status'] === 'failed';
}
exit($failed ? 1 : 0);
