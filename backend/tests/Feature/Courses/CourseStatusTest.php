<?php

namespace Tests\Feature\Courses;

use App\Enums\CourseStatus;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseStatusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Auth\AuthTestCase;

/**
 * Publishing, archiving and restoring, by instructors and admins.
 */
class CourseStatusTest extends AuthTestCase
{
    private const INSTRUCTOR = '/api/v1/instructor/courses';

    private const ADMIN = '/api/v1/admin/courses';

    private const DRAFT = CourseStatus::Draft;

    private const PUBLISHED = CourseStatus::Published;

    private const ARCHIVED = CourseStatus::Archived;

    /**
     * @param  CourseStatus|null  $result  The new status, or null when the change is refused.
     */
    #[DataProvider('changes')]
    public function test_only_the_planned_changes_are_possible(
        string $url, string $action, CourseStatus $status, ?CourseStatus $result,
    ): void {
        $this->freezeSecond();
        $user = $this->actAsRole($url === self::ADMIN ? UserRole::Admin : UserRole::Instructor);
        $course = $url === self::ADMIN ? $this->course($status) : $this->course($status, $user);
        Log::spy();

        $response = $this->spa('POST', "{$url}/{$course->id}/{$action}");

        if ($result === null) {
            $this->assertApiError($response, 409, 'course_status_conflict')
                ->assertJsonPath('message', "This is not possible while the course is {$status->value}.");
        } else {
            $response->assertOk()
                ->assertJsonPath('data.id', $course->id)
                ->assertJsonPath('data.status', $result->value);
        }

        $changed = $result !== null && $result !== $status;
        $current = $course->fresh();
        $this->assertSame($result ?? $status, $current->status);
        $this->assertEquals(
            $status === self::DRAFT && $changed ? now() : $course->published_at,
            $current->published_at,
        );

        // Only real changes are logged.
        if (! $changed) {
            Log::shouldNotHaveReceived('info');

            return;
        }

        Log::shouldHaveReceived('info')->once()->with('Course status changed.', [
            'action' => $action,
            'actor_id' => $user->id,
            'course_id' => $course->id,
            'from' => $status->value,
            'to' => $result->value,
        ]);
    }

    public static function changes(): array
    {
        return [
            'publish a draft' => [self::INSTRUCTOR, 'publish', self::DRAFT, self::PUBLISHED],
            'publish again' => [self::INSTRUCTOR, 'publish', self::PUBLISHED, self::PUBLISHED],
            'publish an archived course' => [self::INSTRUCTOR, 'publish', self::ARCHIVED, null],
            'archive a draft' => [self::INSTRUCTOR, 'archive', self::DRAFT, null],
            'archive a published course' => [self::INSTRUCTOR, 'archive', self::PUBLISHED, self::ARCHIVED],
            'archive again' => [self::INSTRUCTOR, 'archive', self::ARCHIVED, self::ARCHIVED],
            'admin archives a draft' => [self::ADMIN, 'archive', self::DRAFT, null],
            'admin archives a published course' => [self::ADMIN, 'archive', self::PUBLISHED, self::ARCHIVED],
            'admin archives again' => [self::ADMIN, 'archive', self::ARCHIVED, self::ARCHIVED],
            'admin restores a draft' => [self::ADMIN, 'restore', self::DRAFT, null],
            'admin restores a published course' => [self::ADMIN, 'restore', self::PUBLISHED, self::PUBLISHED],
            'admin restores an archived course' => [self::ADMIN, 'restore', self::ARCHIVED, self::PUBLISHED],
        ];
    }

    public function test_the_first_publication_date_survives_the_whole_cycle(): void
    {
        $user = $this->userWithRoles(UserRole::Instructor, UserRole::Admin);
        $this->actAs($user);
        $course = $this->course(self::DRAFT, $user);

        $date = $this->spa('POST', self::INSTRUCTOR."/{$course->id}/publish")->assertOk()->json('data.published_at');
        $this->travel(1)->minutes();
        $this->spa('POST', self::INSTRUCTOR."/{$course->id}/archive")->assertJsonPath('data.published_at', $date);
        $this->spa('POST', self::ADMIN."/{$course->id}/restore")->assertJsonPath('data.published_at', $date);

        $this->assertNotNull($date);
        $this->assertSame($date, $course->fresh()->published_at->toJSON());
    }

