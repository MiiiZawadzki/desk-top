<?php

declare(strict_types=1);

namespace App\Auth;

use App\Domain\User;
use App\Store\UserRepository;

final readonly class AuthService
{
    public function __construct(private UserRepository $users)
    {
    }

    /**
     * @param  string  $email
     * @param  string  $password
     * @return User|null
     */
    public function attempt(string $email, string $password): ?User
    {
        $user = $this->users->findByEmail($email);

        if ($user === null) {
            // Do the same amount of work as for a real user, so the response
            // time doesn't reveal which emails exist.
            $this->hash('unused');
            return null;
        }

        return password_verify($password, $user->passwordHash) ? $user : null;
    }

    /**
     * A value kept in the session. It changes with the password, which signs out
     * sessions opened before the change.
     */
    public static function sessionStamp(User $user): string
    {
        return hash('sha256', $user->passwordHash);
    }

    /**
     * Finds the signed-in user, or null when the session is no longer valid.
     *
     * @param  array<string, mixed>  $session
     */
    public function fromSession(array $session): ?User
    {
        $user = isset($session['user_id']) ? $this->users->find((string)$session['user_id']) : null;
        if ($user === null || !hash_equals(self::sessionStamp($user), (string)($session['user_stamp'] ?? ''))) {
            return null;
        }

        return $user;
    }

    /**
     * @param  string  $password
     * @return string
     */
    public function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}
