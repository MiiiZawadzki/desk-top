<?php

declare(strict_types=1);

namespace App\Store\Migration;

use App\Store\Db\Connection;

/**
 * One forward-only schema change. Migrations are applied in ascending
 * version order exactly once each, tracked in the schema_migrations table.
 */
interface Migration
{
    /**
     * Stable, sortable identifier, e.g. "20260726195037_initial".
     *
     * @return string
     */
    public function version(): string;

    /**
     * @param  Connection  $conn
     * @return void
     */
    public function up(Connection $conn): void;
}
