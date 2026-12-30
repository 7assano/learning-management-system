<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Repositories\EnrollmentRepository;
use App\Repositories\LessonRepository;
use App\Support\CourseProgress;

/**
 * Records when students first completed a course. A date that is already there
 * never changes. Callers must hold the lock on the course.
 */
class CourseCompletion
{
    public function __construct(
        private readonly EnrollmentRepository $enrollments,
        private readonly LessonRepository $lessons,
    ) {}

    /**
     * Call this after the student completed a lesson or came back.
     */
    public function check(Enrollment $enrollment): CourseProgress
    {
        $progress = $this->enrollments->loadProgress($enrollment)->courseProgress();

        if ($progress->isComplete()) {
            $this->enrollments->markCompleted($enrollment);
        }

        return $progress;
    }

    /**
     * Call this after deleting lessons: the rest may be all that some students
     * had completed. Cancelled enrollments are checked when the student comes back.
     */
    public function checkAll(Course $course): void
    {
        $lessons = $this->lessons->countIn($course);

        if ($lessons > 0) {
            $this->enrollments->markCompletedWith($course, $lessons);
        }
    }
}
