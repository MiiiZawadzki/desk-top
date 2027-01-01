#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Creates a user or changes a password.
 *
 *   php bin/user.php add you@example.com
 *   php bin/user.php password you@example.com
 *
 * The password is asked for, or read from standard input when piped.
 *
 * Exit codes: 0 = done, 1 = failure.
 */

require __DIR__ . '/../autoload.php';

use App\Auth\AuthService;
use App\Store\Db\ConnectionFactory;
use App\Store\Migration\Migrations;
use App\Store\Migration\Migrator;
use App\Store\SqliteUserRepository;
use App\UserService;
use App\Widget\WidgetRegistry;

function readPassword(): string
{
    if (!stream_isatty(STDIN)) {
        return rtrim((string)fgets(STDIN), "\r\n");
    }

    $ask = static function (string $label): string {
        echo $label;
        shell_exec('stty -echo');
        try {
            return rtrim((string)fgets(STDIN), "\r\n");
        } finally {
            shell_exec('stty echo');
            echo "\n";
        }
    };

    $password = $ask('Password: ');
    if ($ask('Repeat password: ') !== $password) {
        throw new RuntimeException('passwords do not match');
    }

    return $password;
}

$command = $argv[1] ?? '';
$email = trim($argv[2] ?? '');
if (!in_array($command, ['add', 'password'], true) || $email === '') {
    fwrite(STDERR, "Usage: php bin/user.php add|password <email>\n");
    exit(1);
}

try {
    $conn = ConnectionFactory::fromEnv(dirname(__DIR__) . '/data');
    (new Migrator($conn, Migrations::all()))->migrate();

    $registry = new WidgetRegistry();
    $registry->discover(dirname(__DIR__) . '/widgets');

    $users = new SqliteUserRepository($conn);
    $service = new UserService($conn, $users, new AuthService($users), $registry);

    if ($command === 'add') {
        $service->create($email, readPassword());
        echo "User {$email} created.\n";
    } else {
        $service->changePassword($email, readPassword());
        echo "Password changed for {$email}.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Failed: ' . $e->getMessage() . "\n");
    exit(1);
}
