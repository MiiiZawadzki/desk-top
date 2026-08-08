<?php

declare(strict_types=1);

namespace App\Store\Db;

/** Opens the app's connection from DB_DSN, defaulting to the local SQLite file. */
final class ConnectionFactory
{
    /**
     * @param  string  $dataDir
     * @return Connection
     */
    public static function fromEnv(string $dataDir): Connection
    {
        $dsn = trim((string)($_SERVER['DB_DSN'] ?? getenv('DB_DSN') ?: ''));
        if ($dsn === '') {
            $dsn = 'sqlite:' . $dataDir . '/dashboard.sqlite';
        }

        return Connection::fromDsn($dsn);
    }
}
