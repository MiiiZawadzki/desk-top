<?php

declare(strict_types=1);

namespace Tests;

use App\Auth\AuthService;
use App\Exception\HttpError;
use App\Store\Db\Connection;
use App\Store\SqliteRepository;
use App\Store\SqliteUserRepository;
use App\UserService;
use App\Widget\WidgetRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemoryDatabase;

final class UserServiceTest extends TestCase
{
    private Connection $db;
    private AuthService $auth;
    private UserService $service;

    protected function setUp(): void
    {
        $this->db = InMemoryDatabase::migrated();
        $users = new SqliteUserRepository($this->db);
        $this->auth = new AuthService($users);
        $registry = new WidgetRegistry();
        $registry->discover(dirname(__DIR__) . '/widgets');
        $this->service = new UserService($this->db, $users, $this->auth, $registry);
    }

    public function test_create_adds_a_user_with_a_starter_board(): void
    {
        $user = $this->service->create('a@example.com', 'long-enough');

        self::assertSame($user->id, $this->auth->attempt('a@example.com', 'long-enough')?->id);

        $board = (new SqliteRepository($this->db, (int)$user->id))->all();
        self::assertSame(['clock', 'todolist', 'weather'], array_column($board, 'type'));
        self::assertSame([1, 1, 1], array_map(static fn ($i) => $i->layout->y, $board));
    }

    /** @return array<string, array{string, string}> */
    public static function invalidUsers(): array
    {
        return [
            'bad email'      => ['not-an-email', 'long-enough'],
            'short password' => ['b@example.com', 'short'],
            'email in use'   => ['taken@example.com', 'long-enough'],
        ];
    }

    #[DataProvider('invalidUsers')]
    public function test_create_rejects_bad_input(string $email, string $password): void
    {
        $this->service->create('taken@example.com', 'long-enough');

        $this->expectException(HttpError::class);
        $this->service->create($email, $password);
    }

    public function test_changing_the_password_ends_old_sessions(): void
    {
        $user = $this->service->create('a@example.com', 'old-password');
        $session = ['user_id' => $user->id, 'user_stamp' => AuthService::sessionStamp($user)];
        self::assertSame($user->id, $this->auth->fromSession($session)?->id);

        $this->service->changePassword('a@example.com', 'new-password');

        self::assertNull($this->auth->fromSession($session));
        self::assertNull($this->auth->attempt('a@example.com', 'old-password'));
        self::assertNotNull($this->auth->attempt('a@example.com', 'new-password'));
    }

    public function test_changing_the_password_of_an_unknown_user_fails(): void
    {
        $this->expectException(HttpError::class);
        $this->service->changePassword('nobody@example.com', 'long-enough');
    }
}
