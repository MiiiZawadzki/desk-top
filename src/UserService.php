<?php

declare(strict_types=1);

namespace App;

use App\Auth\AuthService;
use App\Domain\User;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Store\Db\Connection;
use App\Store\SqliteRepository;
use App\Store\UserRepository;
use App\Widget\WidgetRegistry;

final readonly class UserService
{
    public const int PASSWORD_MIN = 8;

    public function __construct(
        private Connection $db,
        private UserRepository $users,
        private AuthService $auth,
        private WidgetRegistry $registry,
    ) {
    }

    /** Creates a user together with their starter board. */
    public function create(string $email, string $password): User
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('invalid email address');
        }
        if ($this->users->findByEmail($email) !== null) {
            throw new ValidationException('this email is already in use');
        }

        $user = $this->users->add(new User(null, $email, $this->hash($password)));
        (new Seeder(new SqliteRepository($this->db, (int)$user->id), $this->registry))->seed();

        return $user;
    }

    /** Sets a new password. Sessions opened with the old one stop working. */
    public function changePassword(string $email, string $password): void
    {
        $user = $this->users->findByEmail($email);
        if ($user === null) {
            throw new NotFoundException('no user with this email');
        }

        $this->users->updatePassword((string)$user->id, $this->hash($password));
    }

    private function hash(string $password): string
    {
        if (mb_strlen($password) < self::PASSWORD_MIN) {
            throw new ValidationException('password must have at least ' . self::PASSWORD_MIN . ' characters');
        }

        return $this->auth->hash($password);
    }
}
