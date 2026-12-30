<?php

namespace Tests\Feature\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Services\CourseStatusService;
use App\Services\EnrollmentService;
use Tests\Support\CourseConcurrencyTestCase;

/**
 * CourseConcurrencyTest and CourseStatusConcurrencyTest cover enrolling while
 * the course is being deleted or archived.
 */
class EnrollmentConcurrencyTest extends CourseConcurrencyTestCase
{
    private User $student;

    private EnrollmentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->create();
        $this->service = app(EnrollmentService::class);
    }

    public function test_enrolling_twice_at_once_creates_one_enrollment(): void
    {
        $course = Course::factory()->published()->create();

        $answer = $this->race(
            fn () => $this->service->enroll($this->student, $course),
            'enroll', $this->values($course),
        );

        $this->assertSame('done', $answer);
        $this->assertSame(EnrollmentStatus::Active, Enrollment::sole()->status);
    }

    public function test_two_students_can_enroll_at_once(): void
    {
        $course = Course::factory()->published()->create();
        $other = User::factory()->create();

        $answer = $this->race(
            fn () => $this->service->enroll($other, $course),
            'enroll', $this->values($course),
        );

        $this->assertSame('done', $answer);
        $this->assertEqualsCanonicalizing([$other->id, $this->student->id], $course->enrollments()->pluck('user_id')->all());
    }

    public function test_enrolling_after_cancelling_uses_the_enrollment_again(): void
    {
        $enrollment = Enrollment::factory()->for($this->student)->create();

        $answer = $this->race(
            fn () => $this->service->cancel($this->student, $enrollment->course),
            'enroll', $this->values($enrollment->course),
        );

        $this->assertSame('done', $answer);
        $this->assertTrue(Enrollment::sole()->is($enrollment));
        $this->assertSame(EnrollmentStatus::Active, $enrollment->fresh()->status);
    }

    public function test_cancelling_after_coming_back_leaves_it_cancelled(): void
    {
        $enrollment = Enrollment::factory()->cancelled()->for($this->student)->create();

        $answer = $this->race(
            fn () => $this->service->enroll($this->student, $enrollment->course),
            'cancel', $this->values($enrollment->course),
        );

        $this->assertSame('done', $answer);
        $this->assertSame(EnrollmentStatus::Cancelled, Enrollment::sole()->status);
    }

    public function test_a_student_cannot_come_back_when_the_course_was_archived_first(): void
    {
        $enrollment = Enrollment::factory()->cancelled()->for($this->student)->create();

        $answer = $this->race(
            fn () => app(CourseStatusService::class)->archive($this->student, $enrollment->course),
            'enroll', $this->values($enrollment->course),
        );

        $this->assertSame('not_found', $answer);
        $this->assertSame(EnrollmentStatus::Cancelled, $enrollment->fresh()->status);
    }

    public function test_a_student_can_enroll_when_the_course_was_restored_first(): void
    {
        $course = Course::factory()->archived()->create();
        Lesson::factory()->for(Section::factory()->for($course))->create();

        $answer = $this->race(
            fn () => app(CourseStatusService::class)->restore($this->student, $course),
            'enroll', $this->values($course),
        );

        $this->assertSame('done', $answer);
        $this->assertDatabaseCount('enrollments', 1);
    }

    public function test_cancelling_first_does_not_let_the_course_be_deleted(): void
    {
        $enrollment = Enrollment::factory()->for($this->student)->create();

        $answer = $this->race(
            fn () => $this->service->cancel($this->student, $enrollment->course),
            'delete', ['id' => $enrollment->course_id],
        );

        $this->assertSame('course_has_enrollments', $answer);
        $this->assertModelExists($enrollment);
    }

    /**
     * @return array{id: int, user_id: int}
     */
    private function values(Course $course): array
    {
        return ['id' => $course->id, 'user_id' => $this->student->id];
    }
}
