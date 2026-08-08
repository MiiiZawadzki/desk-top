#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Applies pending database migrations, then exits.
 *
 * It is safe to run repeatedly: already-applied migrations are skipped.
 *
 * Exit codes: 0 = up to date / applied successfully, 1 = failure.
 */

require __DIR__ . '/../autoload.php';

use App\Store\Db\ConnectionFactory;
use App\Store\Migration\Migrations;
use App\Store\Migration\Migrator;

$dataDir = dirname(__DIR__) . '/data';
if (!is_dir($dataDir) && !@mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
    fwrite(STDERR, "migrate: cannot create data dir {$dataDir}\n");
    exit(1);
}

try {
    $conn = ConnectionFactory::fromEnv($dataDir);
    $applied = (new Migrator($conn, Migrations::all()))->migrate();
} catch (\Throwable $e) {
    fwrite(STDERR, 'migrate: failed — ' . $e->getMessage() . "\n");
    exit(1);
}

if ($applied === []) {
    echo "migrate: already up to date\n";
} else {
    echo 'migrate: applied ' . count($applied) . " migration(s):\n";
    foreach ($applied as $version) {
        echo "  - {$version}\n";
    }
}

exit(0);
