<?php

namespace Tests\Feature\Courses;

use App\Enums\CourseStatus;
use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\CourseService;
use Closure;
use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrencyTestCase;

/**
 * In each test, the first change is not committed yet when the second one starts.
 *
 * Publishing and enrolling have no services yet. Their stand-ins lock the course
 * first, as the design requires.
 */
class CourseConcurrencyTest extends ConcurrencyTestCase
{
    protected const WORKER = 'course-worker.php';

    protected function deleteTestData(): void
    {
        Enrollment::query()->delete();
        Course::query()->delete();
        Category::query()->delete();

        parent::deleteTestData();
    }

    public function test_two_courses_cannot_be_added_with_the_same_slug(): void
    {
        $instructor = User::factory()->create();
        $input = ['title' => 'PHP', 'slug' => 'php', 'category_id' => Category::factory()->create()->id];

        $answer = $this->race(
            fn () => app(CourseService::class)->create($instructor, $input),
            'create', ['id' => $instructor->id, ...$input],
        );

        $this->assertSame('invalid slug', $answer);
        $this->assertDatabaseCount('courses', 1);
    }

    public function test_two_courses_cannot_change_to_the_same_slug(): void
    {
        [$first, $second] = Course::factory()->count(2)->create();

        $answer = $this->race(
            fn () => app(CourseService::class)->update($first, ['slug' => 'php']),
            'update', ['id' => $second->id, 'slug' => 'php'],
        );

        $this->assertSame('invalid slug', $answer);
        $this->assertSame($second->slug, $second->fresh()->slug);
    }

    public function test_a_course_cannot_be_added_to_a_category_that_was_deleted_first(): void
    {
        $category = Category::factory()->create();

        $answer = $this->race(
            fn () => app(CategoryService::class)->delete($category),
            'create', [
                'id' => User::factory()->create()->id,
                'title' => 'PHP', 'slug' => 'php', 'category_id' => $category->id,
            ],
        );

        $this->assertSame('invalid category_id', $answer);
        $this->assertDatabaseCount('courses', 0);
    }

    public function test_a_course_cannot_move_to_a_category_that_was_deleted_first(): void
    {
        $course = Course::factory()->create();
        $category = Category::factory()->create();

        $answer = $this->race(
            fn () => app(CategoryService::class)->delete($category),
            'update', ['id' => $course->id, 'category_id' => $category->id],
        );

        $this->assertSame('invalid category_id', $answer);
        $this->assertSame($course->category_id, $course->fresh()->category_id);
    }

    public function test_a_category_cannot_be_deleted_when_a_course_was_added_first(): void
    {
        $instructor = User::factory()->create();
        $category = Category::factory()->create();

        $answer = $this->race(
            fn () => app(CourseService::class)->create($instructor, [
                'title' => 'PHP', 'slug' => 'php', 'category_id' => $category->id,
            ]),
            'delete-category', ['id' => $category->id],
        );

        $this->assertSame('category_in_use', $answer);
        $this->assertSame($category->id, Course::sole()->category_id);
    }

    public function test_a_category_cannot_be_deleted_when_a_course_moved_to_it_first(): void
    {
        $course = Course::factory()->create();
        $category = Category::factory()->create();

        $answer = $this->race(
            fn () => app(CourseService::class)->update($course, ['category_id' => $category->id]),
            'delete-category', ['id' => $category->id],
        );

        $this->assertSame('category_in_use', $answer);
        $this->assertSame($category->id, $course->fresh()->category_id);
    }

    public function test_a_course_cannot_be_deleted_when_a_student_enrolled_first(): void
    {
        $course = Course::factory()->published()->create();
        $student = User::factory()->create();

        $answer = $this->race(
            fn () => Enrollment::factory()->for($this->lock($course))->for($student)->create(),
            'delete', ['id' => $course->id],
        );

        $this->assertSame('course_has_enrollments', $answer);
        $this->assertModelExists($course);
        $this->assertDatabaseCount('enrollments', 1);
    }

    public function test_a_student_cannot_enroll_when_the_course_was_deleted_first(): void
    {
        $course = Course::factory()->published()->create();

        $answer = $this->race(
            fn () => app(CourseService::class)->delete($course),
            'enroll', ['id' => $course->id, 'user_id' => User::factory()->create()->id],
        );

        $this->assertSame('not_found', $answer);
        $this->assertModelMissing($course);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_the_slug_cannot_change_when_the_course_was_published_first(): void
    {
        $course = Course::factory()->create(['slug' => 'old']);

        $answer = $this->race(
            fn () => $this->lock($course)->forceFill([
                'status' => CourseStatus::Published,
                'published_at' => now(),
            ])->save(),
            'update', ['id' => $course->id, 'slug' => 'new', 'title' => 'New'],
        );

        $this->assertSame('course_slug_locked', $answer);
        $this->assertSame('old', $course->fresh()->slug);
        $this->assertSame($course->title, $course->fresh()->title);
    }

    public function test_publishing_waits_for_a_slug_change_that_came_first(): void
    {
        $course = Course::factory()->create(['slug' => 'old']);

        $answer = $this->race(
            fn () => app(CourseService::class)->update($course, ['slug' => 'new']),
            'publish', ['id' => $course->id],
        );

        $this->assertSame('done', $answer);
        $this->assertSame('new', $course->fresh()->slug);
        $this->assertSame(CourseStatus::Published, $course->fresh()->status);
    }

    /**
     * Commits the first change only once the worker's change is waiting for it.
     *
     * @param  array<string, mixed>  $values
     */
    private function race(Closure $first, string $action, array $values): string
    {
        [$worker, $input] = $this->startWorker($action, json_encode($values));

        DB::beginTransaction();
        $first();

        $this->begin($worker, $input);
        $this->waitUntilBlocked($worker);
        DB::commit();

        return $this->answer($worker);
    }

    private function lock(Course $course): Course
    {
        return Course::whereKey($course->id)->lockForUpdate()->sole();
    }
}
