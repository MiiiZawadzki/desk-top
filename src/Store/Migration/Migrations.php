<?php

declare(strict_types=1);

namespace App\Store\Migration;

/**
 * Discovers the migrations the app ships with.
 *
 * Each migration is a file in Migrations/ named "<timestamp>_<name>.php" that
 * returns an anonymous {@see Migration}. The timestamp is UTC YYYYMMDDHHMMSS,
 * so a plain filename sort is chronological order.
 */
final class Migrations
{
    /** @return Migration[] */
    public static function all(): array
    {
        $files = glob(__DIR__ . '/Migrations/*.php') ?: [];
        sort($files, SORT_STRING); // timestamp-prefixed filenames => chronological

        $migrations = [];
        foreach ($files as $file) {
            $migration = require $file;
            if (!$migration instanceof Migration) {
                throw new \LogicException(
                    "migration file did not return a Migration: {$file}"
                );
            }
            $migrations[] = $migration;
        }

        return $migrations;
    }
}
