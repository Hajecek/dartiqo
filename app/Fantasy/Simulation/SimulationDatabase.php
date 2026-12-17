<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

use App\Career\Support\CareerMigrator;
use App\Core\Database;
use PDO;
use RuntimeException;

/** Oddělená DB pro simulace a zátěžové testy: před během se celá vyprázdní a znovu zmigruje. */
final class SimulationDatabase
{
    /** Bezpečnostní pojistka: maže se jen DB, jejíž jméno končí na _sim nebo _test. */
    public static function assertDisposable(Database $db): string
    {
        $name = (string) $db->pdo()->query('SELECT DATABASE()')->fetchColumn();
        if (!str_ends_with($name, '_sim') && !str_ends_with($name, '_test')) {
            throw new RuntimeException('DB ' . $name . ' není simulační (*_sim) ani testovací (*_test) – nic nemažu.');
        }

        return $name;
    }

    public static function reset(Database $db, string $root, string $mainDatabase): void
    {
        $name = self::assertDisposable($db);
        $pdo = $db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'')->fetchAll(PDO::FETCH_NUM) as $row) {
            $pdo->exec('DROP TABLE `' . $row[0] . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        (new CareerMigrator($db, $name, $mainDatabase, $root . '/database/fantasy/migrations', 'fantasy_schema_migrations'))->migrate();
    }
}
