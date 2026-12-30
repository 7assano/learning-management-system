<?php

namespace App\Repositories;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnrollmentRepository
{
    /**
     * The latest first enrollments come first. Coming back does not move one.
     *
     * @return LengthAwarePaginator<int, Enrollment>
     */
    public function paginateFor(User $user, EnrollmentStatus $status, int $perPage): LengthAwarePaginator
    {
        return $user->enrollments()
            ->withCount('progress')
            ->with(['course' => fn (BelongsTo $course) => $course
                ->select(['id', 'title', 'slug', 'status'])
                ->withCount('lessons')])
            ->where('status', $status)
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Cancelled enrollments and those of other users are reported as missing.
     */
    public function findActiveOrFail(User $user, string $id): Enrollment
    {
        return $user->enrollments()
            ->withCount('progress')
            ->with([
                'course' => fn (BelongsTo $course) => $course->withCount('lessons'),
                'course.category',
                'course.instructor:id,name',
            ])
            ->where('status', EnrollmentStatus::Active)
            ->findOrFail($id);
    }

    public function hasActive(User $user, Course $course): bool
    {
        return $user->enrollments()
            ->where('course_id', $course->id)
            ->where('status', EnrollmentStatus::Active)
            ->exists();
    }

    public function find(User $user, Course $course): ?Enrollment
    {
        return $user->enrollments()->where('course_id', $course->id)->first();
    }

    public function create(User $user, Course $course): Enrollment
    {
        $enrollment = new Enrollment;
        $enrollment->user()->associate($user);
        $enrollment->course()->associate($course);
        $enrollment->enrolled_at = now();
        $enrollment->save();

        return $enrollment;
    }

    public function setStatus(Enrollment $enrollment, EnrollmentStatus $status): void
    {
        $enrollment->status = $status;
        $enrollment->save();
    }

    /**
     * Keeps the date of the first completion.
     */
    public function markCompleted(Enrollment $enrollment): void
    {
        $enrollment->completed_at ??= now();
        $enrollment->save();
    }

    /**
     * Marks the active enrollments that have this many completed lessons and no
     * completion date yet.
     */
    public function markCompletedWith(Course $course, int $lessons): void
    {
        $course->enrollments()
            ->where('status', EnrollmentStatus::Active)
            ->whereNull('completed_at')
            ->has('progress', '>=', $lessons)
            ->update(['completed_at' => now()]);
    }

    /**
     * Counts the completed lessons and all lessons, for Enrollment::courseProgress().
     */
    public function loadProgress(Enrollment $enrollment): Enrollment
    {
        $enrollment->loadCount('progress');
        $enrollment->course->loadCount('lessons');

        return $enrollment;
    }
}
