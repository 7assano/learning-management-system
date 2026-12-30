<?php

namespace Tests\Feature\Enrollments;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

/**
 * Completing lessons and undoing it.
 */
class LessonCompletionTest extends AuthTestCase
{
    private const CODES = [403 => 'enrollment_required', 404 => 'not_found'];

    public function test_completing_and_undoing_return_the_new_progress(): void
    {
        $this->freezeSecond();
        [$enrollment, $lessons] = $this->enrolledStudent(3);
        $lesson = $lessons[0];
        $expected = fn (?string $completedAt, int $completed, int $percentage): array => ['data' => [
            'lesson' => ['id' => $lesson->id, 'completed_at' => $completedAt],
            'enrollment' => [
                'id' => $enrollment->id,
                'completed_at' => null,
                'progress' => [
                    'completed_lessons' => $completed, 'total_lessons' => 3, 'percentage' => $percentage,
                ],
            ],
        ]];

        // Nothing in the body matters, least of all who completes it and when.
        $this->complete($lesson, ['user_id' => User::factory()->create()->id, 'completed_at' => '2020-01-01'])
            ->assertOk()->assertExactJson($expected(now()->toJSON(), 1, 33));

        $record = LessonProgress::sole();
        $this->assertSame($enrollment->id, $record->enrollment_id);
        $this->assertSame($lesson->id, $record->lesson_id);
        $this->assertEquals(now(), $record->completed_at);

        $this->undo($lesson)->assertOk()->assertExactJson($expected(null, 0, 0));
        $this->assertDatabaseCount('lesson_progress', 0);
    }

    public function test_repeating_a_request_changes_nothing(): void
    {
        $this->freezeSecond();
        [, $lessons] = $this->enrolledStudent(2);

        $first = $this->complete($lessons[0])->assertOk();
        $this->travel(1)->minutes();
        $this->assertSame($first->json(), $this->complete($lessons[0])->assertOk()->json());
        $this->assertDatabaseCount('lesson_progress', 1);

        $undone = $this->undo($lessons[0])->assertOk();
        $this->assertSame($undone->json(), $this->undo($lessons[0])->assertOk()->json());
        $this->assertDatabaseCount('lesson_progress', 0);
    }

    public function test_the_last_lesson_completes_the_course(): void
    {
        $this->freezeSecond();
        [$enrollment, $lessons] = $this->enrolledStudent(2);

        // A lesson in another section counts too, and so does a preview.
        $lessons->push(Lesson::factory()->preview()->for(Section::factory()->for($enrollment->course))->create());

        $this->assertProgress($this->complete($lessons[2]), 1, 3, 33, null);
        $this->assertProgress($this->complete($lessons[0]), 2, 3, 66, null);
        $this->assertNull($enrollment->fresh()->completed_at);

        $this->travel(1)->minutes();
        $this->assertProgress($this->complete($lessons[1]), 3, 3, 100, now()->toJSON());
        $this->assertEquals(now(), $enrollment->fresh()->completed_at);
    }

    public function test_the_first_completion_date_of_the_course_is_kept(): void
    {
        $this->freezeSecond();
        [$enrollment, $lessons] = $this->enrolledStudent(2);
        $this->complete($lessons[0]);
        $date = $this->complete($lessons[1])->json('data.enrollment.completed_at');
        $this->assertNotNull($date);
        $this->travel(1)->minutes();

        $this->assertProgress($this->undo($lessons[0]), 1, 2, 50, $date);
        $this->assertProgress($this->complete($lessons[0]), 2, 2, 100, $date);

        // A new lesson lowers the percentage, not the date.
        $new = Lesson::factory()->for($lessons[0]->section)->create();
        $this->assertProgress($this->complete($lessons[0]), 2, 3, 66, $date);
        $this->assertProgress($this->complete($new), 3, 3, 100, $date);
        $this->assertSame($date, $enrollment->fresh()->completed_at->toJSON());
    }

    public function test_students_and_courses_do_not_affect_each_other(): void
    {
        [$enrollment, $lessons] = $this->enrolledStudent(2);
        $classmate = Enrollment::factory()->for($enrollment->course)->create();
        foreach ($lessons as $lesson) {
            LessonProgress::factory()->for($classmate)->for($lesson)->create();
        }
        $elsewhere = LessonProgress::factory()
            ->for(Enrollment::factory()->for($enrollment->user))->create();

        $this->assertProgress($this->complete($lessons[0]), 1, 2, 50, null);
        $this->assertProgress($this->undo($lessons[0]), 0, 2, 0, null);

        $this->assertSame(2, $classmate->progress()->count());
        $this->assertNull($classmate->fresh()->completed_at);
        $this->assertModelExists($elsewhere);
    }

    /**
     * @param  array{int, int, int}  $expected  For a draft, a published and an archived course.
     */
    #[DataProvider('enrollments')]
    public function test_it_needs_an_active_enrollment(?EnrollmentStatus $existing, array $expected): void
    {
        $student = $this->actAsStudent();

        foreach (CourseStatus::cases() as $index => $status) {
            $course = Course::factory()->create([
                'status' => $status,
                'published_at' => $status === CourseStatus::Draft ? null : now(),
            ]);
            $enrollment = Enrollment::factory()->for($course)
                ->for($existing === null ? User::factory() : $student)
                ->create(['status' => $existing ?? EnrollmentStatus::Active]);

            // A preview can be read without an enrollment, but not completed.
            foreach ([false, true] as $preview) {
                $lesson = $this->lessons($course, 1, $preview)[0];
                $code = $expected[$index];

                if ($code === 200) {
                    $this->complete($lesson)->assertOk();
                    $this->undo($lesson)->assertOk();

                    continue;
                }

                $record = LessonProgress::factory()->for($enrollment)->for($lesson)->create();
                $this->assertApiError($this->undo($lesson), $code, self::CODES[$code]);
                $this->assertModelExists($record);

                $record->delete();
                $this->assertApiError($this->complete($lesson), $code, self::CODES[$code]);
                $this->assertDatabaseCount('lesson_progress', 0);
            }
        }
    }

