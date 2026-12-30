<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Support\ValidationMessage;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    private const DECOY_HASH_KEY = 'auth.decoy_password_hash';

    public function __construct(private readonly UserRepository $users) {}

    /**
     * Create a student account and log it in.
     */
    public function register(string $name, string $email, string $password): User
    {
        try {
            $user = DB::transaction(function () use ($name, $email, $password): User {
                $user = $this->users->create($name, $email, $password);
                $this->users->assignRole($user, UserRole::Student);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Another request took the email after it was validated.
            throw ValidationException::withMessages([
                'email' => ValidationMessage::for('unique', 'email'),
            ]);
        }

        $this->startSession($user);

        return $user;
    }

    /**
     * @throws ApiException when the email or password is wrong
     */
    public function login(string $email, string $password): User
    {
        $user = $this->users->findByEmail($email);

        // Always check a hash, so response time does not reveal which emails exist.
        $matches = Hash::check($password, $user?->password ?? $this->decoyHash());

        if ($user === null || ! $matches) {
            throw ApiException::invalidCredentials();
        }

        $this->startSession($user);

        return $user;
    }

    public function logout(Session $session): void
    {
        Auth::guard('web')->logout();

        $session->invalidate();
        $session->regenerateToken();
    }

    /**
     * Laravel also replaces the session ID and CSRF token here.
     */
    private function startSession(User $user): void
    {
        Auth::guard('web')->login($user);
    }

    /**
     * A hash of an unknown password, made with the current algorithm and cost.
     */
    private function decoyHash(): string
    {
        $hash = Cache::get(self::DECOY_HASH_KEY);

        if ($hash === null || Hash::needsRehash($hash)) {
            $hash = Hash::make(Str::random(40));
            Cache::forever(self::DECOY_HASH_KEY, $hash);
        }

        return $hash;
    }
}
