<?php

declare(strict_types=1);

namespace App\Store\Db;

/** The SQL that differs between drivers; add a driver by implementing this. */
interface Dialect
{
    /**
     * Column definition for an auto-incrementing integer primary key.
     *
     * @return string
     */
    public function autoIncrementPrimaryKey(): string;
}