    public function test_a_course_without_lessons_cannot_be_published(): void
    {
        $course = Course::factory()->for($this->actAsRole(UserRole::Instructor), 'instructor')->create();
        Section::factory()->for($course)->create();

        $this->assertApiError($this->spa('POST', self::INSTRUCTOR."/{$course->id}/publish"), 409, 'course_needs_lesson');

        $this->assertSame(self::DRAFT, $course->fresh()->status);
        $this->assertNull($course->fresh()->published_at);
    }

    public function test_a_course_without_lessons_cannot_be_restored(): void
    {
        $this->actAsRole(UserRole::Admin);
        $course = Course::factory()->archived()->create();

        $this->assertApiError($this->spa('POST', self::ADMIN."/{$course->id}/restore"), 409, 'course_needs_lesson');

        $this->assertSame(self::ARCHIVED, $course->fresh()->status);
    }

    public function test_an_admin_can_restore_the_course_of_someone_who_lost_the_role(): void
    {
        $this->actAsRole(UserRole::Admin);
        $course = $this->course(self::ARCHIVED, User::factory()->create());

        $this->spa('POST', self::ADMIN."/{$course->id}/restore")->assertOk();

        $this->assertSame($course->instructor_id, $course->fresh()->instructor_id);
    }

    public function test_a_change_that_is_rolled_back_is_not_logged(): void
    {
        $course = $this->course(self::DRAFT);
        Log::spy();

        try {
            DB::transaction(function () use ($course): void {
                app(CourseStatusService::class)->publish($course->instructor, $course);

                throw new RuntimeException('Something failed later.');
            });
        } catch (RuntimeException) {
        }

        Log::shouldNotHaveReceived('info');
        $this->assertSame(self::DRAFT, $course->fresh()->status);
    }

    #[DataProvider('refusedUsers')]
    public function test_each_route_needs_its_own_role(?UserRole $role, string $url, int $status, string $code): void
    {
        $user = $role === null ? User::factory()->create() : $this->actAsRole($role);

        // Owning the course is not enough.
        $course = $this->course(self::PUBLISHED, $user);
        $actions = $url === self::ADMIN ? ['archive', 'restore'] : ['publish', 'archive'];

        foreach ($actions as $action) {
            foreach ([$course->id, 999999] as $id) {
                $this->assertApiError($this->spa('POST', "{$url}/{$id}/{$action}"), $status, $code);
            }
        }

        $this->assertSame(self::PUBLISHED, $course->fresh()->status);
    }

    public static function refusedUsers(): array
    {
        return [
            'guest, instructor routes' => [null, self::INSTRUCTOR, 401, 'unauthenticated'],
            'guest, admin routes' => [null, self::ADMIN, 401, 'unauthenticated'],
            'student, instructor routes' => [UserRole::Student, self::INSTRUCTOR, 403, 'forbidden'],
            'student, admin routes' => [UserRole::Student, self::ADMIN, 403, 'forbidden'],
            'admin, instructor routes' => [UserRole::Admin, self::INSTRUCTOR, 403, 'forbidden'],
            'instructor, admin routes' => [UserRole::Instructor, self::ADMIN, 403, 'forbidden'],
        ];
    }

    public function test_the_course_of_another_instructor_looks_missing(): void
    {
        // Being an admin too does not open other courses on the instructor routes.
        $this->actAs($this->userWithRoles(UserRole::Instructor, UserRole::Admin));
        $course = $this->course(self::PUBLISHED);

        foreach ([$course->id, 999999] as $id) {
            $this->assertApiError($this->spa('POST', self::INSTRUCTOR."/{$id}/publish"), 404, 'not_found');
            $this->assertApiError($this->spa('POST', self::INSTRUCTOR."/{$id}/archive"), 404, 'not_found');
        }

        $this->assertSame(self::PUBLISHED, $course->fresh()->status);
    }

    public function test_an_admin_gets_404_for_a_missing_course(): void
    {
        $this->actAsRole(UserRole::Admin);

        $this->assertApiError($this->spa('POST', self::ADMIN.'/999999/archive'), 404, 'not_found');
        $this->assertApiError($this->spa('POST', self::ADMIN.'/999999/restore'), 404, 'not_found');
    }

    private function actAsRole(UserRole $role): User
    {
        $user = $this->userWithRoles($role);
        $this->actAs($user);

        return $user;
    }

    private function course(CourseStatus $status, ?User $instructor = null): Course
    {
        $course = Course::factory()->for($instructor ?? User::factory(), 'instructor')->create([
            'status' => $status,
            'published_at' => $status === self::DRAFT ? null : now()->subMonth()->startOfSecond(),
        ]);
        Lesson::factory()->for(Section::factory()->for($course))->create();

        return $course;
    }
}
