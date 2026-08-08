<?php

declare(strict_types=1);

namespace Tests\Store;

use App\Domain\User;
use App\Store\SqliteUserRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemoryDatabase;

final class SqliteUserRepositoryTest extends TestCase
{
    private function make(): SqliteUserRepository
    {
        return new SqliteUserRepository(InMemoryDatabase::migrated());
    }

    public function test_new_repository_has_no_users(): void
    {
        self::assertSame(0, $this->make()->count());
    }

    public function test_add_persists_user_and_assigns_id(): void
    {
        $repo = $this->make();
        $saved = $repo->add(new User(null, 'a@b.com', 'hash'));

        self::assertNotNull($saved->id);
        self::assertSame(1, $repo->count());
    }

    public function test_find_by_email_round_trips(): void
    {
        $repo = $this->make();
        $repo->add(new User(null, 'a@b.com', 'secret-hash'));

        $found = $repo->findByEmail('a@b.com');
        self::assertSame('a@b.com', $found?->email);
        self::assertSame('secret-hash', $found?->passwordHash);
    }

    public function test_find_by_missing_email_returns_null(): void
    {
        self::assertNull($this->make()->findByEmail('nobody@example.com'));
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $repo = $this->make();
        $repo->add(new User(null, 'dup@b.com', 'h1'));

        $this->expectException(\PDOException::class);
        $repo->add(new User(null, 'dup@b.com', 'h2'));
    }
}
