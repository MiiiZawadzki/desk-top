<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Store\Db\Connection;
use App\Store\Migration\Migrations;
use App\Store\Migration\Migrator;

/**
 * Builds a fully-migrated in-memory SQLite connection for tests. The database
 * lives only for the lifetime of the returned Connection.
 */
final class InMemoryDatabase
{
    /**
     * @return Connection
     */
    public static function migrated(): Connection
    {
        $conn = Connection::fromDsn('sqlite::memory:');
        (new Migrator($conn, Migrations::all()))->migrate();

        return $conn;
    }
}
