<?php

declare(strict_types=1);

namespace App\Career\Support;

use App\Core\Database;
use RuntimeException;

/**
 * Migrace výhradně kariérní DB. Před během ověří, že připojení opravdu míří do kariérní DB
 * a ne do hlavní dartiqo (ADR-3). Změněná už aplikovaná migrace je chyba.
 */
final class CareerMigrator
{
    public function __construct(
        private readonly Database $db,
        private readonly string $expectedDatabase,
        private readonly string $mainDatabase,
        private readonly string $directory,
        // Dartiqo Social používá stejný migrátor se svou tabulkou migrací.
        private readonly string $table = 'career_schema_migrations',
    ) {
    }

    public function assertSafeTarget(): void
    {
        $current = (string) $this->db->pdo()->query('SELECT DATABASE()')->fetchColumn();
        if ($current === '' || $current !== $this->expectedDatabase) {
            throw new RuntimeException("Migrace odmítnuta: připojení míří do '{$current}', očekávána '{$this->expectedDatabase}'.");
        }
        if ($current === $this->mainDatabase) {
            throw new RuntimeException('Migrace odmítnuta: cílová DB nesmí být hlavní DB Dartiqo.');
        }
    }

    /** @return list<string> názvy nově aplikovaných migrací */
    public function migrate(?callable $log = null): array
    {
        $this->assertSafeTarget();
        $this->db->pdo()->exec(
            'CREATE TABLE IF NOT EXISTS ' . $this->table . ' (
                name VARCHAR(190) NOT NULL,
                checksum CHAR(64) NOT NULL,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $applied = [];
        foreach ($this->db->fetchAll('SELECT name, checksum FROM ' . $this->table) as $row) {
            $applied[$row['name']] = $row['checksum'];
        }
        $ran = [];
        foreach ($this->files() as $name => $path) {
            $sql = (string) file_get_contents($path);
            $checksum = hash('sha256', $sql);
            if (isset($applied[$name])) {
                if (!hash_equals($applied[$name], $checksum)) {
                    throw new RuntimeException("Migrace {$name} se po aplikaci změnila. Vytvoř novou migraci místo úpravy staré.");
                }
                continue;
            }
            $log && $log("→ {$name}");
            // DDL v MariaDB dělá implicitní commit; proto po příkazech a záznam až na konci.
            foreach (self::statements($sql) as $statement) {
                $this->db->pdo()->exec($statement);
            }
            $this->db->query('INSERT INTO ' . $this->table . ' (name, checksum) VALUES (?, ?)', [$name, $checksum]);
            $ran[] = $name;
        }

        return $ran;
    }

    /** @return array<string, string> */
    private function files(): array
    {
        $files = glob(rtrim($this->directory, '/') . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        $out = [];
        foreach ($files as $file) {
            $out[basename($file, '.sql')] = $file;
        }

        return $out;
    }

    /** @return list<string> */
    public static function statements(string $sql): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $sql) ?: [] as $line) {
            if (preg_match('/^\s*--/', $line)) {
                continue;
            }
            $lines[] = $line;
        }
        $parts = preg_split('/;\s*(?:\R|$)/', implode("\n", $lines)) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => $s !== ''));
    }
}
