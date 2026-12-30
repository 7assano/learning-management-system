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
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

/**
 * Asking whether the student is enrolled in a course.
 */
class EnrollmentStatusTest extends AuthTestCase
{
    /** Reading the session, the user and the roles, and saving the session. */
    private const ACCOUNT_QUERIES = 4;

    /**
     * @param  int  $expected  The response status.
     */
    #[DataProvider('cases')]
    public function test_the_answer_follows_the_course_and_the_enrollment(
        CourseStatus $status, ?EnrollmentStatus $existing, int $expected,
    ): void {
        $student = $this->signIn(UserRole::Student);
        $course = $this->course($status);
        $lessons = Lesson::factory()->count(3)->for(Section::factory()->for($course))->create();
        $enrollment = $existing === null ? null : Enrollment::factory()->for($student)->for($course)
            ->completed()->create(['status' => $existing, 'enrolled_at' => now()->subYear()]);

        if ($enrollment !== null) {
            LessonProgress::factory()->for($enrollment)->for($lessons[0])->create();
        }

        // Someone else's enrollment must never show.
        $other = Enrollment::factory()->for($course)->create();
        LessonProgress::factory()->for($other)->for($lessons[1])->create();

        $response = $this->read($course->slug);

        if ($expected === 404) {
            $this->assertApiError($response, 404, 'not_found');

            return;
        }

        $response->assertOk()->assertExactJson(['data' => $enrollment === null ? null : [
            'id' => $enrollment->id,
            'status' => $existing->value,
            'enrolled_at' => $enrollment->enrolled_at->toJSON(),
            'completed_at' => $enrollment->completed_at->toJSON(),
            'progress' => ['completed_lessons' => 1, 'total_lessons' => 3, 'percentage' => 33],
            'course' => [
                'id' => $course->id, 'title' => $course->title, 'slug' => $course->slug, 'status' => $status->value,
            ],
        ]]);
    }

    public static function cases(): array
    {
        [$active, $cancelled] = [EnrollmentStatus::Active, EnrollmentStatus::Cancelled];

        return [
            'draft, none' => [CourseStatus::Draft, null, 404],
            'draft, active' => [CourseStatus::Draft, $active, 404],
            'draft, cancelled' => [CourseStatus::Draft, $cancelled, 404],
            'published, none' => [CourseStatus::Published, null, 200],
            'published, active' => [CourseStatus::Published, $active, 200],
            'published, cancelled' => [CourseStatus::Published, $cancelled, 200],
            'archived, none' => [CourseStatus::Archived, null, 404],
            'archived, active' => [CourseStatus::Archived, $active, 200],
            'archived, cancelled' => [CourseStatus::Archived, $cancelled, 200],
        ];
    }

    /**
     * @param  list<UserRole>|null  $roles  Null for a guest.
     */
    #[DataProvider('refusedUsers')]
    public function test_others_learn_nothing_about_the_course(?array $roles, int $status, string $code): void
    {
        $user = $roles === null ? User::factory()->create() : $this->signIn(...$roles);
        $answers = [];

        foreach (CourseStatus::cases() as $courseStatus) {
            // Their own course, one they were enrolled in before, and another one.
            $own = $this->course($courseStatus, $user);
            $enrolled = Enrollment::factory()->for($user)->for($this->course($courseStatus))->create()->course;

            foreach ([$own, $enrolled, $this->course($courseStatus)] as $course) {
                $answers[] = $this->assertApiError($this->read($course->slug), $status, $code)->json();
            }
        }

        $answers[] = $this->assertApiError($this->read('missing'), $status, $code)->json();
        $this->assertCount(1, array_unique($answers, SORT_REGULAR));
    }

    public static function refusedUsers(): array
    {
        return [
            'guest' => [null, 401, 'unauthenticated'],
            'no role' => [[], 403, 'forbidden'],
            'instructor' => [[UserRole::Instructor], 403, 'forbidden'],
            'admin' => [[UserRole::Admin], 403, 'forbidden'],
            'instructor and admin' => [[UserRole::Instructor, UserRole::Admin], 403, 'forbidden'],
        ];
    }

    /**
     * Other roles neither help nor hurt a student.
     */
    #[DataProvider('students')]
    public function test_a_student_can_have_other_roles_too(UserRole ...$roles): void
    {
        $user = $this->signIn(...$roles);

        foreach ([$this->course(CourseStatus::Published), $this->course(CourseStatus::Published, $user)] as $course) {
            $this->read($course->slug)->assertOk()->assertExactJson(['data' => null]);
        }

        foreach ([CourseStatus::Draft, CourseStatus::Archived] as $status) {
            $this->assertApiError($this->read($this->course($status, $user)->slug), 404, 'not_found');
        }

        $enrollment = Enrollment::factory()->for($user)->create();
        $this->read($enrollment->course->slug)->assertOk()->assertJsonPath('data.id', $enrollment->id);
    }

