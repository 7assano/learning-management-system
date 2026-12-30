<?php

namespace Tests\Feature\Courses;

use App\Enums\CourseStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

class InstructorCoursesTest extends AuthTestCase
{
    private const URL = '/api/v1/instructor/courses';

    public function test_an_instructor_adds_a_draft_course(): void
    {
        $this->freezeSecond();
        $instructor = $this->actAsInstructor();
        $category = Category::factory()->create();

        $response = $this->spa('POST', self::URL, [
            'title' => 'أساسيات PHP',
            'slug' => 'php-basics',
            'category_id' => $category->id,
        ]);

        $course = Course::sole();
        $response->assertCreated()->assertExactJson(['data' => [
            'id' => $course->id,
            'title' => 'أساسيات PHP',
            'slug' => 'php-basics',
            'description' => null,
            'status' => 'draft',
            'category' => ['id' => $category->id, 'name' => $category->name, 'slug' => $category->slug],
            'published_at' => null,
            'created_at' => now()->toJSON(),
            'updated_at' => now()->toJSON(),
        ]]);
        $this->assertTrue($course->instructor->is($instructor));
    }

    public function test_protected_fields_are_ignored(): void
    {
        $instructor = $this->actAsInstructor();
        $other = User::factory()->create();
        $protected = [
            'id' => 999,
            'instructor_id' => $other->id,
            'status' => 'published',
            'published_at' => '2020-01-01',
        ];

        $id = $this->spa('POST', self::URL, [...$this->input(), ...$protected])->assertCreated()->json('data.id');
        $this->spa('PATCH', self::URL."/{$id}", ['title' => 'New', ...$protected])->assertOk();

        $course = Course::sole();
        $this->assertNotSame(999, $course->id);
        $this->assertSame('New', $course->title);
        $this->assertSame($instructor->id, $course->instructor_id);
        $this->assertSame(CourseStatus::Draft, $course->status);
        $this->assertNull($course->published_at);
    }

    public function test_the_list_shows_only_own_courses_newest_first(): void
    {
        $instructor = $this->actAsInstructor();
        $mine = Course::factory()->for($instructor, 'instructor');
        $newest = $mine->create(['created_at' => now()]);
        $oldest = $mine->create(['created_at' => now()->subDays(2)]);
        [$tiedFirst, $tiedSecond] = $mine->count(2)->create(['created_at' => now()->subDay()]);
        Course::factory()->published()->create();

        $response = $this->spa('GET', self::URL)->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.per_page', 20);

        $this->assertSame(
            [$newest->id, $tiedSecond->id, $tiedFirst->id, $oldest->id],
            $response->json('data.*.id'),
        );
        $this->assertSame($newest->category->name, $response->json('data.0.category.name'));
    }

    public function test_the_list_can_be_filtered_and_paged(): void
    {
        $instructor = $this->actAsInstructor();
        $mine = Course::factory()->for($instructor, 'instructor');
        $draft = $mine->create();
        [$first, $second] = $mine->published()->count(2)->create();
        $archived = $mine->archived()->create();

        $ids = fn (string $query): array => $this->spa('GET', self::URL.$query)->assertOk()->json('data.*.id');

        $this->assertSame([$draft->id], $ids('?status=draft'));
        $this->assertSame([$second->id, $first->id], $ids('?status=published'));
        $this->assertSame([$archived->id], $ids('?status=archived'));
        $this->assertSame([$first->id], $ids('?status=published&per_page=1&page=2'));
        $this->assertStringContainsString(
            'status=published',
            $this->spa('GET', self::URL.'?status=published&per_page=1')->json('links.next'),
        );
    }

    #[DataProvider('invalidListInput')]
    public function test_invalid_list_input_is_refused(string $field, string $value): void
    {
        $this->actAsInstructor();

        $this->assertApiError($this->spa('GET', self::URL."?{$field}={$value}"), 422, 'validation_failed')
            ->assertJsonValidationErrors([$field]);
    }

    public static function invalidListInput(): array
    {
        return [
            'unknown status' => ['status', 'deleted'],
            'too many per page' => ['per_page', '101'],
            'none per page' => ['per_page', '0'],
            'page zero' => ['page', '0'],
        ];
    }

    public function test_more_courses_do_not_mean_more_queries(): void
    {
        $instructor = $this->actAsInstructor();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->spa('GET', self::URL)->assertOk();

            return count(DB::getQueryLog());
        };

        Course::factory()->for($instructor, 'instructor')->create();
        $one = $count();
        Course::factory()->count(5)->for($instructor, 'instructor')->create();

