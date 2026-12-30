<?php

namespace Tests\Feature\Database;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeder_creates_exactly_the_enum_roles(): void
    {
        $this->seed(RoleSeeder::class);

        $this->assertSame(
            ['admin', 'instructor', 'student'],
            DB::table('roles')->orderBy('name')->pluck('name')->all(),
        );
        $this->assertEqualsCanonicalizing(
            array_column(UserRole::cases(), 'value'),
            DB::table('roles')->pluck('name')->all(),
        );
    }

    public function test_running_the_seeder_again_changes_nothing(): void
    {
        $this->seed(RoleSeeder::class);
        $before = DB::table('roles')->orderBy('id')->get()->toArray();

        $this->travel(1)->days();
        $this->seed(RoleSeeder::class);

        $this->assertEquals($before, DB::table('roles')->orderBy('id')->get()->toArray());
    }

    public function test_the_seeder_restores_only_the_missing_role(): void
    {
        $this->seed(RoleSeeder::class);
        $adminId = $this->role(UserRole::Admin)->id;
        $this->role(UserRole::Student)->delete();

        $this->seed(RoleSeeder::class);

        $this->assertDatabaseCount('roles', 3);
        $this->assertSame($adminId, $this->role(UserRole::Admin)->id);
    }

    public function test_role_names_are_unique(): void
    {
        $this->seed(RoleSeeder::class);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('roles')->insert(['name' => 'admin']);
    }

    public function test_a_user_can_hold_several_roles(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();

        $user->roles()->attach([
            $this->role(UserRole::Instructor)->id,
            $this->role(UserRole::Student)->id,
        ]);

        $this->assertEqualsCanonicalizing(
            [UserRole::Instructor, UserRole::Student],
            $user->roles()->get()->pluck('name')->all(),
        );
        $this->assertNotNull($user->roles()->first()->pivot->created_at);
    }

    public function test_a_role_can_belong_to_several_users(): void
    {
        $this->seed(RoleSeeder::class);
        $users = User::factory()->count(2)->create();
        $student = $this->role(UserRole::Student);

        $student->users()->attach($users);

        $this->assertEqualsCanonicalizing(
            $users->modelKeys(),
            $student->users()->get()->modelKeys(),
        );
    }

    public function test_a_user_cannot_hold_the_same_role_twice(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        $student = $this->role(UserRole::Student);
        $user->roles()->attach($student);

        $this->expectException(UniqueConstraintViolationException::class);

        $user->roles()->attach($student);
    }

    public function test_a_role_link_needs_an_existing_user_and_role(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        $student = $this->role(UserRole::Student);

        $this->assertQueryFails(fn () => DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => 999999]));
        $this->assertQueryFails(fn () => DB::table('role_user')->insert(['user_id' => 999999, 'role_id' => $student->id]));

        $this->assertDatabaseCount('role_user', 0);
    }

    public function test_deleting_a_user_removes_only_their_role_links(): void
    {
        $this->seed(RoleSeeder::class);
        [$deleted, $kept] = User::factory()->count(2)->create();
        $student = $this->role(UserRole::Student);
        $student->users()->attach([$deleted->id, $kept->id]);

        $deleted->delete();

        $this->assertSame([$kept->id], $student->users()->get()->modelKeys());
        $this->assertDatabaseCount('roles', 3);
    }

    public function test_a_role_in_use_cannot_be_deleted(): void
    {
        $this->seed(RoleSeeder::class);
        $student = $this->role(UserRole::Student);
        $student->users()->attach(User::factory()->create());

        $this->assertQueryFails(fn () => $student->delete());

        $this->assertDatabaseHas('roles', ['name' => 'student']);
        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_role_user_has_the_planned_keys(): void
    {
        $indexes = collect(Schema::getIndexes('role_user'));

        $this->assertSame(['user_id', 'role_id'], $indexes->firstWhere('primary', true)['columns']);
        $this->assertTrue($indexes->contains(fn (array $index) => $index['columns'] === ['role_id']));

        $onDelete = collect(Schema::getForeignKeys('role_user'))
            ->mapWithKeys(fn (array $key) => [$key['columns'][0] => $key['on_delete']]);

        $this->assertSame('cascade', $onDelete['user_id']);
        $this->assertSame('restrict', $onDelete['role_id']);
    }

    private function role(UserRole $role): Role
    {
        return Role::where('name', $role)->firstOrFail();
    }

    private function assertQueryFails(callable $query): void
    {
        try {
            $query();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The database accepted a query it should have rejected.');
    }
}
