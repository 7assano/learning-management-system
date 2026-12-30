<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\AdminExistsException;
use App\Models\User;
use App\Repositories\UserRepository;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The only place that changes roles of existing users or creates admins. Every
 * change locks the role's row first, so changes to the same role happen one
 * after another.
 */
class UserRoleService
{
    public function __construct(private readonly UserRepository $users) {}

    public function assign(User $admin, User $user, UserRole $role): void
    {
        $changed = DB::transaction(function () use ($user, $role): bool {
            $this->users->lockRole($role);

            return $this->users->assignRole($user, $role);
        });

        if ($changed) {
            $this->log('assign', $admin, $user, $role);
        }
    }

    /**
     * @throws ConflictHttpException when the user is the last admin
     */
    public function remove(User $admin, User $user, UserRole $role): void
    {
        $changed = DB::transaction(function () use ($user, $role): bool {
            $record = $this->users->lockRole($role);

            // Read the admins only now: another request may have removed one
            // while this one was waiting for the lock.
            if ($role === UserRole::Admin && $this->users->idsWithRole($record) === [$user->id]) {
                throw new ConflictHttpException('The last admin cannot be removed.');
            }

            return $this->users->removeRole($user, $record);
        });

        if ($changed) {
            $this->log('remove', $admin, $user, $role);
        }
    }

    /**
     * Create an admin account from the console.
     *
     * @throws AdminExistsException when there is an admin and $force is false
     */
    public function createAdminFromConsole(string $name, string $email, string $password, bool $force = false): User
    {
        return $this->grantAdminFromConsole(fn (): User => $this->users->create($name, $email, $password), $force);
    }

    /**
     * Make an existing user an admin from the console. Nothing else about the account changes.
     *
     * @throws AdminExistsException when there is an admin and $force is false
     */
    public function promoteToAdminFromConsole(User $user, bool $force = false): User
    {
        return $this->grantAdminFromConsole(fn (): User => $user, $force);
    }

    /**
     * @param  Closure(): User  $user
     */
    private function grantAdminFromConsole(Closure $user, bool $force): User
    {
        [$user, $changed] = DB::transaction(function () use ($user, $force): array {
            $record = $this->users->lockRole(UserRole::Admin);

            if (! $force && $this->users->idsWithRole($record) !== []) {
                throw new AdminExistsException;
            }

            $user = $user();

            return [$user, $this->users->assignRole($user, UserRole::Admin)];
        });

        if ($changed) {
            $this->log('assign', null, $user, UserRole::Admin, ['source' => 'console']);
        }

        return $user;
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function log(string $action, ?User $admin, User $user, UserRole $role, array $extra = []): void
    {
        Log::info('User role changed.', [
            'action' => $action,
            'admin_id' => $admin?->id,
            'user_id' => $user->id,
            'role' => $role->value,
            ...$extra,
        ]);
    }
}
