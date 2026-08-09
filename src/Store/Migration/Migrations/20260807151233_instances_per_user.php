<?php

declare(strict_types=1);

use App\Store\Db\Connection;
use App\Store\Migration\Migration;

return new class implements Migration {
    public function version(): string
    {
        return '20260807151233_instances_per_user';
    }

    public function up(Connection $conn): void
    {
        $pk = $conn->dialect()->autoIncrementPrimaryKey();

        $hasUsers = (int)$conn->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
        $hasInstances = (int)$conn->query('SELECT COUNT(*) FROM instances')->fetchColumn() > 0;

        if ($hasInstances && !$hasUsers) {
            throw new \RuntimeException(
                'Refusing to migrate: instances exist but there are no users to own them. '
                . 'Create a user first (set ADMIN_EMAIL and ADMIN_PASSWORD) and re-run.'
            );
        }

        // SQLite can't add a NOT NULL foreign-key column in place, so rebuild
        // the table. Existing rows are assigned to the first user (the admin).
        $oldSeq = $conn->query("SELECT seq FROM sqlite_sequence WHERE name = 'instances'")->fetchColumn();

        $conn->exec(
            "CREATE TABLE instances_new (
                id      {$pk},
                user_id INTEGER NOT NULL REFERENCES users(id),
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

        // Users are guaranteed to exist here whenever instances do (see guard),
        // so MIN(id) is never NULL for a copied row.
        $conn->exec(
            'INSERT INTO instances_new (id, user_id, type, title, enabled, x, y, w, h, config)
                SELECT id, (SELECT MIN(id) FROM users), type, title, enabled, x, y, w, h, config
                FROM instances'
        );

        $conn->exec('DROP TABLE instances');
        $conn->exec('ALTER TABLE instances_new RENAME TO instances');
        $conn->exec('CREATE INDEX idx_instances_user_id ON instances (user_id)');

        // Preserve the AUTOINCREMENT high-water mark so ids of deleted rows are
        // never reused; the rebuild otherwise resets it to MAX(copied id).
        // sqlite_sequence has no unique key on name, so replace the row
        // explicitly rather than relying on INSERT OR REPLACE.
        if ($oldSeq !== false) {
            $conn->exec("DELETE FROM sqlite_sequence WHERE name = 'instances'");
            $stmt = $conn->prepare('INSERT INTO sqlite_sequence (name, seq) VALUES (?, ?)');
            $stmt->execute(['instances', (int)$oldSeq]);
        }
    }
};
