<?php

namespace App\Repositories;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

class UserRepository
{
    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        return User::query()
            ->with('roles')
            ->when($search !== null, function (Builder $query) use ($search): void {
                // Match "%" and "_" literally. MariaDB and SQLite have different default escapes.
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

                $query->where(fn (Builder $query) => $query
                    ->whereRaw("name like ? escape '!'", [$pattern])
                    ->orWhereRaw("email like ? escape '!'", [$pattern]));
            })
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function findOrFail(string $id): User
    {
        return User::findOrFail($id);
    }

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

    /**
     * Returns false when the user already had the role.
     */
    public function assignRole(User $user, UserRole $role): bool
    {
        $record = Role::where('name', $role->value)->first() ?? $this->missingRole($role);

        return $user->roles()->syncWithoutDetaching($record)['attached'] !== [];
    }

    /**
     * Returns false when the user did not have the role.
     */
    public function removeRole(User $user, Role $role): bool
    {
        return $user->roles()->detach($role) > 0;
    }

    public function countWithRole(UserRole $role): int
    {
        $record = Role::where('name', $role->value)->first() ?? $this->missingRole($role);

        return $record->users()->count();
    }

    /**
     * Holds the role's row until the current transaction ends.
     */
    public function lockRole(UserRole $role): Role
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('A role can only be locked inside a transaction.');
        }

        return Role::where('name', $role->value)->lockForUpdate()->first() ?? $this->missingRole($role);
    }

    /**
     * Reads the latest committed rows, even if the transaction started earlier.
     *
     * @return list<int>
     */
    public function idsWithRole(Role $role): array
    {
        return DB::table('role_user')
            ->where('role_id', $role->id)
            ->lockForUpdate()
            ->pluck('user_id')
            ->all();
    }

    private function missingRole(UserRole $role): never
    {
        throw new LogicException("Role [{$role->value}] is missing. Run RoleSeeder.");
    }
}