    public static function students(): array
    {
        return [
            'student' => [UserRole::Student],
            'student and instructor' => [UserRole::Student, UserRole::Instructor],
            'student and admin' => [UserRole::Student, UserRole::Admin],
            'every role' => UserRole::cases(),
        ];
    }

    public function test_a_hidden_course_looks_the_same_as_a_missing_one(): void
    {
        $this->signIn(UserRole::Student);
        $missing = $this->assertApiError($this->read('missing'), 404, 'not_found')->json();

        foreach ([CourseStatus::Draft, CourseStatus::Archived] as $status) {
            $this->assertSame($missing, $this->read($this->course($status)->slug)->json());
        }
    }

    #[DataProvider('openCourses')]
    public function test_seeing_a_cancelled_enrollment_does_not_open_its_lessons(
        CourseStatus $status, int $expected, string $code,
    ): void {
        $enrollment = Enrollment::factory()->cancelled()->for($this->signIn(UserRole::Student))
            ->for($this->course($status))->create();
        $lesson = Lesson::factory()->for(Section::factory()->for($enrollment->course))->create();

        $this->read($enrollment->course->slug)->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertApiError($this->spa('GET', "/api/v1/lessons/{$lesson->id}"), $expected, $code);
        $this->assertApiError($this->spa('PUT', "/api/v1/lessons/{$lesson->id}/completion"), $expected, $code);
        $this->assertApiError($this->spa('GET', "/api/v1/me/enrollments/{$enrollment->id}"), 404, 'not_found');
        $this->assertDatabaseCount('lesson_progress', 0);
    }

    public static function openCourses(): array
    {
        return [
            'published' => [CourseStatus::Published, 403, 'enrollment_required'],
            'archived' => [CourseStatus::Archived, 404, 'not_found'],
        ];
    }

    public function test_it_follows_enrolling_and_cancelling(): void
    {
        $this->signIn(UserRole::Student);
        $course = $this->course(CourseStatus::Published);
        $url = "/api/v1/courses/{$course->slug}/enrollment";

        $this->read($course->slug)->assertExactJson(['data' => null]);

        // The same answer as enrolling, so the frontend can use either.
        $enrolled = $this->spa('POST', $url)->assertCreated();
        $this->assertSame($enrolled->json(), $this->read($course->slug)->assertOk()->json());

        $this->spa('DELETE', $url)->assertNoContent();
        $this->read($course->slug)->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_a_bigger_course_does_not_mean_more_queries(): void
    {
        $enrollment = Enrollment::factory()->for($this->signIn(UserRole::Student))->create();
        $section = Section::factory()->for($enrollment->course)->create();
        $count = function () use ($enrollment): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->spa('GET', "/api/v1/courses/{$enrollment->course->slug}/enrollment")->assertOk();

            return count(DB::getQueryLog());
        };

        // The course, the enrollment and the two counts.
        $this->assertSame(self::ACCOUNT_QUERIES + 4, $count());

        foreach (Lesson::factory()->count(10)->for($section)->create() as $lesson) {
            LessonProgress::factory()->for($enrollment)->for($lesson)->create();
        }
        Enrollment::factory()->count(5)->for($enrollment->course)->create();

        $this->assertSame(self::ACCOUNT_QUERIES + 4, $count());
    }

    /**
     * Also checks that asking changes nothing, whatever the answer is.
     */
    private function read(string $slug): TestResponse
    {
        $tables = fn (): array => array_map(
            fn (string $table): array => DB::table($table)
                ->orderBy($table === 'role_user' ? 'user_id' : 'id')->get()->all(),
            ['users', 'role_user', 'categories', 'courses', 'sections', 'lessons', 'enrollments', 'lesson_progress'],
        );
        $before = $tables();

        $response = $this->spa('GET', "/api/v1/courses/{$slug}/enrollment");

        $this->assertEquals($before, $tables());

        return $response;
    }

    private function signIn(UserRole ...$roles): User
    {
        $user = $this->userWithRoles(...$roles);
        $this->actAs($user);

        return $user;
    }

    private function course(CourseStatus $status, ?User $instructor = null): Course
    {
        return Course::factory()->for($instructor ?? User::factory(), 'instructor')->create([
            'status' => $status,
            'published_at' => $status === CourseStatus::Draft ? null : now(),
        ]);
    }
}
