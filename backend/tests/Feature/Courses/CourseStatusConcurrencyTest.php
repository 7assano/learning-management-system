<?php

namespace Tests\Feature\Courses;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseService;
use App\Services\CourseStatusService;
use App\Services\LessonService;
use Tests\Support\CourseConcurrencyTestCase;

/**
 * Enrolling has no service yet. Its stand-in locks the course first, as the
 * design requires.
 */
class CourseStatusConcurrencyTest extends CourseConcurrencyTestCase
{
    private User $actor;

    private CourseStatusService $status;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actor = User::factory()->create();
        $this->status = app(CourseStatusService::class);
    }

    public function test_the_only_lesson_cannot_be_deleted_when_the_course_was_published_first(): void
    {
        $lesson = $this->onlyLesson(CourseStatus::Draft);

        $answer = $this->race(
            fn () => $this->status->publish($this->actor, $lesson->section->course),
            'delete-lesson', ['id' => $lesson->id],
        );

        $this->assertSame('course_needs_lesson', $answer);
        $this->assertModelExists($lesson);
        $this->assertStatus(CourseStatus::Published, $lesson->section->course);
    }

    public function test_a_course_cannot_be_published_when_its_only_lesson_was_deleted_first(): void
    {
        $lesson = $this->onlyLesson(CourseStatus::Draft);
        $course = $lesson->section->course;

        $answer = $this->race(
            fn () => app(LessonService::class)->delete($lesson),
            'publish', $this->values($course),
        );

        $this->assertSame('course_needs_lesson', $answer);
        $this->assertStatus(CourseStatus::Draft, $course);
        $this->assertNull($course->fresh()->published_at);
    }

    public function test_a_course_cannot_be_published_when_it_was_deleted_first(): void
    {
        $course = $this->course(CourseStatus::Draft);

        $answer = $this->race(
            fn () => app(CourseService::class)->delete($course),
            'publish', $this->values($course),
        );

        $this->assertSame('not_found', $answer);
        $this->assertModelMissing($course);
    }

    public function test_publishing_twice_keeps_the_first_date(): void
    {
        $course = $this->course(CourseStatus::Draft);
        $date = now()->subDay()->startOfSecond();

        // The second request runs with the real date.
        $this->travelTo($date);
        $answer = $this->race(
            fn () => $this->status->publish($this->actor, $course),
            'publish', $this->values($course),
        );

        $this->assertSame('done', $answer);
        $this->assertStatus(CourseStatus::Published, $course);
        $this->assertEquals($date, $course->fresh()->published_at);
    }

    public function test_an_instructor_cannot_publish_when_an_admin_archived_first(): void
    {
        $course = $this->course(CourseStatus::Published);

        $answer = $this->race(
            fn () => $this->status->archive($this->actor, $course),
            'publish', ['id' => $course->id, 'actor_id' => $course->instructor_id],
        );

        $this->assertSame('course_status_conflict', $answer);
        $this->assertStatus(CourseStatus::Archived, $course);
    }

    public function test_archiving_after_restoring_leaves_the_course_archived(): void
    {
        $course = $this->course(CourseStatus::Archived);

        $answer = $this->race(
            fn () => $this->status->restore($this->actor, $course),
            'archive', $this->values($course),
        );

        $this->assertSame('done', $answer);
        $this->assertStatus(CourseStatus::Archived, $course);
        $this->assertEquals($course->published_at, $course->fresh()->published_at);
    }

    public function test_restoring_after_archiving_leaves_the_course_published(): void
    {
        $course = $this->course(CourseStatus::Published);

        $answer = $this->race(
            fn () => $this->status->archive($this->actor, $course),
            'restore', $this->values($course),
        );

        $this->assertSame('done', $answer);
        $this->assertStatus(CourseStatus::Published, $course);
        $this->assertEquals($course->published_at, $course->fresh()->published_at);
    }

    public function test_archiving_waits_for_an_enrollment_and_keeps_it(): void
    {
        $course = $this->course(CourseStatus::Published);

        $answer = $this->race(
            fn () => Enrollment::factory()->for($this->lock($course))->for($this->actor)->create(),
            'archive', $this->values($course),
        );

        $this->assertSame('done', $answer);
        $this->assertStatus(CourseStatus::Archived, $course);
        $this->assertSame(EnrollmentStatus::Active, $course->enrollments()->sole()->status);
    }

    public function test_an_enrollment_that_waited_sees_that_the_course_was_archived(): void
    {
        $course = $this->course(CourseStatus::Published);

        $answer = $this->race(
            fn () => $this->status->archive($this->actor, $course),
            'enroll', ['id' => $course->id, 'user_id' => $this->actor->id],
        );

        $this->assertSame('course_status_conflict', $answer);
        $this->assertDatabaseCount('enrollments', 0);
    }

    private function onlyLesson(CourseStatus $status): Lesson
    {
        return Lesson::factory()->for(Section::factory()->for(Course::factory()->state([
            'status' => $status,
            'published_at' => $status === CourseStatus::Draft ? null : now()->subMonth()->startOfSecond(),
        ])))->create();
    }

    private function course(CourseStatus $status): Course
    {
        return $this->onlyLesson($status)->section->course;
    }

    /**
     * @return array{id: int, actor_id: int}
     */
    private function values(Course $course): array
    {
        return ['id' => $course->id, 'actor_id' => $this->actor->id];
    }

    private function assertStatus(CourseStatus $status, Course $course): void
    {
        $this->assertSame($status, $course->fresh()->status);
    }
}
