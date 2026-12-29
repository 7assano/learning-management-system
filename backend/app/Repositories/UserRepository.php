<?php

namespace App\Repositories;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use LogicException;

class UserRepository
{
    public function findByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    public function create(string $name, string $email, string $password): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
    }

    public function assignRole(User $user, UserRole $role): void
    {
        $record = Role::where('name', $role->value)->first()
            ?? throw new LogicException("Role [{$role->value}] is missing. Run RoleSeeder.");

        $user->roles()->syncWithoutDetaching($record);
    }
}
