<?php

declare(strict_types=1);

namespace App\Store;

use App\Domain\User;
use App\Store\Db\Connection;

final class SqliteUserRepository implements UserRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function findByEmail(string $email): ?User
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();

        return $row === false ? null : self::toUser($row);
    }

    public function find(string $id): ?User
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([(int)$id]);
        $row = $stmt->fetch();

        return $row === false ? null : self::toUser($row);
    }

    public function add(User $user): User
    {
        $stmt = $this->db->prepare('INSERT INTO users (email, password_hash) VALUES (?, ?)');
        $stmt->execute([$user->email, $user->passwordHash]);

        return new User((string)$this->db->lastInsertId(), $user->email, $user->passwordHash);
    }

    public function updatePassword(string $id, string $passwordHash): void
    {
        $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$passwordHash, (int)$id]);
    }

    public function count(): int
    {
        return (int)$this->db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    private static function toUser(array $r): User
    {
        return new User((string)$r['id'], (string)$r['email'], (string)$r['password_hash']);
    }
}
