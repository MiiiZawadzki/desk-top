<?php

declare(strict_types=1);

namespace App\Store\Migration;

use App\Store\Db\Connection;
use Throwable;

/**
 * Applies pending migrations in order, once each. Each migration runs inside its own transaction, so a
 * failing migration leaves no half-applied schema.
 */
final class Migrator
{
    /** @param  iterable<Migration>  $migrations */
    public function __construct(
        private readonly Connection $conn,
        private readonly iterable $migrations,
    ) {
    }

    /**
     * Apply every pending migration in order. Returns the versions that were
     * applied by this call (empty when the database is already up-to-date).
     *
     * @return string[]
     * @throws Throwable
     */
    public function migrate(): array
    {
        $this->conn->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version    TEXT PRIMARY KEY,
                applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $applied = $this->appliedVersions();
        $ran = [];

        foreach ($this->migrations as $migration) {
            if (in_array($migration->version(), $applied, true)) {
                continue;
            }

            $this->conn->transaction(function (Connection $conn) use ($migration): void {
                $migration->up($conn);
                $stmt = $conn->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
                $stmt->execute([$migration->version()]);
            });

            $ran[] = $migration->version();
        }

        return $ran;
    }

    /** @return string[] */
    private function appliedVersions(): array
    {
        $rows = $this->conn->query('SELECT version FROM schema_migrations')
            ->fetchAll(\PDO::FETCH_COLUMN);

        return array_map('strval', $rows ?: []);
    }
}
