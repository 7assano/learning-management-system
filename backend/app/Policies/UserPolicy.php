<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(UserRole::Admin);
    }

    public function manageRoles(User $actor): bool
    {
        return $actor->hasRole(UserRole::Admin);
    }
}
