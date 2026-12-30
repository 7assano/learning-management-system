<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\UserRoleService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Takes plain route values instead of bound models, so permission is checked
 * before anything is looked up. Others always get 403, never 404, and cannot
 * find out which accounts exist.
 */
class UserRoleController extends Controller
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly UserRoleService $roles,
    ) {}

    public function update(Request $request, string $user, string $role): Response
    {
        [$target, $role] = $this->resolve($user, $role);

        $this->roles->assign($request->user(), $target, $role);

        return response()->noContent();
    }

    public function destroy(Request $request, string $user, string $role): Response
    {
        [$target, $role] = $this->resolve($user, $role);

        $this->roles->remove($request->user(), $target, $role);

        return response()->noContent();
    }

    /**
     * @return array{User, UserRole}
     */
    private function resolve(string $user, string $role): array
    {
        Gate::authorize('manageRoles', User::class);

        return [
            $this->users->findOrFail($user),
            UserRole::tryFrom($role) ?? abort(404),
        ];
    }
}
