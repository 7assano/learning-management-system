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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

/**
 * Enrolling and cancelling.
 */
class EnrollmentTest extends AuthTestCase
{
    public function test_a_student_enrolls_in_a_published_course(): void
    {
        $this->freezeSecond();
        $student = $this->actAsStudent();
        $course = Course::factory()->published()->create();
        Lesson::factory()->count(2)->for(Section::factory()->for($course))->create();
        $other = User::factory()->create();

        // Nothing in the body matters, least of all who enrolls.
        $response = $this->spa('POST', $this->url($course), [
            'user_id' => $other->id, 'status' => 'cancelled', 'completed_at' => '2020-01-01',
        ]);

        $enrollment = Enrollment::sole();
        $response->assertCreated()->assertExactJson(['data' => [
            'id' => $enrollment->id,
            'status' => 'active',
            'enrolled_at' => now()->toJSON(),
            'completed_at' => null,
            'progress' => ['completed_lessons' => 0, 'total_lessons' => 2, 'percentage' => 0],
            'course' => [
                'id' => $course->id, 'title' => $course->title, 'slug' => $course->slug, 'status' => 'published',
            ],
        ]]);
        $this->assertSame($student->id, $enrollment->user_id);
        $this->assertSame($course->id, $enrollment->course_id);
    }

    /**
     * @param  int  $expected  The response status. After 404, nothing changes.
     */
    #[DataProvider('enrollCases')]
    public function test_enrolling_follows_the_course_and_the_existing_enrollment(
        CourseStatus $status, ?EnrollmentStatus $existing, int $expected,
    ): void {
        $student = $this->actAsStudent();
        $course = $this->course($status);
        $enrollment = $existing === null ? null : Enrollment::factory()->for($student)->for($course)->create([
            'status' => $existing,
            'enrolled_at' => now()->subYear()->startOfSecond(),
            'completed_at' => now()->subMonth()->startOfSecond(),
        ]);

        $response = $this->spa('POST', $this->url($course));

        $expected === 404
            ? $this->assertApiError($response, 404, 'not_found')
            : $response->assertStatus($expected)
                ->assertJsonPath('data.status', 'active')
                ->assertJsonPath('data.course.status', $status->value);

        $this->assertDatabaseCount('enrollments', $existing === null && $expected === 404 ? 0 : 1);

        if ($enrollment !== null) {
            $current = $enrollment->fresh();
            $this->assertSame($expected === 404 ? $existing : EnrollmentStatus::Active, $current->status);
            $this->assertEquals($enrollment->enrolled_at, $current->enrolled_at);
            $this->assertEquals($enrollment->completed_at, $current->completed_at);
        }
    }

    public static function enrollCases(): array
    {
        [$active, $cancelled] = [EnrollmentStatus::Active, EnrollmentStatus::Cancelled];

        return [
            'draft' => [CourseStatus::Draft, null, 404],
            'published, new' => [CourseStatus::Published, null, 201],
            'published, active' => [CourseStatus::Published, $active, 200],
            'published, cancelled' => [CourseStatus::Published, $cancelled, 200],
            'archived, new' => [CourseStatus::Archived, null, 404],
            'archived, active' => [CourseStatus::Archived, $active, 200],
            'archived, cancelled' => [CourseStatus::Archived, $cancelled, 404],
        ];
    }

    public function test_leaving_and_coming_back_keeps_the_enrollment_and_progress(): void
    {
        $student = $this->actAsStudent();
        $enrollment = Enrollment::factory()->for($student)->create();
        $progress = LessonProgress::factory()->for($enrollment)->create();
        $url = $this->url($enrollment->course);

        $this->spa('DELETE', $url)->assertNoContent();
        $this->assertSame(EnrollmentStatus::Cancelled, $enrollment->fresh()->status);
        $this->assertModelExists($progress);

        $this->spa('DELETE', $url)->assertNoContent();
        $this->assertSame(EnrollmentStatus::Cancelled, $enrollment->fresh()->status);

        $this->spa('POST', $url)->assertOk()
            ->assertJsonPath('data.id', $enrollment->id)
            ->assertJsonPath('data.progress.completed_lessons', 1);
        $this->assertSame(EnrollmentStatus::Active, $enrollment->fresh()->status);
        $this->assertModelExists($progress);
    }

