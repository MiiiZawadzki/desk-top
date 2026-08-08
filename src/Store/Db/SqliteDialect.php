<?php

declare(strict_types=1);

namespace App\Store\Db;

final class SqliteDialect implements Dialect
{
    /**
     * @return string
     */
    public function name(): string
    {
        return 'sqlite';
    }

    /**
     * @return string
     */
    public function autoIncrementPrimaryKey(): string
    {
        return 'INTEGER PRIMARY KEY AUTOINCREMENT';
    }
}
