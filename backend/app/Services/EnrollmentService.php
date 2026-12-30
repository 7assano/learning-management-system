<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Exceptions\ApiException;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Repositories\CourseRepository;
use App\Repositories\EnrollmentRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * The only place that adds enrollments or changes their status. Each change
 * locks the course first, so it cannot be archived or deleted meanwhile, and
 * a student cannot enroll in it twice.
 */
class EnrollmentService
{
    public function __construct(
        private readonly CourseRepository $courses,
        private readonly EnrollmentRepository $enrollments,
    ) {}

    /**
     * Enroll, or use a cancelled enrollment again. An active one stays as it is.
     *
     * @throws ModelNotFoundException when the course is not published
     * @throws ApiException when the student teaches the course
     */
    public function enroll(User $student, Course $course): Enrollment
    {
        return DB::transaction(function () use ($student, $course): Enrollment {
            $course = $this->courses->lock($course->id);
            $enrollment = $this->enrollments->find($student, $course);

            // Also in an archived course, which active students can still use.
            if ($enrollment?->status === EnrollmentStatus::Active) {
                return $enrollment->setRelation('course', $course);
            }

            if ($course->status !== CourseStatus::Published) {
                throw (new ModelNotFoundException)->setModel(Course::class, $course->id);
            }

            if ($course->instructor_id === $student->id) {
                throw ApiException::ownCourse();
            }

            if ($enrollment === null) {
                return $this->enrollments->create($student, $course);
            }

            // Keeps the first enrollment date and the progress.
            $this->enrollments->setStatus($enrollment, EnrollmentStatus::Active);

            return $enrollment->setRelation('course', $course);
        });
    }

    /**
     * Keeps the enrollment and its progress. Cancelling again changes nothing.
     *
     * @throws ModelNotFoundException when the student never enrolled
     */
    public function cancel(User $student, Course $course): void
    {
        DB::transaction(function () use ($student, $course): void {
            $course = $this->courses->lock($course->id);
            $enrollment = $this->enrollments->find($student, $course)
                ?? throw (new ModelNotFoundException)->setModel(Enrollment::class);

            $this->enrollments->setStatus($enrollment, EnrollmentStatus::Cancelled);
        });
    }
}
