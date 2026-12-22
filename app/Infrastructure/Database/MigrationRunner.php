<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Database;

use PDO;
use RuntimeException;

final class MigrationRunner
{
    private ?string $collation = null;

    public function __construct(private PDO $database, private string $migrationDirectory)
    {
    }

    public function ensureLedger(): void
    {
        $this->database->exec($this->sqlForServer(<<<'SQL'
CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(64) NOT NULL PRIMARY KEY,
    checksum CHAR(64) NOT NULL,
    description VARCHAR(255) NOT NULL,
    batch INT UNSIGNED NOT NULL,
    applied_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL));
    }

    /** @return list<array{version: string, description: string}> */
    public function migrate(): array
    {
        $this->ensureLedger();
        $applied = $this->applied();
        $batch = $this->nextBatch();
        $completed = [];

        foreach ($this->files() as $version => $file) {
            $checksum = hash_file('sha256', $file);
            if ($checksum === false) {
                throw new RuntimeException(sprintf('Unable to checksum migration %s.', $file));
            }

            if (isset($applied[$version])) {
                if (!hash_equals($applied[$version], $checksum)) {
                    throw new RuntimeException(sprintf('Applied migration %s has been modified.', $version));
                }
                continue;
            }

            $migration = $this->load($file);

            // MySQL implicitly commits DDL. Each migration must therefore be
            // rehearsed and recoverable through its down SQL or a restore.
            foreach ($migration->up() as $sql) {
                $this->database->exec($this->sqlForServer($sql));
            }

            $statement = $this->database->prepare(
                'INSERT INTO schema_migrations (version, checksum, description, batch) VALUES (:version, :checksum, :description, :batch)'
            );
            $statement->execute([
                'version' => $version,
                'checksum' => $checksum,
                'description' => $migration->description(),
                'batch' => $batch,
            ]);

            $completed[] = ['version' => $version, 'description' => $migration->description()];
        }

        return $completed;
    }

    /** @return list<array{version: string, description: string, applied_at: string, checksum_valid: bool}> */
    public function status(): array
    {
        $this->ensureLedger();
        $statement = $this->database->query(
            'SELECT version, description, checksum, applied_at FROM schema_migrations ORDER BY version'
        );
        $rows = $statement->fetchAll();
        $files = $this->files();

        return array_map(static function (array $row) use ($files): array {
            $file = $files[$row['version']] ?? null;
            $actual = $file !== null ? hash_file('sha256', $file) : false;

            return [
                'version' => $row['version'],
                'description' => $row['description'],
                'applied_at' => $row['applied_at'],
                'checksum_valid' => is_string($actual) && hash_equals($row['checksum'], $actual),
            ];
        }, $rows);
    }

    /** Read-only inventory of local migration files and the target database ledger. */
    public function inventory(): array
    {
        $exists = $this->database->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=:name');
        $exists->execute(['name' => 'schema_migrations']);
        $ledgerExists = (int) $exists->fetchColumn() > 0;
        $rows = $ledgerExists ? $this->database->query('SELECT version,checksum,description,applied_at FROM schema_migrations ORDER BY version')->fetchAll() : [];
        $applied = [];
        foreach ($rows as $row) $applied[$row['version']] = $row;
        $inventory = [];
        foreach ($this->files() as $version => $file) {
            $migration = $this->load($file);
            $row = $applied[$version] ?? null;
            $checksum = hash_file('sha256', $file);
            if ($checksum === false) throw new RuntimeException('Unable to checksum migration ' . $version . '.');
            $inventory[] = ['version' => $version, 'state' => $row === null ? 'pending' : (hash_equals($row['checksum'], $checksum) ? 'applied' : 'invalid'), 'description' => $migration->description(), 'applied_at' => $row['applied_at'] ?? null];
            unset($applied[$version]);
        }
        foreach ($applied as $version => $row) $inventory[] = ['version' => $version, 'state' => 'missing', 'description' => $row['description'], 'applied_at' => $row['applied_at']];
        return ['ledger_exists' => $ledgerExists, 'migrations' => $inventory];
    }

    /** @return array<string, string> */
    private function applied(): array
    {
        $statement = $this->database->query('SELECT version, checksum FROM schema_migrations');
        $result = [];
        foreach ($statement->fetchAll() as $row) {
            $result[$row['version']] = $row['checksum'];
        }
        return $result;
    }

    private function nextBatch(): int
    {
        return (int) $this->database->query('SELECT COALESCE(MAX(batch), 0) + 1 FROM schema_migrations')->fetchColumn();
    }

    /** @return array<string, string> */
    private function files(): array
    {
        $files = glob(rtrim($this->migrationDirectory, '/') . '/*.php') ?: [];
        sort($files, SORT_STRING);
        $result = [];

        foreach ($files as $file) {
            $version = pathinfo($file, PATHINFO_FILENAME);
            if (!preg_match('/^[0-9]{12,20}_[a-z0-9_]+$/', $version)) {
                throw new RuntimeException(sprintf('Invalid migration filename %s.', basename($file)));
            }
            $result[$version] = $file;
        }

        return $result;
    }

    private function load(string $file): Migration
    {
        $migration = require $file;
        if (!$migration instanceof Migration) {
            throw new RuntimeException(sprintf('Migration %s must return a Migration instance.', $file));
        }
        return $migration;
    }

    private function sqlForServer(string $sql): string
    {
        return str_replace('utf8mb4_0900_ai_ci', $this->supportedCollation(), $sql);
    }

    private function supportedCollation(): string
    {
        if ($this->collation !== null) {
            return $this->collation;
        }

        $statement = $this->database->query("SHOW COLLATION LIKE 'utf8mb4_0900_ai_ci'");
        $this->collation = $statement->fetch() !== false
            ? 'utf8mb4_0900_ai_ci'
            : 'utf8mb4_unicode_ci';

        return $this->collation;
    }
}
