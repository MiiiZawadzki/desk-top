<?php

declare(strict_types=1);

use App\Store\Db\Connection;
use App\Store\Migration\Migration;

return new class implements Migration {
    public function version(): string
    {
        return '20260726195037_initial';
    }

    public function up(Connection $conn): void
    {
        $pk = $conn->dialect()->autoIncrementPrimaryKey();

        $conn->exec(
            "CREATE TABLE IF NOT EXISTS instances (
                id      {$pk},
                type    TEXT    NOT NULL,
                title   TEXT    NOT NULL DEFAULT \"\",
                enabled INTEGER NOT NULL DEFAULT 1,
                x INTEGER NOT NULL DEFAULT 1,
                y INTEGER NOT NULL DEFAULT 1,
                w INTEGER NOT NULL DEFAULT 3,
                h INTEGER NOT NULL DEFAULT 2,
                config  TEXT    NOT NULL DEFAULT \"{}\"
            )"
        );

        $conn->exec(
            "CREATE TABLE IF NOT EXISTS users (
                id            {$pk},
                email         TEXT    NOT NULL UNIQUE,
                password_hash TEXT    NOT NULL,
                created_at    TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
    }
};
