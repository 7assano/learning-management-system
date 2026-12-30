<?php

namespace Tests\Feature\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\User;
use App\Services\EnrollmentService;
use App\Services\LessonCompletionService;
use App\Services\LessonService;
use App\Services\SectionService;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Auth\AuthTestCase;

/**
 * Checking again whether courses are complete, after lessons are deleted and
 * when students come back.
 *
 * The course has two sections. The first has lessons 0 and 1, the second has 2 and 3.
 */
class CourseCompletionTest extends AuthTestCase
{
    private Course $course;

    /** @var list<Lesson> */
    private array $lessons = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->course = Course::factory()->published()
            ->for($this->userWithRoles(UserRole::Instructor), 'instructor')->create();

        foreach (range(1, 2) as $position) {
            $section = Section::factory()->for($this->course)->create(['position' => $position]);
            array_push($this->lessons, ...Lesson::factory()->count(2)->for($section)
                ->sequence(['position' => 1], ['position' => 2])->create());
        }
    }

    #[DataProvider('openCourses')]
    public function test_deleting_a_lesson_completes_the_course_for_those_who_had_only_that_one_left(string $status): void
    {
        $this->course->forceFill(['status' => $status])->save();
        $date = now()->subMonth();
        $ready = $this->enrollment([0, 1, 2]);
        $everything = $this->enrollment([0, 1, 2, 3], ['completed_at' => $date]);
        $before = $this->enrollment([0, 1, 2], ['completed_at' => $date]);
        $lower = $this->enrollment([0], ['completed_at' => $date]);
        $behind = $this->enrollment([0, 1]);
        $other = $this->enrollment([0, 1, 3]);
        $none = $this->enrollment([]);
        $cancelled = $this->enrollment([0, 1, 2], ['status' => EnrollmentStatus::Cancelled]);
        $elsewhere = LessonProgress::factory()->create()->enrollment;

        $this->actAs($this->course->instructor);
        $this->spa('DELETE', "/api/v1/instructor/lessons/{$this->lessons[3]->id}")->assertNoContent();

        $this->assertEquals(now(), $ready->fresh()->completed_at);

        // Dates that were already there stay, whatever the progress is.
        foreach ([$everything, $before, $lower] as $enrollment) {
            $this->assertEquals($date, $enrollment->fresh()->completed_at);
        }

        foreach ([$behind, $other, $none, $cancelled, $elsewhere] as $enrollment) {
            $this->assertNull($enrollment->fresh()->completed_at);
        }

        // Only the progress of the deleted lesson is gone.
        $this->assertSame(3, $everything->progress()->count());
        $this->assertSame(2, $other->progress()->count());
        $this->assertSame(3, $cancelled->progress()->count());
    }

    public static function openCourses(): array
    {
        return ['published' => ['published'], 'archived' => ['archived']];
    }

    public function test_deleting_a_section_completes_the_course_for_those_who_had_only_its_lessons_left(): void
    {
        $date = now()->subMonth();
        $ready = $this->enrollment([0, 1]);
        $partly = $this->enrollment([0, 1, 2]);
        $before = $this->enrollment([0, 1], ['completed_at' => $date]);
        $behind = $this->enrollment([0, 2, 3]);
        $cancelled = $this->enrollment([0, 1], ['status' => EnrollmentStatus::Cancelled]);

        $this->actAs($this->course->instructor);
        $this->spa('DELETE', "/api/v1/instructor/sections/{$this->lessons[2]->section_id}")->assertNoContent();

        $this->assertEquals(now(), $ready->fresh()->completed_at);
        $this->assertEquals(now(), $partly->fresh()->completed_at);
        $this->assertEquals($date, $before->fresh()->completed_at);
        $this->assertNull($behind->fresh()->completed_at);
        $this->assertNull($cancelled->fresh()->completed_at);
        $this->assertSame(1, $behind->progress()->count());
    }

    public function test_a_refused_deletion_changes_nothing(): void
    {
        $enrollment = $this->enrollment([]);
        foreach ([1, 2, 3] as $index) {
            $this->lessons[$index]->delete();
        }
        LessonProgress::factory()->for($enrollment)->for($this->lessons[0])->create();

        $this->actAs($this->course->instructor);
        foreach (["lessons/{$this->lessons[0]->id}", "sections/{$this->lessons[0]->section_id}"] as $path) {
            $this->assertApiError($this->spa('DELETE', "/api/v1/instructor/{$path}"), 409, 'course_needs_lesson');
        }

        $this->assertDatabaseCount('lesson_progress', 1);
        $this->assertNull($enrollment->fresh()->completed_at);
    }

    /**
     * @param  list<int>  $completed
     */
    #[DataProvider('returns')]
    public function test_coming_back_checks_the_current_lessons(
        array $completed, bool $hasDate, bool $expectsDate, int $percentage,
    ): void {
        $date = now()->subMonth();
        $student = $this->userWithRoles(UserRole::Student);
        $enrollment = $this->enrollment($completed, [
            'user_id' => $student->id,
            'status' => EnrollmentStatus::Cancelled,
            'completed_at' => $hasDate ? $date : null,
        ]);
        app(LessonService::class)->delete($this->lessons[3]);
        $this->assertEquals($hasDate ? $date : null, $enrollment->fresh()->completed_at);

        $expected = $hasDate ? $date : ($expectsDate ? now() : null);
        $this->actAs($student);
        $url = "/api/v1/courses/{$this->course->slug}/enrollment";
        $this->spa('POST', $url)->assertOk()
            ->assertJsonPath('data.completed_at', $expected?->toJSON())
            ->assertJsonPath('data.progress', [
                'completed_lessons' => count($completed), 'total_lessons' => 3, 'percentage' => $percentage,
            ]);
        $this->assertEquals($expected, $enrollment->fresh()->completed_at);

        // Leaving and coming back later does not move the date.
        $this->travel(1)->minutes();
        $this->spa('DELETE', $url)->assertNoContent();
        $this->spa('POST', $url)->assertOk()->assertJsonPath('data.completed_at', $expected?->toJSON());
    }

    public static function returns(): array
    {
        return [
            'all current lessons, no date' => [[0, 1, 2], false, true, 100],
            'all current lessons, with a date' => [[0, 1, 2], true, true, 100],
            'some lessons, no date' => [[0, 1], false, false, 66],
            'some lessons, with a date' => [[0, 1], true, true, 66],
            'no lessons' => [[], false, false, 0],
        ];
    }

    #[DataProvider('changes')]
    public function test_nothing_is_saved_when_recording_the_completion_fails(string $change): void
    {
        $status = $change === 'come back' ? EnrollmentStatus::Cancelled : EnrollmentStatus::Active;
        $enrollment = $this->enrollment([0, 1], ['status' => $status]);

        // Leaves only what the change needs to complete the course.
        if ($change === 'come back') {
            $this->lessons[2]->section->delete();
        } elseif ($change !== 'delete a section') {
            $this->lessons[3]->delete();
        }
        $tables = fn (): array => array_map(
            fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(),
            ['sections', 'lessons', 'enrollments', 'lesson_progress'],
        );
        $before = $tables();

        DB::beforeExecuting(function (string $sql): void {
            if (preg_match('/^update .enrollments. set .*completed_at/', $sql)) {
                throw new RuntimeException('Refused by the test.');
            }
        });

        $this->assertThrows($this->change($change, $enrollment), RuntimeException::class, 'Refused by the test.');

        $this->assertEquals($before, $tables());
    }

    public static function changes(): array
    {
        return [
            'complete' => ['complete'],
            'delete a lesson' => ['delete a lesson'],
            'delete a section' => ['delete a section'],
            'come back' => ['come back'],
        ];
    }

    private function change(string $change, Enrollment $enrollment): Closure
    {
        return match ($change) {
            'complete' => fn () => app(LessonCompletionService::class)->complete($enrollment->user, $this->lessons[2]),
            'delete a lesson' => fn () => app(LessonService::class)->delete($this->lessons[2]),
            'delete a section' => fn () => app(SectionService::class)->delete($this->lessons[2]->section),
            'come back' => fn () => app(EnrollmentService::class)->enroll($enrollment->user, $this->course),
        };
    }

    public function test_more_students_do_not_mean_more_queries(): void
    {
        $this->enrollment([0, 1, 2, 3]);
        $count = function (Lesson $lesson): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(LessonService::class)->delete($lesson);

            return count(DB::getQueryLog());
        };

        $before = $count($this->lessons[3]);
        $students = array_map(fn () => $this->enrollment([0, 2]), range(1, 10));

        // Also the second lesson of its section, so only the students differ.
        $this->assertSame($before, $count($this->lessons[1]));
        foreach ($students as $enrollment) {
            $this->assertNotNull($enrollment->fresh()->completed_at);
        }
    }

    /**
     * @param  list<int>  $completed  Indexes in $this->lessons.
     * @param  array<string, mixed>  $attributes
     */
    private function enrollment(array $completed, array $attributes = []): Enrollment
    {
        $enrollment = Enrollment::factory()->for($this->course)
            ->create(['user_id' => User::factory(), ...$attributes]);

        foreach ($completed as $index) {
            LessonProgress::factory()->for($enrollment)->for($this->lessons[$index])->create();
        }

        return $enrollment;
    }
}
