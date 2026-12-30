<?php

namespace Tests\Feature\Enrollments;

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
 * Students viewing their own enrollments.
 */
class MyEnrollmentsTest extends AuthTestCase
{
    private const URL = '/api/v1/me/enrollments';

    /** Reading the session, the user and the roles, and saving the session. */
    private const ACCOUNT_QUERIES = 4;

    public function test_the_list_shows_only_the_students_active_enrollments(): void
    {
        $student = $this->actAsStudent();
        Enrollment::factory()->create();
        Enrollment::factory()->cancelled()->for($student)->create();
        $enrollment = Enrollment::factory()->completed()->for($student)->create();

        $response = $this->spa('GET', self::URL)->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 20);

        // Exactly these fields, so nothing private or long can slip in.
        $this->assertSame([[
            'id' => $enrollment->id,
            'status' => 'active',
            'enrolled_at' => $enrollment->enrolled_at->toJSON(),
            'completed_at' => $enrollment->completed_at->toJSON(),
            'course' => [
                'id' => $enrollment->course->id,
                'title' => $enrollment->course->title,
                'slug' => $enrollment->course->slug,
                'status' => 'published',
            ],
        ]], $response->json('data'));
    }

    public function test_the_list_can_be_filtered_and_paged(): void
    {
        $mine = Enrollment::factory()->for($this->actAsStudent());
        $active = $mine->create();
        $archived = $mine->for(Course::factory()->archived())->create();
        $cancelled = $mine->cancelled()->create();
        $cancelledArchived = $mine->cancelled()->for(Course::factory()->archived())->create();
        Enrollment::factory()->create();
        Enrollment::factory()->cancelled()->create();

        $this->assertSame([$archived->id, $active->id], $this->ids(''));
        $this->assertSame([$archived->id, $active->id], $this->ids('?status='));
        $this->assertSame([$archived->id, $active->id], $this->ids('?status=active'));
        $this->assertSame([$cancelledArchived->id, $cancelled->id], $this->ids('?status=cancelled'));
        $this->assertSame([$cancelled->id], $this->ids('?status=cancelled&per_page=1&page=2'));
        $this->assertSame([], $this->ids('?page=2'));
        $this->assertStringContainsString(
            'status=cancelled',
            $this->spa('GET', self::URL.'?status=cancelled&per_page=1')->json('links.next'),
        );
    }

    public function test_the_list_starts_with_the_latest_enrollment(): void
    {
        $mine = Enrollment::factory()->for($this->actAsStudent());
        $new = $mine->create(['enrolled_at' => now(), 'created_at' => now()->subYear()]);
        [$tiedFirst, $tiedSecond] = $mine->count(2)->create(['enrolled_at' => now()->subDay()]);
        $old = $mine->create(['enrolled_at' => now()->subDays(2)]);
        $order = [$new->id, $tiedSecond->id, $tiedFirst->id, $old->id];

        $this->assertSame($order, $this->ids(''));

        // Leaving and coming back keeps the place.
        $url = "/api/v1/courses/{$old->course->slug}/enrollment";
        $this->spa('DELETE', $url)->assertNoContent();
        $this->spa('POST', $url)->assertOk();
        $this->assertSame($order, $this->ids(''));
    }

    #[DataProvider('invalidListInput')]
    public function test_invalid_list_input_is_refused(string $query, string $field): void
    {
        $this->actAsStudent();

        $this->assertApiError($this->spa('GET', self::URL.$query), 422, 'validation_failed')
            ->assertJsonValidationErrors([$field]);
    }

    public static function invalidListInput(): array
    {
        return [
            'unknown status' => ['?status=completed', 'status'],
            'status as a list' => ['?status[]=active', 'status'],
            'too many per page' => ['?per_page=101', 'per_page'],
            'page zero' => ['?page=0', 'page'],
        ];
    }

    #[DataProvider('openCourses')]
    public function test_the_details_show_the_outline_in_order_without_lesson_content(string $status): void
    {
        $course = Course::factory()->{$status}()->create();
        $second = Section::factory()->for($course)->create(['position' => 2]);
        $first = Section::factory()->for($course)->create(['position' => 1]);
        $b = Lesson::factory()->for($first)->video()->create(['position' => 2, 'content' => 'Secret notes']);
        $a = Lesson::factory()->for($first)->create(['position' => 1]);
        $enrollment = Enrollment::factory()->for($this->actAsStudent())->for($course)->create();

        $response = $this->spa('GET', self::URL."/{$enrollment->id}")->assertOk();

        $lesson = fn (Lesson $lesson): array => [
            'id' => $lesson->id,
            'title' => $lesson->title,
            'type' => $lesson->type->value,
            'duration_seconds' => $lesson->duration_seconds,
            'is_preview' => $lesson->is_preview,
        ];
        $this->assertSame([
            'id' => $enrollment->id,
            'status' => 'active',
            'enrolled_at' => $enrollment->enrolled_at->toJSON(),
            'completed_at' => null,
            'course' => [
                'id' => $course->id,
                'title' => $course->title,
                'slug' => $course->slug,
                'category' => $course->category->only('id', 'name', 'slug'),
                'instructor' => ['name' => $course->instructor->name],
                'published_at' => $course->published_at->toJSON(),
                'description' => $course->description,
                'sections' => [
                    ['id' => $first->id, 'title' => $first->title, 'lessons' => [$lesson($a), $lesson($b)]],
                    ['id' => $second->id, 'title' => $second->title, 'lessons' => []],
                ],
                'status' => $status,
            ],
        ], $response->json('data'));

        foreach ([$a->content, $b->content, $b->video_url, $course->instructor->email] as $private) {
            $this->assertStringNotContainsString($private, json_encode($response->json(), JSON_UNESCAPED_SLASHES));
        }

        // The lessons in the outline can be opened.
        $this->spa('GET', "/api/v1/lessons/{$a->id}")->assertOk();
    }

    #[DataProvider('openCourses')]
    public function test_a_cancelled_enrollment_looks_missing(string $status): void
    {
        $enrollment = Enrollment::factory()->cancelled()->for($this->actAsStudent())
            ->for(Course::factory()->{$status}())->create();

        $this->assertApiError($this->spa('GET', self::URL."/{$enrollment->id}"), 404, 'not_found');
    }

    public static function openCourses(): array
    {
        return ['published' => ['published'], 'archived' => ['archived']];
    }

    public function test_cancelling_closes_the_details_and_coming_back_opens_them(): void
    {
        $enrollment = Enrollment::factory()->for($this->actAsStudent())->create();
        $url = "/api/v1/courses/{$enrollment->course->slug}/enrollment";
        $read = fn () => $this->spa('GET', self::URL."/{$enrollment->id}");

        $read()->assertOk();
        $this->spa('DELETE', $url)->assertNoContent();
        $this->assertApiError($read(), 404, 'not_found');
        $this->spa('POST', $url)->assertOk();
        $read()->assertOk();
    }

    public function test_enrollments_of_others_look_the_same_as_missing_ones(): void
    {
        // Neither teaching the course nor being an admin opens a student's enrollment.
        $user = $this->userWithRoles(...UserRole::cases());
        $this->actAs($user);
        $other = Enrollment::factory()->for(Course::factory()->published()->for($user, 'instructor'))->create();

        $refused = $this->spa('GET', self::URL."/{$other->id}");
        $missing = $this->spa('GET', self::URL.'/'.($other->id + 1000));

        $this->assertApiError($refused, 404, 'not_found');
        $this->assertSame($missing->status(), $refused->status());
        $this->assertSame($missing->json(), $refused->json());

        $this->assertApiError($this->spa('GET', self::URL.'/first'), 404, 'not_found');
        $this->assertSame([], $this->ids(''));
        $this->assertSame([], $this->ids("?user_id={$other->user_id}"));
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

    public function test_more_enrollments_and_lessons_do_not_mean_more_queries(): void
    {
        $student = $this->actAsStudent();
        $enrollment = Enrollment::factory()->for($student)->create();
        $this->addLessons($enrollment->course, 1);
        $details = self::URL."/{$enrollment->id}";

        // The total, the page and the courses.
        $this->assertSame(self::ACCOUNT_QUERIES + 3, $this->countQueries(self::URL));
        // The enrollment, its course, the category, the instructor, the sections and the lessons.
        $this->assertSame(self::ACCOUNT_QUERIES + 6, $this->countQueries($details));

        Enrollment::factory()->count(10)->for($student)->create();
        $this->addLessons($enrollment->course, 5);

        $this->assertSame(self::ACCOUNT_QUERIES + 3, $this->countQueries(self::URL));
        $this->assertSame(self::ACCOUNT_QUERIES + 6, $this->countQueries($details));
    }

    private function addLessons(Course $course, int $sections): void
    {
        Section::factory()->count($sections)->for($course)
            ->has(Lesson::factory()->count($sections))
            ->create();
    }

    private function countQueries(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->spa('GET', $url)->assertOk();

        return count(DB::getQueryLog());
    }

    /**
     * The role is checked first, before the input and whether the enrollment exists.
     */
    private function assertNoAccess(Enrollment $enrollment, int $status, string $code): void
    {
        foreach (['', '?page=0', "/{$enrollment->id}", '/999999'] as $path) {
            $this->assertApiError($this->spa('GET', self::URL.$path), $status, $code);
        }
    }

    private function actAsStudent(): User
    {
        $student = $this->userWithRoles(UserRole::Student);
        $this->actAs($student);

        return $student;
    }

    /**
     * @return list<int>
     */
    private function ids(string $query): array
    {
        return $this->spa('GET', self::URL.$query)->assertOk()->json('data.*.id');
    }
}
