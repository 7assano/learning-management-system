<?php

namespace Tests\Feature\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Services\CourseStatusService;
use App\Services\EnrollmentService;
use App\Services\LessonCompletionService;
use App\Services\LessonService;
use Tests\Support\CourseConcurrencyTestCase;

class LessonCompletionConcurrencyTest extends CourseConcurrencyTestCase
{
    private Enrollment $enrollment;

    private Lesson $first;

    private Lesson $last;

    private LessonCompletionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enrollment = Enrollment::factory()->create();
        [$this->first, $this->last] = Lesson::factory()->count(2)
            ->for(Section::factory()->for($this->enrollment->course))->create();
        $this->service = app(LessonCompletionService::class);
    }

    public function test_completing_a_lesson_twice_at_once_saves_it_once(): void
    {
        $answer = $this->race(fn () => $this->complete($this->first), 'complete', $this->values($this->first));

        $this->assertSame('done', $answer);
        $this->assertSame($this->first->id, LessonProgress::sole()->lesson_id);
        $this->assertNull($this->enrollment->fresh()->completed_at);
    }

    public function test_completing_the_last_two_lessons_at_once_completes_the_course(): void
    {
        $answer = $this->race(fn () => $this->complete($this->first), 'complete', $this->values($this->last));

        $this->assertSame('done', $answer);
        $this->assertDatabaseCount('lesson_progress', 2);
        $this->assertNotNull($this->enrollment->fresh()->completed_at);
    }

    public function test_two_students_can_complete_a_lesson_at_once(): void
    {
        $other = Enrollment::factory()->for($this->enrollment->course)->create();

        $answer = $this->race(
            fn () => $this->service->complete($other->user, $this->first),
            'complete', $this->values($this->first),
        );

        $this->assertSame('done', $answer);
        $this->assertSame(1, $other->progress()->count());
        $this->assertSame(1, $this->enrollment->progress()->count());
    }

    public function test_undoing_after_completing_removes_it(): void
    {
        $answer = $this->race(fn () => $this->complete($this->first), 'undo', $this->values($this->first));

        $this->assertSame('done', $answer);
        $this->assertDatabaseCount('lesson_progress', 0);
    }

    public function test_completing_after_undoing_saves_it_again(): void
    {
        $this->complete($this->first);

        $answer = $this->race(
            fn () => $this->service->undo($this->enrollment->user, $this->first),
            'complete', $this->values($this->first),
        );

        $this->assertSame('done', $answer);
        $this->assertDatabaseCount('lesson_progress', 1);
    }

    public function test_a_lesson_that_was_deleted_first_cannot_be_completed(): void
    {
        $answer = $this->race(
            fn () => app(LessonService::class)->delete($this->first),
            'complete', $this->values($this->first),
        );

        $this->assertSame('not_found', $answer);
        $this->assertDatabaseCount('lesson_progress', 0);
    }

    public function test_a_lesson_that_was_completed_first_can_be_deleted(): void
    {
        $answer = $this->race(
            fn () => $this->complete($this->first), 'delete-lesson', ['id' => $this->first->id],
        );

        $this->assertSame('done', $answer);
        $this->assertModelMissing($this->first);
        $this->assertDatabaseCount('lesson_progress', 0);
        $this->assertModelExists($this->enrollment);
    }

    public function test_a_lesson_that_was_added_first_keeps_the_course_incomplete(): void
    {
        $this->complete($this->first);

        $answer = $this->race(
            fn () => app(LessonService::class)->add(
                $this->last->section, ['title' => 'New', 'type' => 'text', 'content' => 'Text'],
            ),
            'complete', $this->values($this->last),
        );

        $this->assertSame('done', $answer);
        $this->assertSame(2, $this->enrollment->progress()->count());
        $this->assertNull($this->enrollment->fresh()->completed_at);
    }

    public function test_a_student_who_cancelled_first_cannot_complete_a_lesson(): void
    {
        $answer = $this->race(
            fn () => $this->cancel(),
            'complete', $this->values($this->first),
        );

        $this->assertSame('enrollment_required', $answer);
        $this->assertDatabaseCount('lesson_progress', 0);
    }

    public function test_cancelling_after_completing_keeps_the_progress(): void
    {
        $answer = $this->race(
            fn () => $this->complete($this->first),
            'cancel', $this->courseValues(),
        );

        $this->assertSame('done', $answer);
        $this->assertSame(EnrollmentStatus::Cancelled, $this->enrollment->fresh()->status);
        $this->assertDatabaseCount('lesson_progress', 1);
    }

    public function test_a_lesson_can_be_completed_when_the_course_was_archived_first(): void
    {
        $answer = $this->race(
            fn () => app(CourseStatusService::class)->archive($this->enrollment->user, $this->enrollment->course),
            'complete', $this->values($this->first),
        );

        $this->assertSame('done', $answer);
        $this->assertDatabaseCount('lesson_progress', 1);
    }

    public function test_deleting_the_last_lesson_after_the_others_were_completed_completes_the_course(): void
    {
        $answer = $this->race(
            fn () => $this->complete($this->first), 'delete-lesson', ['id' => $this->last->id],
        );

        $this->assertSame('done', $answer);
        $this->assertNotNull($this->enrollment->fresh()->completed_at);
    }

    public function test_completing_the_others_after_the_last_lesson_was_deleted_completes_the_course(): void
    {
        $answer = $this->race(
            fn () => app(LessonService::class)->delete($this->last),
            'complete', $this->values($this->first),
        );

        $this->assertSame('done', $answer);
        $this->assertNotNull($this->enrollment->fresh()->completed_at);
    }

    public function test_deleting_a_section_after_the_others_were_completed_completes_the_course(): void
    {
        $this->last->section()->associate(Section::factory()->for($this->enrollment->course)->create())->save();

        $answer = $this->race(
            fn () => $this->complete($this->first), 'delete-section', ['id' => $this->last->section_id],
        );

        $this->assertSame('done', $answer);
        $this->assertNotNull($this->enrollment->fresh()->completed_at);
    }

    public function test_deleting_a_lesson_after_undoing_leaves_the_course_incomplete(): void
    {
        $this->complete($this->first);

        $answer = $this->race(
            fn () => $this->service->undo($this->enrollment->user, $this->first),
            'delete-lesson', ['id' => $this->last->id],
        );

        $this->assertSame('done', $answer);
        $this->assertNull($this->enrollment->fresh()->completed_at);
    }

    public function test_coming_back_after_a_lesson_was_deleted_completes_the_course(): void
    {
        $this->complete($this->first);
        $this->cancel();

        $answer = $this->race(
            fn () => app(LessonService::class)->delete($this->last), 'enroll', $this->courseValues(),
        );

        $this->assertSame('done', $answer);
        $this->assertNotNull($this->enrollment->fresh()->completed_at);
    }

    public function test_deleting_a_lesson_after_the_student_came_back_completes_the_course(): void
    {
        $this->complete($this->first);
        $this->cancel();

        $answer = $this->race(
            fn () => app(EnrollmentService::class)->enroll($this->enrollment->user, $this->enrollment->course),
            'delete-lesson', ['id' => $this->last->id],
        );

        $this->assertSame('done', $answer);
        $this->assertNotNull($this->enrollment->fresh()->completed_at);
    }

    public function test_deleting_a_lesson_after_the_student_cancelled_leaves_the_course_incomplete(): void
    {
        $this->complete($this->first);

        $answer = $this->race(fn () => $this->cancel(), 'delete-lesson', ['id' => $this->last->id]);

        $this->assertSame('done', $answer);
        $this->assertNull($this->enrollment->fresh()->completed_at);
    }

    private function cancel(): void
    {
        app(EnrollmentService::class)->cancel($this->enrollment->user, $this->enrollment->course);
    }

    private function complete(Lesson $lesson): void
    {
        $this->service->complete($this->enrollment->user, $lesson);
    }

    /**
     * @return array{id: int, user_id: int}
     */
    private function values(Lesson $lesson): array
    {
        return ['id' => $lesson->id, 'user_id' => $this->enrollment->user_id];
    }

    /**
     * @return array{id: int, user_id: int}
     */
    private function courseValues(): array
    {
        return ['id' => $this->enrollment->course_id, 'user_id' => $this->enrollment->user_id];
    }
}
