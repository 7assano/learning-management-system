<?php

namespace Tests\Feature\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

class ListUsersTest extends AuthTestCase
{
    public function test_an_admin_sees_users_with_their_roles(): void
    {
        $admin = $this->userWithRoles(UserRole::Admin);
        $teacher = $this->userWithRoles(UserRole::Instructor, UserRole::Student);
        $this->actAs($admin);

        $this->spa('GET', '/api/v1/users')->assertOk()
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['total']])
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('data', [
                ['id' => $admin->id, 'name' => $admin->name, 'email' => $admin->email, 'roles' => ['admin']],
                ['id' => $teacher->id, 'name' => $teacher->name, 'email' => $teacher->email, 'roles' => ['instructor', 'student']],
            ]);
    }

    public function test_only_admins_may_list_users(): void
    {
        $this->assertApiError($this->spa('GET', '/api/v1/users'), 401, 'unauthenticated');

        $this->actAs($this->userWithRoles(UserRole::Instructor, UserRole::Student));
        $this->assertApiError($this->spa('GET', '/api/v1/users'), 403, 'forbidden');

        // Permission comes before validation.
        $this->assertApiError($this->spa('GET', '/api/v1/users?per_page=0'), 403, 'forbidden');
    }

    public function test_search_matches_part_of_the_name_or_email(): void
    {
        $this->actAs($this->userWithRoles(UserRole::Admin));
        $byName = User::factory()->create(['name' => 'Layla Hassan', 'email' => 'first@example.com']);
        $byEmail = User::factory()->create(['name' => 'Someone', 'email' => 'layla@example.com']);
        User::factory()->create(['name' => 'Omar', 'email' => 'omar@example.com']);

        $this->assertSame([$byName->id, $byEmail->id], $this->search('LAYLA'));
        $this->assertSame([], $this->search('nobody-here'));
    }

    public function test_search_treats_wildcards_as_text(): void
    {
        $this->actAs($this->userWithRoles(UserRole::Admin));
        $percent = User::factory()->create(['name' => 'Top 100% Student']);
        $underscore = User::factory()->create(['name' => 'first_last']);
        $bang = User::factory()->create(['name' => 'Hello! World']);
        User::factory()->create(['name' => 'firstXlast']);

        $this->assertSame([$percent->id], $this->search('%'));
        $this->assertSame([$underscore->id], $this->search('first_last'));
        $this->assertSame([$bang->id], $this->search('hello!'));
    }

    public function test_pages_keep_the_search_and_page_size(): void
    {
        $this->actAs($this->userWithRoles(UserRole::Admin));
        User::factory()->count(3)->create(['name' => 'Paged User']);

        $first = $this->spa('GET', '/api/v1/users?search=Paged&per_page=2')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);

        $next = $first->json('links.next');
        $this->assertStringContainsString('search=Paged', $next);
        $this->assertStringContainsString('per_page=2', $next);
        $this->spa('GET', $next)->assertOk()->assertJsonCount(1, 'data');
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_queries_are_rejected(string $query, string $field): void
    {
        $this->actAs($this->userWithRoles(UserRole::Admin));

        $response = $this->assertApiError($this->spa('GET', "/api/v1/users?{$query}"), 422, 'validation_failed');

        $this->assertSame([$field], array_keys($response->json('errors')));
    }

    public static function invalidQueries(): array
    {
        return [
            'empty page size' => ['per_page=0', 'per_page'],
            'page size over 100' => ['per_page=101', 'per_page'],
            'page size as text' => ['per_page=all', 'per_page'],
            'page zero' => ['page=0', 'page'],
            'huge page' => ['page=9223372036854775807', 'page'],
            'search as a list' => ['search[]=a', 'search'],
            'long search' => ['search='.str_repeat('a', 256), 'search'],
        ];
    }

    public function test_the_largest_page_size_is_accepted(): void
    {
        $this->actAs($this->userWithRoles(UserRole::Admin));

        $this->spa('GET', '/api/v1/users?per_page=100')->assertOk()->assertJsonPath('meta.per_page', 100);
    }

    public function test_more_users_do_not_mean_more_queries(): void
    {
        $this->actAs($this->userWithRoles(UserRole::Admin));

        $few = $this->countQueries();
        for ($i = 0; $i < 10; $i++) {
            $this->userWithRoles(UserRole::Student, UserRole::Instructor);
        }

        $this->assertSame($few, $this->countQueries());
    }

    private function countQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->spa('GET', '/api/v1/users')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /**
     * @return list<int>
     */
    private function search(string $text): array
    {
        return array_column(
            $this->spa('GET', '/api/v1/users?search='.urlencode($text))->assertOk()->json('data'), 'id',
        );
    }
}
