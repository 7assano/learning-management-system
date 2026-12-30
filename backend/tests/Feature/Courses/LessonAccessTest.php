<?php

namespace Tests\Feature\Courses;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

/**
 * Enrolling has no service yet, so these tests create enrollments directly.
 */
class LessonAccessTest extends AuthTestCase
{
    private const URL = '/api/v1/lessons';

    private const CODES = [401 => 'unauthenticated', 403 => 'enrollment_required', 404 => 'not_found'];

    /**
     * @param  list<UserRole>|null  $roles  Null for a guest.
     * @param  array{int, int, int}  $expected  For a draft, a published and an archived course.
     */
    #[DataProvider('users')]
    public function test_access_follows_the_role_enrollment_and_course_status(
        ?array $roles, bool $owns, ?EnrollmentStatus $enrollment, array $expected,
    ): void {
        $user = $this->userWithRoles(...$roles ?? []);

        if ($roles !== null) {
            $this->actAs($user);
        }

        foreach (CourseStatus::cases() as $index => $status) {
            $course = Course::factory()->create([
                'status' => $status,
                'published_at' => $status === CourseStatus::Draft ? null : now(),
                ...($owns ? ['instructor_id' => $user->id] : []),
            ]);

            if ($enrollment !== null) {
                Enrollment::factory()->for($course)->for($user)->create(['status' => $enrollment]);
            }

            foreach ([false, true] as $preview) {
                $lesson = $this->lesson($course, $preview);
                $code = $preview && $status === CourseStatus::Published ? 200 : $expected[$index];
                $response = $this->spa('GET', self::URL."/{$lesson->id}");
                $case = "{$status->value}, ".($preview ? 'preview' : 'other');

                $this->assertSame($code, $response->status(), $case);

                if ($code === 200) {
                    $this->assertSame($lesson->content, $response->json('data.content'), $case);
                } else {
                    $this->assertApiError($response, $code, self::CODES[$code])->assertDontSee($lesson->content);
                }
            }
        }
    }

    public static function users(): array
    {
        $all = [200, 200, 200];
        $enrolled = [404, 200, 200];
        $none = [404, 403, 404];
        $active = EnrollmentStatus::Active;
        $cancelled = EnrollmentStatus::Cancelled;
        [$admin, $instructor, $student] = [UserRole::Admin, UserRole::Instructor, UserRole::Student];

        return [
            'guest' => [null, false, null, [404, 401, 404]],
            'no role' => [[], false, null, $none],
            'student without an enrollment' => [[$student], false, null, $none],
            'student with an active enrollment' => [[$student], false, $active, $enrolled],
            'student with a cancelled enrollment' => [[$student], false, $cancelled, $none],
            'enrolled, but lost the student role' => [[], false, $active, $none],
            'enrolled, but only an instructor now' => [[$instructor], false, $active, $none],
            'instructor of the course' => [[$instructor], true, null, $all],
            'instructor of another course' => [[$instructor], false, null, $none],
            'owner who lost the instructor role' => [[], true, null, $none],
            'owner who is only a student now' => [[$student], true, null, $none],
            'admin' => [[$admin], false, null, $all],
            'instructor and student, enrolled elsewhere' => [[$instructor, $student], false, $active, $enrolled],
            'instructor and student, not enrolled' => [[$instructor, $student], false, null, $none],
            'instructor and student, own course' => [[$instructor, $student], true, null, $all],
            'admin and student with a cancelled enrollment' => [[$admin, $student], false, $cancelled, $all],
        ];
    }

    public function test_a_lesson_shows_its_full_content(): void
    {
        $lesson = Lesson::factory()->video()->preview()
            ->for(Section::factory()->for(Course::factory()->published()))
            ->create(['content' => "    code\n<b>Notes</b>\n"]);

        // A plain request, without cookies or an account.
        $this->getJson(self::URL."/{$lesson->id}")->assertOk()->assertExactJson(['data' => [
            'id' => $lesson->id,
            'section_id' => $lesson->section_id,
            'title' => $lesson->title,
            'type' => 'video',
            'content' => $lesson->content,
            'video_url' => $lesson->video_url,
            'duration_seconds' => $lesson->duration_seconds,
            'is_preview' => true,
        ]]);
    }

    public function test_changes_take_effect_on_the_next_request(): void
    {
        [$student, $enrollment, $lesson] = $this->enrolledStudent();
        $course = $enrollment->course;
        $url = self::URL."/{$lesson->id}";
        $this->spa('GET', $url)->assertOk();

        $enrollment->forceFill(['status' => EnrollmentStatus::Cancelled])->save();
        $this->assertApiError($this->spa('GET', $url), 403, 'enrollment_required');

        $course->forceFill(['status' => CourseStatus::Archived])->save();
        $this->assertApiError($this->spa('GET', $url), 404, 'not_found');

        $enrollment->forceFill(['status' => EnrollmentStatus::Active])->save();
        $this->spa('GET', $url)->assertOk();

        $roles = $student->roles()->pluck('roles.id');
        $student->roles()->detach();
        $this->assertApiError($this->spa('GET', $url), 404, 'not_found');
        $this->assertModelExists($enrollment);

        $student->roles()->attach($roles);
        $this->spa('GET', $url)->assertOk();
    }

    public function test_an_enrollment_opens_only_its_own_course_and_student(): void
    {
        $this->enrolledStudent();
        $other = Enrollment::factory()->create();

        $this->assertApiError(
            $this->spa('GET', self::URL."/{$this->lesson($other->course)->id}"), 403, 'enrollment_required',
        );
    }

    public function test_a_missing_lesson_is_reported(): void
    {
        $this->assertApiError($this->getJson(self::URL.'/999999'), 404, 'not_found');
        $this->assertApiError($this->getJson(self::URL.'/abc'), 404, 'not_found');
    }

    public function test_a_bigger_course_does_not_mean_more_queries(): void
    {
        [, $enrollment, $lesson] = $this->enrolledStudent();
        $count = function () use ($lesson): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->spa('GET', self::URL."/{$lesson->id}")->assertOk();

            return count(DB::getQueryLog());
        };

        $before = $count();
        $preview = Lesson::factory()->count(10)->for($lesson->section)->preview()->create()->last();
        Enrollment::factory()->count(5)->for($enrollment->course)->create();

        $this->assertSame($before, $count());

        // Without an account: the lesson, its section and its course.
        DB::flushQueryLog();
        $this->cookies = [];
        $this->defaultCookies = $this->unencryptedCookies = [];
        $this->getJson(self::URL."/{$preview->id}")->assertOk();
        $this->assertCount(3, DB::getQueryLog());
    }

    /**
     * @return array{User, Enrollment, Lesson}
     */
    private function enrolledStudent(): array
    {
        $student = $this->userWithRoles(UserRole::Student);
        $this->actAs($student);
        $enrollment = Enrollment::factory()->for($student)->create();

        return [$student, $enrollment, $this->lesson($enrollment->course)];
    }

    private function lesson(Course $course, bool $preview = false): Lesson
    {
        return Lesson::factory()->for(Section::factory()->for($course))->create(['is_preview' => $preview]);
    }
}
