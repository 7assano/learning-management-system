<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Exceptions\ApiException;
use App\Models\Course;
use App\Models\User;
use App\Repositories\CourseRepository;
use App\Repositories\LessonRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The only place that changes the status of a course: draft, published,
 * archived, and published again. Asking for the current status changes nothing.
 */
class CourseStatusService
{
    public function __construct(
        private readonly CourseRepository $courses,
        private readonly LessonRepository $lessons,
    ) {}

    /**
     * Publish a draft. Only restore() brings an archived course back.
     *
     * @throws ApiException when the course is archived or has no lessons
     */
    public function publish(User $actor, Course $course): Course
    {
        return $this->change('publish', $actor, $course, CourseStatus::Draft, CourseStatus::Published);
    }

    /**
     * @throws ApiException when the course is a draft
     */
    public function archive(User $actor, Course $course): Course
    {
        return $this->change('archive', $actor, $course, CourseStatus::Published, CourseStatus::Archived);
    }

    /**
     * @throws ApiException when the course is a draft or has no lessons
     */
    public function restore(User $actor, Course $course): Course
    {
        return $this->change('restore', $actor, $course, CourseStatus::Archived, CourseStatus::Published);
    }

    private function change(string $action, User $actor, Course $course, CourseStatus $from, CourseStatus $to): Course
    {
        return DB::transaction(function () use ($action, $actor, $course, $from, $to): Course {
            // Check only now: another request may have changed the course while this one waited.
            $course = $this->courses->lock($course->id);

            if ($course->status === $to) {
                return $course;
            }

            if ($course->status !== $from) {
                throw ApiException::courseStatusConflict($course->status);
            }

            if ($to === CourseStatus::Published && $this->lessons->countIn($course) === 0) {
                throw ApiException::courseNeedsLesson();
            }

            $this->courses->setStatus($course, $to);

            // The table does not say who changed the status, so the log does.
            DB::afterCommit(fn () => Log::info('Course status changed.', [
                'action' => $action,
                'actor_id' => $actor->id,
                'course_id' => $course->id,
                'from' => $from->value,
                'to' => $to->value,
            ]));

            return $course;
        });
    }
}