    public static function enrollments(): array
    {
        return [
            'none, but others are enrolled' => [null, [404, 403, 404]],
            'cancelled' => [EnrollmentStatus::Cancelled, [404, 403, 404]],
            'active' => [EnrollmentStatus::Active, [404, 200, 200]],
        ];
    }

    public function test_an_archived_course_can_be_completed(): void
    {
        [$enrollment, $lessons] = $this->enrolledStudent(1, Course::factory()->archived()->create());

        $this->complete($lessons[0])->assertOk()->assertJsonPath('data.enrollment.progress.percentage', 100);

        $this->assertNotNull($enrollment->fresh()->completed_at);
    }

    public function test_instructors_cannot_complete_their_own_lessons_without_an_enrollment(): void
    {
        $user = $this->userWithRoles(...UserRole::cases());
        $this->actAs($user);
        $lesson = $this->lessons(Course::factory()->published()->for($user, 'instructor')->create(), 1)[0];

        $this->assertApiError($this->complete($lesson), 403, 'enrollment_required');
    }

    public function test_guests_have_no_access(): void
    {
        $this->assertNoAccess(LessonProgress::factory()->create(), 401, 'unauthenticated');
    }

    #[DataProvider('otherRoles')]
    public function test_only_students_have_access(UserRole ...$roles): void
    {
        $user = $this->userWithRoles(...$roles);
        $this->actAs($user);

        // An enrollment from before the role was lost does not help.
        $this->assertNoAccess(
            LessonProgress::factory()->for(Enrollment::factory()->for($user))->create(), 403, 'forbidden',
        );
    }

    public static function otherRoles(): array
    {
        return [
            'no role' => [],
            'instructor' => [UserRole::Instructor],
            'admin' => [UserRole::Admin],
        ];
    }

    public function test_a_missing_lesson_is_reported(): void
    {
        $this->actAsStudent();

        foreach (['999999', 'first'] as $id) {
            foreach (['PUT', 'DELETE'] as $method) {
                $this->assertApiError($this->spa($method, "/api/v1/lessons/{$id}/completion"), 404, 'not_found');
            }
        }
    }

    public function test_a_bigger_course_does_not_mean_more_queries(): void
    {
        [$enrollment, $lessons] = $this->enrolledStudent(3);
        $count = function (Lesson $lesson): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->complete($lesson)->assertOk();

            return count(DB::getQueryLog());
        };

        $before = $count($lessons[0]);
        $this->lessons($enrollment->course, 10);
        Enrollment::factory()->count(5)->for($enrollment->course)->create();

        $this->assertSame($before, $count($lessons[1]));
    }

    /**
     * The role is checked first, whether or not the lesson exists.
     */
    private function assertNoAccess(LessonProgress $record, int $status, string $code): void
    {
        $open = $this->lessons($record->enrollment->course, 1)[0];

        foreach ([$record->lesson_id, $open->id, 999999] as $id) {
            foreach (['PUT', 'DELETE'] as $method) {
                $this->assertApiError($this->spa($method, "/api/v1/lessons/{$id}/completion"), $status, $code);
            }
        }

        $this->assertTrue(LessonProgress::sole()->is($record));
    }

    private function assertProgress(
        TestResponse $response, int $completed, int $total, int $percentage, ?string $completedAt,
    ): void {
        $response->assertOk();

        $this->assertSame([
            'completed_lessons' => $completed, 'total_lessons' => $total, 'percentage' => $percentage,
        ], $response->json('data.enrollment.progress'));
        $this->assertSame($completedAt, $response->json('data.enrollment.completed_at'));
    }

    private function complete(Lesson $lesson, array $data = []): TestResponse
    {
        return $this->spa('PUT', "/api/v1/lessons/{$lesson->id}/completion", $data);
    }

    private function undo(Lesson $lesson): TestResponse
    {
        return $this->spa('DELETE', "/api/v1/lessons/{$lesson->id}/completion");
    }

    private function actAsStudent(): User
    {
        $student = $this->userWithRoles(UserRole::Student);
        $this->actAs($student);

        return $student;
    }

    /**
     * @return array{Enrollment, Collection<int, Lesson>}
     */
    private function enrolledStudent(int $lessons, ?Course $course = null): array
    {
        $enrollment = Enrollment::factory()->for($this->actAsStudent())
            ->for($course ?? Course::factory()->published()->create())->create();

        return [$enrollment, $this->lessons($enrollment->course, $lessons)];
    }

    /**
     * @return Collection<int, Lesson>
     */
    private function lessons(Course $course, int $count, bool $preview = false): Collection
    {
        return Lesson::factory()->count($count)
            ->for(Section::factory()->for($course))
            ->create(['is_preview' => $preview]);
    }
}