    public function test_enrolling_opens_the_lessons_and_cancelling_closes_them(): void
    {
        $this->actAsStudent();
        $course = Course::factory()->published()->create();
        $lesson = Lesson::factory()->for(Section::factory()->for($course))->create();
        $read = fn () => $this->spa('GET', "/api/v1/lessons/{$lesson->id}");

        $this->assertApiError($read(), 403, 'enrollment_required');
        $this->spa('POST', $this->url($course))->assertCreated();
        $read()->assertOk();
        $this->spa('DELETE', $this->url($course))->assertNoContent();
        $this->assertApiError($read(), 403, 'enrollment_required');
    }

    public function test_a_student_can_leave_an_archived_course_but_not_come_back(): void
    {
        $enrollment = Enrollment::factory()->for($this->actAsStudent())
            ->for(Course::factory()->archived())->create();

        $this->spa('DELETE', $this->url($enrollment->course))->assertNoContent();
        $this->assertApiError($this->spa('POST', $this->url($enrollment->course)), 404, 'not_found');

        $this->assertSame(EnrollmentStatus::Cancelled, $enrollment->fresh()->status);
    }

    #[DataProvider('statuses')]
    public function test_a_student_who_never_enrolled_cannot_cancel(CourseStatus $status): void
    {
        $this->actAsStudent();
        $course = $this->course($status);
        $other = Enrollment::factory()->for($course)->create();

        $this->assertApiError($this->spa('DELETE', $this->url($course)), 404, 'not_found');

        $this->assertSame(EnrollmentStatus::Active, $other->fresh()->status);
    }

    #[DataProvider('statuses')]
    public function test_instructors_cannot_enroll_in_their_own_courses(CourseStatus $status): void
    {
        $user = $this->userWithRoles(UserRole::Instructor, UserRole::Student);
        $this->actAs($user);
        $own = $this->course($status, $user);

        $response = $this->spa('POST', $this->url($own));

        // An unpublished course is closed to enrollment for everyone.
        $status === CourseStatus::Published
            ? $this->assertApiError($response, 409, 'own_course')
            : $this->assertApiError($response, 404, 'not_found');
        $this->assertDatabaseCount('enrollments', 0);
    }

    public static function statuses(): array
    {
        return [
            'draft' => [CourseStatus::Draft],
            'published' => [CourseStatus::Published],
            'archived' => [CourseStatus::Archived],
        ];
    }

    public function test_instructors_who_are_students_can_enroll_in_other_courses(): void
    {
        $this->actAs($this->userWithRoles(UserRole::Instructor, UserRole::Student));

        $this->spa('POST', $this->url(Course::factory()->published()->create()))->assertCreated();
    }

    public function test_guests_have_no_access(): void
    {
        $this->assertNoAccess(Enrollment::factory()->create(), 401, 'unauthenticated');
    }

    #[DataProvider('otherRoles')]
    public function test_only_students_have_access(UserRole ...$roles): void
    {
        $user = $this->userWithRoles(...$roles);
        $this->actAs($user);

        // An enrollment from before the role was lost does not help.
        $this->assertNoAccess(Enrollment::factory()->for($user)->create(), 403, 'forbidden');
    }

    public static function otherRoles(): array
    {
        return [
            'no role' => [],
            'instructor' => [UserRole::Instructor],
            'admin' => [UserRole::Admin],
        ];
    }

    public function test_a_missing_course_is_reported(): void
    {
        $this->actAsStudent();

        $this->assertApiError($this->spa('POST', '/api/v1/courses/missing/enrollment'), 404, 'not_found');
        $this->assertApiError($this->spa('DELETE', '/api/v1/courses/missing/enrollment'), 404, 'not_found');
    }

    /**
     * The role is checked first, whether or not the course exists.
     */
    private function assertNoAccess(Enrollment $enrollment, int $status, string $code): void
    {
        $open = Course::factory()->published()->create();

        foreach ([$enrollment->course->slug, $open->slug, 'missing'] as $slug) {
            foreach (['POST', 'DELETE'] as $method) {
                $this->assertApiError($this->spa($method, "/api/v1/courses/{$slug}/enrollment"), $status, $code);
            }
        }

        $this->assertDatabaseCount('enrollments', 1);
        $this->assertSame(EnrollmentStatus::Active, $enrollment->fresh()->status);
    }

    private function actAsStudent(): User
    {
        $student = $this->userWithRoles(UserRole::Student);
        $this->actAs($student);

        return $student;
    }

    private function course(CourseStatus $status, ?User $instructor = null): Course
    {
        return Course::factory()->for($instructor ?? User::factory(), 'instructor')->create([
            'status' => $status,
            'published_at' => $status === CourseStatus::Draft ? null : now(),
        ]);
    }

    private function url(Course $course): string
    {
        return "/api/v1/courses/{$course->slug}/enrollment";
    }
}
