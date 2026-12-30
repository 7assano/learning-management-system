<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Exceptions\ApiException;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use App\Repositories\CourseRepository;
use App\Repositories\EnrollmentRepository;
use App\Repositories\LessonProgressRepository;
use App\Repositories\LessonRepository;
use App\Support\LessonCompletion;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Records which lessons students completed. Each change locks the course first
 * and then reads the lesson and the enrollment again, so the lessons it counts
 * cannot change meanwhile.
 */
class LessonCompletionService
{
    public function __construct(
        private readonly CourseRepository $courses,
        private readonly LessonRepository $lessons,
        private readonly EnrollmentRepository $enrollments,
        private readonly LessonProgressRepository $progress,
        private readonly CourseCompletion $completion,
    ) {}

    /**
     * Completing a lesson again keeps its first date. The last remaining lesson
     * also completes the course.
     *
     * @throws ModelNotFoundException when the student may not know the lesson
     * @throws ApiException when the student is not enrolled in a published course
     */
    public function complete(User $student, Lesson $lesson): LessonCompletion
    {
        return DB::transaction(function () use ($student, $lesson): LessonCompletion {
            [$lesson, $enrollment] = $this->lock($student, $lesson);

            $record = $this->progress->find($enrollment, $lesson)
                ?? $this->progress->create($enrollment, $lesson);

            return new LessonCompletion($lesson, $record, $enrollment, $this->completion->check($enrollment));
        });
    }

    /**
     * Keeps the date on which the course was completed. Undoing again changes nothing.
     *
     * @throws ModelNotFoundException when the student may not know the lesson
     * @throws ApiException when the student is not enrolled in a published course
     */
    public function undo(User $student, Lesson $lesson): LessonCompletion
    {
        return DB::transaction(function () use ($student, $lesson): LessonCompletion {
            [$lesson, $enrollment] = $this->lock($student, $lesson);

            $this->progress->delete($enrollment, $lesson);
            $progress = $this->enrollments->loadProgress($enrollment)->courseProgress();

            return new LessonCompletion($lesson, null, $enrollment, $progress);
        });
    }

    /**
     * @return array{Lesson, Enrollment}
     */
    private function lock(User $student, Lesson $lesson): array
    {
        $course = $this->courses->lock($lesson->section?->course_id);
        $lesson = $this->lessons->findOrFail($lesson->id);

        return [$lesson, $this->activeEnrollment($student, $course)];
    }

    /**
     * Refuses in the same way as reading a lesson does.
     */
    private function activeEnrollment(User $student, Course $course): Enrollment
    {
        $enrollment = $this->enrollments->find($student, $course);

        if ($enrollment?->status === EnrollmentStatus::Active && $course->status !== CourseStatus::Draft) {
            return $enrollment->setRelation('course', $course);
        }

        throw $course->status === CourseStatus::Published
            ? ApiException::enrollmentRequired()
            : (new ModelNotFoundException)->setModel(Lesson::class);
    }
}
