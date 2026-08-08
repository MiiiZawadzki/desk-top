<?php

declare(strict_types=1);

namespace Tests\Store\Migration;

use App\Store\Db\Connection;
use App\Store\Migration\Migration;
use App\Store\Migration\Migrations;
use App\Store\Migration\Migrator;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase
{
    public function test_applies_shipped_migrations_and_creates_tables(): void
    {
        $conn = Connection::fromDsn('sqlite::memory:');
        (new Migrator($conn, Migrations::all()))->migrate();

        self::assertSame(['20260726195037_initial'], $this->appliedVersions($conn));
        self::assertSame(['instances', 'users'], $this->userTables($conn));
    }

    public function test_migrate_is_idempotent(): void
    {
        $conn = Connection::fromDsn('sqlite::memory:');
        $migrator = new Migrator($conn, Migrations::all());

        $migrator->migrate();
        $migrator->migrate();

        self::assertSame(['20260726195037_initial'], $this->appliedVersions($conn));
    }

    public function test_migrate_returns_versions_it_applied(): void
    {
        $conn = Connection::fromDsn('sqlite::memory:');
        $migrator = new Migrator($conn, Migrations::all());

        self::assertSame(['20260726195037_initial'], $migrator->migrate());
        // Second run is a no-op: nothing new applied.
        self::assertSame([], $migrator->migrate());
    }

    public function test_only_unapplied_migrations_run(): void
    {
        $conn = Connection::fromDsn('sqlite::memory:');

        $first = new class implements Migration {
            public bool $ran = false;
            public function version(): string { return '20260726195037_first'; }
            public function up(Connection $conn): void { $this->ran = true; }
        };
        $second = new class implements Migration {
            public bool $ran = false;
            public function version(): string { return '20260727081500_second'; }
            public function up(Connection $conn): void
            {
                $this->ran = true;
                $conn->exec('CREATE TABLE widgets (id INTEGER PRIMARY KEY)');
            }
        };

        (new Migrator($conn, [$first]))->migrate();
        self::assertTrue($first->ran);

        // Second run sees the first migration already applied and only runs the second.
        $first->ran = false;
        (new Migrator($conn, [$first, $second]))->migrate();

        self::assertFalse($first->ran, 'first migration must not run twice');
        self::assertTrue($second->ran, 'second migration must run once');
        self::assertSame(['20260726195037_first', '20260727081500_second'], $this->appliedVersions($conn));
    }

    public function test_adopts_a_preexisting_database_without_error(): void
    {
        $conn = Connection::fromDsn('sqlite::memory:');
        $conn->exec('CREATE TABLE instances (id INTEGER PRIMARY KEY AUTOINCREMENT, type TEXT NOT NULL)');
        $conn->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $conn->exec("INSERT INTO instances (type) VALUES ('clock')");

        (new Migrator($conn, Migrations::all()))->migrate();

        self::assertSame(['20260726195037_initial'], $this->appliedVersions($conn));
        self::assertSame(
            1,
            (int)$conn->query('SELECT COUNT(*) FROM instances')->fetchColumn(),
            'existing rows must survive adoption'
        );
    }

    /** @return string[] */
    private function appliedVersions(Connection $conn): array
    {
        return array_map(
            'strval',
            $conn->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    /** @return string[] */
    private function userTables(Connection $conn): array
    {
        return array_map(
            'strval',
            $conn->query(
                "SELECT name FROM sqlite_master WHERE type='table'
                 AND name NOT LIKE 'sqlite_%' AND name != 'schema_migrations'
                 ORDER BY name"
            )->fetchAll(\PDO::FETCH_COLUMN)
        );
    }
}
