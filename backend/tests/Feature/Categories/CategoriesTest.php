<?php

namespace Tests\Feature\Categories;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Course;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

class CategoriesTest extends AuthTestCase
{
    private const PUBLIC_URL = '/api/v1/categories';

    private const ADMIN_URL = '/api/v1/admin/categories';

    public function test_everyone_sees_all_categories_sorted_by_name(): void
    {
        $music = Category::factory()->create(['name' => 'Music', 'slug' => 'music']);
        $art = Category::factory()->create(['name' => 'Art', 'slug' => 'art']);
        Course::factory()->for($music)->create();

        // A plain request, without cookies or an account.
        $this->getJson(self::PUBLIC_URL)->assertOk()->assertExactJson(['data' => [
            ['id' => $art->id, 'name' => 'Art', 'slug' => 'art'],
            ['id' => $music->id, 'name' => 'Music', 'slug' => 'music'],
        ]]);
    }

    public function test_the_list_can_be_empty(): void
    {
        $this->getJson(self::PUBLIC_URL)->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_an_admin_adds_a_category(): void
    {
        $this->actAsAdmin();

        $response = $this->spa('POST', self::ADMIN_URL, ['name' => ' البرمجة ', 'slug' => 'programming', 'id' => 999]);

        $category = Category::sole();
        $response->assertCreated()->assertExactJson([
            'data' => ['id' => $category->id, 'name' => 'البرمجة', 'slug' => 'programming'],
        ]);
        $this->assertNotSame(999, $category->id);
        $this->assertSame('البرمجة', $category->name);
    }

    public function test_an_admin_changes_only_the_fields_sent(): void
    {
        $category = Category::factory()->create(['name' => 'Old', 'slug' => 'old']);
        $this->actAsAdmin();

        $this->spa('PATCH', self::ADMIN_URL."/{$category->id}", ['name' => 'New'])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $category->id, 'name' => 'New', 'slug' => 'old']]);
        $this->spa('PATCH', self::ADMIN_URL."/{$category->id}", ['slug' => 'new'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'new');
        $this->spa('PATCH', self::ADMIN_URL."/{$category->id}")->assertOk();

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'New', 'slug' => 'new']);
    }

    public function test_a_category_can_keep_its_own_name_and_slug(): void
    {
        $category = Category::factory()->create(['name' => 'Same', 'slug' => 'same']);
        $this->actAsAdmin();

        $this->spa('PATCH', self::ADMIN_URL."/{$category->id}", ['name' => 'Same', 'slug' => 'same'])->assertOk();
    }

    public function test_an_admin_deletes_an_empty_category(): void
    {
        [$deleted, $kept] = Category::factory()->count(2)->create();
        $this->actAsAdmin();

        $this->spa('DELETE', self::ADMIN_URL."/{$deleted->id}")->assertNoContent();

        $this->assertModelMissing($deleted);
        $this->assertModelExists($kept);
    }

    public function test_a_category_with_courses_cannot_be_deleted(): void
    {
        $course = Course::factory()->create();
        $this->actAsAdmin();

        $this->assertApiError(
            $this->spa('DELETE', self::ADMIN_URL."/{$course->category_id}"), 409, 'category_in_use',
        )->assertExactJson([
            'message' => 'This category has courses and cannot be deleted.',
            'code' => 'category_in_use',
        ]);

        $this->assertModelExists($course);
        $this->assertModelExists($course->category);
    }

    public function test_guests_cannot_change_categories(): void
    {
        $category = Category::factory()->create();

        $this->assertChangesRefused($category, 401, 'unauthenticated');
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_cannot_change_categories(UserRole ...$roles): void
    {
        $category = Category::factory()->create();
        $this->actAs($this->userWithRoles(...$roles));

        $this->assertChangesRefused($category, 403, 'forbidden');
    }

    public static function otherRoles(): array
    {
        return [
            'no role' => [],
            'student' => [UserRole::Student],
            'instructor' => [UserRole::Instructor],
            'student and instructor' => [UserRole::Student, UserRole::Instructor],
        ];
    }

    public function test_a_missing_category_is_reported_before_invalid_input(): void
    {
        $this->actAsAdmin();

        $this->assertApiError($this->spa('PATCH', self::ADMIN_URL.'/999999', ['slug' => 'Not Valid']), 404, 'not_found');
        $this->assertApiError($this->spa('DELETE', self::ADMIN_URL.'/999999'), 404, 'not_found');
    }

    public function test_name_and_slug_are_required_when_adding(): void
    {
        $this->actAsAdmin();

        $this->assertApiError($this->spa('POST', self::ADMIN_URL), 422, 'validation_failed')
            ->assertJsonValidationErrors(['name', 'slug']);
        $this->assertDatabaseCount('categories', 0);
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_refused(string $field, mixed $value): void
    {
        $category = Category::factory()->create();
        $this->actAsAdmin();
        $input = [...['name' => 'Valid', 'slug' => 'valid'], $field => $value];

        foreach ([['POST', self::ADMIN_URL], ['PATCH', self::ADMIN_URL."/{$category->id}"]] as [$method, $url]) {
            $this->assertApiError($this->spa($method, $url, $input), 422, 'validation_failed')
                ->assertJsonValidationErrors([$field])
                ->assertJsonCount(1, 'errors');
        }

        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseHas('categories', $category->only('id', 'name', 'slug'));
    }

    public static function invalidInput(): array
    {
        return [
            'empty name' => ['name', '   '],
            'long name' => ['name', str_repeat('ب', 101)],
            'name as a list' => ['name', ['Name']],
            'empty slug' => ['slug', ''],
            'long slug' => ['slug', str_repeat('a', 256)],
            'slug as a number' => ['slug', 123],
            'uppercase slug' => ['slug', 'Programming'],
            'Arabic slug' => ['slug', 'برمجة'],
            'slug with a space' => ['slug', 'web development'],
            'slug with an underscore' => ['slug', 'web_development'],
            'slug starting with a hyphen' => ['slug', '-web'],
            'slug ending with a hyphen' => ['slug', 'web-'],
            'slug with a double hyphen' => ['slug', 'web--development'],
        ];
    }

    public function test_the_longest_name_and_slug_are_accepted(): void
    {
        $this->actAsAdmin();
        $input = ['name' => str_repeat('ب', 100), 'slug' => str_repeat('a', 255)];

        $this->spa('POST', self::ADMIN_URL, $input)->assertCreated()->assertJsonPath('data.name', $input['name']);
        $this->assertDatabaseHas('categories', $input);
    }

    public function test_a_used_name_or_slug_is_refused(): void
    {
        Category::factory()->create(['name' => 'Used', 'slug' => 'used']);
        $other = Category::factory()->create(['name' => 'Other', 'slug' => 'other']);
        $this->actAsAdmin();

        $this->assertApiError($this->spa('POST', self::ADMIN_URL, ['name' => 'Used', 'slug' => 'used']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['name', 'slug']);
        $this->assertApiError($this->spa('PATCH', self::ADMIN_URL."/{$other->id}", ['slug' => 'used']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['slug']);

        $this->assertDatabaseCount('categories', 2);
    }

    /**
     * Another request saves the same value between the validation and the write.
     */
    #[DataProvider('takenFields')]
    public function test_a_value_taken_after_validation_is_a_validation_error(string $field, string $method): void
    {
        $category = Category::factory()->create();
        $this->actAsAdmin();

        // The name holds the index names, which must not confuse the error.
        $input = ['name' => "categories.slug categories_slug_unique'", 'slug' => 'new-slug'];
        $taken = [...['name' => 'Taken', 'slug' => 'taken'], $field => $input[$field]];
        $event = $method === 'POST' ? 'creating' : 'updating';
        Category::$event(fn () => DB::table('categories')->insert($taken));

        $url = $method === 'POST' ? self::ADMIN_URL : self::ADMIN_URL."/{$category->id}";
        $this->assertApiError($this->spa($method, $url, $input), 422, 'validation_failed')
            ->assertJsonPath("errors.{$field}", ["The {$field} has already been taken."])
            ->assertJsonCount(1, 'errors');

        $this->assertDatabaseCount('categories', 2);
    }

    public static function takenFields(): array
    {
        return [
            'name when adding' => ['name', 'POST'],
            'slug when adding' => ['slug', 'POST'],
            'name when editing' => ['name', 'PATCH'],
            'slug when editing' => ['slug', 'PATCH'],
        ];
    }

    private function actAsAdmin(): void
    {
        $this->actAs($this->userWithRoles(UserRole::Admin));
    }

    /**
     * Permission comes first, whether or not the category exists or the input is valid.
     */
    private function assertChangesRefused(Category $category, int $status, string $code): void
    {
        foreach ([$category->id, 999999] as $id) {
            $this->assertApiError($this->spa('PATCH', self::ADMIN_URL."/{$id}", ['name' => 'New']), $status, $code);
            $this->assertApiError($this->spa('PATCH', self::ADMIN_URL."/{$id}", ['name' => '']), $status, $code);
            $this->assertApiError($this->spa('DELETE', self::ADMIN_URL."/{$id}"), $status, $code);
        }

        $this->assertApiError($this->spa('POST', self::ADMIN_URL, ['name' => 'New', 'slug' => 'new']), $status, $code);
        $this->assertApiError($this->spa('POST', self::ADMIN_URL), $status, $code);

        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseHas('categories', $category->only('id', 'name', 'slug'));
    }
}
