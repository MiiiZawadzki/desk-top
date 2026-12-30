<?php

declare(strict_types=1);

namespace App\Store;

use App\Domain\User;

interface UserRepository
{
    public function findByEmail(string $email): ?User;

    public function find(string $id): ?User;

    public function add(User $user): User;

    public function updatePassword(string $id, string $passwordHash): void;

    public function count(): int;
}
