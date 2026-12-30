<?php

namespace Tests\Feature\Users;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Services\UserRoleService;
use Illuminate\Support\Facades\Log;
use LogicException;
use Tests\Feature\Auth\AuthTestCase;

class UserRolesTest extends AuthTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['logging.default' => 'null']);
        $this->admin = $this->userWithRoles(UserRole::Admin);
    }

    public function test_an_admin_assigns_and_removes_a_role(): void
    {
        $user = $this->userWithRoles(UserRole::Student);
        $this->actAs($this->admin);

        $this->spa('PUT', $this->url($user, 'instructor'))->assertNoContent();
        $this->assertRoles(['instructor', 'student'], $user);

        $this->spa('DELETE', $this->url($user, 'student'))->assertNoContent();
        $this->assertRoles(['instructor'], $user);
    }

    public function test_repeating_a_change_does_nothing_and_logs_once(): void
    {
        $user = $this->userWithRoles();
        $this->actAs($this->admin);
        $log = Log::spy();

        foreach (['PUT' => 'assign', 'DELETE' => 'remove'] as $method => $action) {
            $this->spa($method, $this->url($user, 'instructor'))->assertNoContent();
            $this->spa($method, $this->url($user, 'instructor'))->assertNoContent();

            $log->shouldHaveReceived('info')->with('User role changed.', [
                'action' => $action,
                'admin_id' => $this->admin->id,
                'user_id' => $user->id,
                'role' => 'instructor',
            ])->once();
        }
        $log->shouldHaveReceived('info')->twice();

        $this->assertRoles([], $user);
    }

    public function test_guests_are_unauthenticated(): void
    {
        $this->assertApiError($this->spa('PUT', $this->url($this->admin, 'student')), 401, 'unauthenticated');
        $this->assertApiError($this->spa('DELETE', $this->url($this->admin, 'admin')), 401, 'unauthenticated');
    }

    public function test_others_get_the_same_answer_whether_or_not_the_target_exists(): void
    {
        $user = $this->userWithRoles(UserRole::Instructor, UserRole::Student);
        $this->actAs($user);

        foreach (['PUT', 'DELETE'] as $method) {
            $existing = $this->assertApiError($this->spa($method, $this->url($user, 'admin')), 403, 'forbidden');
            $missingUser = $this->assertApiError($this->spa($method, '/api/v1/users/999999/roles/admin'), 403, 'forbidden');
            $missingRole = $this->assertApiError($this->spa($method, $this->url($user, 'owner')), 403, 'forbidden');

            $this->assertSame($existing->getContent(), $missingUser->getContent());
            $this->assertSame($existing->getContent(), $missingRole->getContent());
        }

        $this->assertRoles(['instructor', 'student'], $user);
    }

    public function test_an_unknown_user_or_role_is_not_found(): void
    {
        $this->actAs($this->admin);

        foreach (['PUT', 'DELETE'] as $method) {
            foreach (['/api/v1/users/999999/roles/student', '/api/v1/users/99999999999999999999999/roles/student', '/api/v1/users/abc/roles/student', $this->url($this->admin, 'owner')] as $url) {
                $this->assertApiError($this->spa($method, $url), 404, 'not_found');
            }
        }
    }

    public function test_a_csrf_token_is_needed(): void
    {
        $this->actAs($this->admin);

        $this->assertApiError($this->send('PUT', $this->url($this->admin, 'student')), 419, 'csrf_token_mismatch');
    }

    public function test_the_last_admin_cannot_be_removed(): void
    {
        $this->userWithRoles(UserRole::Student);
        $this->actAs($this->admin);

        $this->assertApiError($this->spa('DELETE', $this->url($this->admin, 'admin')), 409, 'conflict')
            ->assertJsonPath('message', 'The last admin cannot be removed.');

        $this->assertRoles(['admin'], $this->admin);
    }

    public function test_removing_admin_from_someone_who_is_not_an_admin_changes_nothing(): void
    {
        $user = $this->userWithRoles(UserRole::Student);
        $this->actAs($this->admin);

        $this->spa('DELETE', $this->url($user, 'admin'))->assertNoContent();

        $this->assertRoles(['admin'], $this->admin);
        $this->assertRoles(['student'], $user);
    }

    public function test_an_admin_may_step_down_when_another_remains_and_loses_access_at_once(): void
    {
        $other = $this->userWithRoles(UserRole::Admin);
        $this->actAs($this->admin);

        $this->spa('DELETE', $this->url($this->admin, 'admin'))->assertNoContent();

        // Same session, but the role is gone from the database.
        $this->assertApiError($this->spa('GET', '/api/v1/users'), 403, 'forbidden');
        $this->assertApiError($this->spa('PUT', $this->url($this->admin, 'admin')), 403, 'forbidden');
        $this->assertRoles(['admin'], $other);
    }

    public function test_a_missing_role_record_stops_the_change_with_a_clear_error(): void
    {
        $user = $this->userWithRoles(UserRole::Student);
        $this->admin->roles()->detach();
        Role::where('name', 'admin')->delete();

        foreach (['assign', 'remove'] as $action) {
            try {
                app(UserRoleService::class)->{$action}($this->admin, $user, UserRole::Admin);
                $this->fail('The change went ahead without a role record.');
            } catch (LogicException $e) {
                $this->assertSame('Role [admin] is missing. Run RoleSeeder.', $e->getMessage());
            }
        }

        $this->assertRoles(['student'], $user);
    }

    private function url(User $user, string $role): string
    {
        return "/api/v1/users/{$user->id}/roles/{$role}";
    }

    private function assertRoles(array $expected, User $user): void
    {
        $this->assertEqualsCanonicalizing($expected, $user->roles()->get()->pluck('name.value')->all());
    }
}
