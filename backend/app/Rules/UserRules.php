<?php

namespace App\Rules;

use Illuminate\Validation\Rules\Password;

/**
 * Rules for account details, shared by registration and the admin command.
 */
final class UserRules
{
    /**
     * @return list<mixed>
     */
    public static function name(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Does not check that the email is free.
     *
     * @return list<mixed>
     */
    public static function email(): array
    {
        return ['required', 'string', 'email', 'max:255'];
    }

    /**
     * @return list<mixed>
     */
    public static function password(int $minLength = 8): array
    {
        return ['required', 'string', 'confirmed', Password::min($minLength), new BcryptPassword];
    }
}
