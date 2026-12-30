<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class CategoryPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->hasRole(UserRole::Admin);
    }
}