        $this->assertSame($one, $count());
    }

    public function test_an_instructor_views_one_of_their_courses(): void
    {
        $course = Course::factory()->for($this->actAsInstructor(), 'instructor')->archived()->create();

        $this->spa('GET', self::URL."/{$course->id}")->assertOk()
            ->assertJsonPath('data.id', $course->id)
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.published_at', $course->published_at->toJSON());
    }

    #[DataProvider('statuses')]
    public function test_details_can_change_in_any_status(CourseStatus $status): void
    {
        $course = $this->ownCourse($status);
        $category = Category::factory()->create();

        $this->spa('PATCH', self::URL."/{$course->id}", [
            'title' => 'New',
            'slug' => $course->slug,
            'category_id' => $category->id,
            'description' => null,
        ])->assertOk()
            ->assertJsonPath('data.title', 'New')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.category.id', $category->id)
            ->assertJsonPath('data.status', $status->value);

        $this->assertEquals($course->published_at, $course->fresh()->published_at);
    }

    public function test_only_the_fields_sent_change(): void
    {
        $course = $this->ownCourse(CourseStatus::Draft);
        $before = $course->only('title', 'slug', 'category_id', 'description');

        $this->spa('PATCH', self::URL."/{$course->id}")->assertOk();
        $this->assertSame($before, $course->fresh()->only(array_keys($before)));

        $this->spa('PATCH', self::URL."/{$course->id}", ['slug' => 'new-slug'])->assertOk();
        $this->assertSame([...$before, 'slug' => 'new-slug'], $course->fresh()->only(array_keys($before)));
    }

    #[DataProvider('statuses')]
    public function test_the_slug_changes_only_before_the_first_publication(CourseStatus $status): void
    {
        $course = $this->ownCourse($status);

        $response = $this->spa('PATCH', self::URL."/{$course->id}", ['slug' => 'new-slug', 'title' => 'New']);

        if ($status === CourseStatus::Draft) {
            $response->assertOk()->assertJsonPath('data.slug', 'new-slug');

            return;
        }

        $this->assertApiError($response, 409, 'course_slug_locked');
        $this->assertDatabaseHas('courses', $course->only('id', 'slug', 'title'));
    }

    #[DataProvider('statuses')]
    public function test_a_course_without_enrollments_can_be_deleted_in_any_status(CourseStatus $status): void
    {
        $course = $this->ownCourse($status);
        $lesson = Lesson::factory()->create();
        $lesson->section->course()->associate($course)->save();

        $this->spa('DELETE', self::URL."/{$course->id}")->assertNoContent();

        $this->assertModelMissing($course);
        $this->assertModelMissing($lesson);
        $this->assertModelExists($course->category);
    }

    #[DataProvider('statuses')]
    public function test_a_course_with_any_enrollment_cannot_be_deleted(CourseStatus $status): void
    {
        $course = $this->ownCourse($status);

        foreach ([Enrollment::factory(), Enrollment::factory()->cancelled()] as $factory) {
            $course->enrollments()->delete();
            $enrollment = $factory->for($course)->create();

            $this->assertApiError($this->spa('DELETE', self::URL."/{$course->id}"), 409, 'course_has_enrollments');

            $this->assertModelExists($course);
            $this->assertModelExists($enrollment);
        }
    }

    public static function statuses(): array
    {
        return [
            'draft' => [CourseStatus::Draft],
            'published' => [CourseStatus::Published],
            'archived' => [CourseStatus::Archived],
        ];
    }

    public function test_guests_have_no_access(): void
    {
        $this->assertNoAccess(Course::factory()->create(), 401, 'unauthenticated');
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_have_no_access(UserRole ...$roles): void
    {
        $user = $this->userWithRoles(...$roles);
        $this->actAs($user);

        // Owning the course is not enough without the role.
        $this->assertNoAccess(Course::factory()->for($user, 'instructor')->create(), 403, 'forbidden');
    }

    public static function otherRoles(): array
    {
        return [
            'no role' => [],
            'student' => [UserRole::Student],
            'admin' => [UserRole::Admin],
            'admin and student' => [UserRole::Admin, UserRole::Student],
        ];
    }

    public function test_losing_the_role_ends_access_at_once(): void
    {
        $instructor = $this->actAsInstructor();
        $course = Course::factory()->for($instructor, 'instructor')->create();
        $this->spa('GET', self::URL."/{$course->id}")->assertOk();

        $instructor->roles()->detach();

        $this->assertNoAccess($course, 403, 'forbidden');
        $this->assertSame($instructor->id, $course->fresh()->instructor_id);
    }

    public function test_an_extra_role_does_not_take_access_away(): void
    {
        $user = $this->userWithRoles(UserRole::Instructor, UserRole::Student);
        $this->actAs($user);
        $course = Course::factory()->for($user, 'instructor')->create();

        $this->spa('GET', self::URL."/{$course->id}")->assertOk();
    }

    public function test_courses_of_other_instructors_look_missing(): void
    {
        $this->actAs($this->userWithRoles(UserRole::Instructor, UserRole::Admin));
        $other = Course::factory()->published()->create();

        foreach ([$other->id, 999999] as $id) {
            $this->assertApiError($this->spa('GET', self::URL."/{$id}"), 404, 'not_found');
            $this->assertApiError($this->spa('PATCH', self::URL."/{$id}", ['title' => '']), 404, 'not_found');
            $this->assertApiError($this->spa('DELETE', self::URL."/{$id}"), 404, 'not_found');
        }

        $this->assertDatabaseHas('courses', $other->only('id', 'title'));
    }

    public function test_title_slug_and_category_are_required_when_adding(): void
    {
        $this->actAsInstructor();

        $this->assertApiError($this->spa('POST', self::URL), 422, 'validation_failed')
            ->assertJsonValidationErrors(['title', 'slug', 'category_id'])
            ->assertJsonCount(3, 'errors');
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_refused(string $field, mixed $value): void
    {
        $course = $this->ownCourse(CourseStatus::Draft);
        $input = [...$this->input(), $field => $value];

        foreach ([['POST', self::URL], ['PATCH', self::URL."/{$course->id}"]] as [$method, $url]) {
            $this->assertApiError($this->spa($method, $url, $input), 422, 'validation_failed')
                ->assertJsonValidationErrors([$field])
                ->assertJsonCount(1, 'errors');
        }

        $this->assertDatabaseCount('courses', 1);
        $this->assertDatabaseHas('courses', $course->only('id', 'title', 'slug', 'category_id'));
    }

    public static function invalidInput(): array
    {
        return [
            'empty title' => ['title', ' '],
            'long title' => ['title', str_repeat('ب', 256)],
            'empty slug' => ['slug', ''],
            'long slug' => ['slug', str_repeat('a', 256)],
            'invalid slug' => ['slug', 'PHP Basics'],
            'no category' => ['category_id', null],
            'missing category' => ['category_id', 999999],
            'category as text' => ['category_id', 'programming'],
            'category as a list' => ['category_id', [1]],
            'long description' => ['description', str_repeat('ب', 10001)],
            'description as a list' => ['description', ['text']],
        ];
    }

    public function test_the_longest_values_are_accepted(): void
    {
        $this->actAsInstructor();
        $input = [
            ...$this->input(),
            'title' => str_repeat('ب', 255),
            'slug' => str_repeat('a', 255),
            'description' => str_repeat('😀', 10000), // Four bytes each, the most a character can take.
        ];

        $this->spa('POST', self::URL, $input)->assertCreated();

        $this->assertSame($input, Course::sole()->only(array_keys($input)));
    }

    public function test_a_used_slug_is_refused(): void
    {
        $used = Course::factory()->create();
        $course = $this->ownCourse(CourseStatus::Draft);

        $this->assertApiError(
            $this->spa('POST', self::URL, [...$this->input(), 'slug' => $used->slug]), 422, 'validation_failed',
        )->assertJsonValidationErrors(['slug']);
        $this->assertApiError(
            $this->spa('PATCH', self::URL."/{$course->id}", ['slug' => $used->slug]), 422, 'validation_failed',
        )->assertJsonValidationErrors(['slug']);
    }

    /**
     * @return array<string, mixed>
     */
    private function input(): array
    {
        return ['title' => 'Valid', 'slug' => 'valid', 'category_id' => Category::factory()->create()->id];
    }

    private function actAsInstructor(): User
    {
        $instructor = $this->userWithRoles(UserRole::Instructor);
        $this->actAs($instructor);

        return $instructor;
    }

    private function ownCourse(CourseStatus $status): Course
    {
        return Course::factory()->for($this->actAsInstructor(), 'instructor')->create([
            'status' => $status,
            'published_at' => $status === CourseStatus::Draft ? null : now()->subMonth()->startOfSecond(),
        ]);
    }

    /**
     * The role is checked first, whether or not the course exists or the input is valid.
     */
    private function assertNoAccess(Course $course, int $status, string $code): void
    {
        $this->assertApiError($this->spa('GET', self::URL), $status, $code);
        $this->assertApiError($this->spa('GET', self::URL.'?status=wrong'), $status, $code);
        $this->assertApiError($this->spa('POST', self::URL, $this->input()), $status, $code);
        $this->assertApiError($this->spa('POST', self::URL), $status, $code);

        foreach ([$course->id, 999999] as $id) {
            $this->assertApiError($this->spa('GET', self::URL."/{$id}"), $status, $code);
            $this->assertApiError($this->spa('PATCH', self::URL."/{$id}", ['title' => 'New']), $status, $code);
            $this->assertApiError($this->spa('PATCH', self::URL."/{$id}", ['title' => '']), $status, $code);
            $this->assertApiError($this->spa('DELETE', self::URL."/{$id}"), $status, $code);
        }

        $this->assertDatabaseCount('courses', 1);
        $this->assertDatabaseHas('courses', $course->only('id', 'title'));
    }
}
