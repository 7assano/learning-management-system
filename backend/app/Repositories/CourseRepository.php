<?php

namespace App\Repositories;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\User;
use App\Support\LikePattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

class CourseRepository
{
    /**
     * @return LengthAwarePaginator<int, Course>
     */
    public function paginateTaughtBy(User $instructor, ?CourseStatus $status, int $perPage): LengthAwarePaginator
    {
        return $instructor->taughtCourses()
            ->with('category')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Published courses for everyone, without their descriptions, which can be long.
     *
     * @return LengthAwarePaginator<int, Course>
     */
    public function paginatePublished(?string $search, ?string $categorySlug, int $perPage): LengthAwarePaginator
    {
        return Course::query()
            ->select(['id', 'title', 'slug', 'category_id', 'instructor_id', 'published_at'])
            ->with(['category', 'instructor:id,name'])
            ->where('status', CourseStatus::Published)
            ->when($categorySlug !== null, fn (Builder $query) => $query
                ->whereRelation('category', 'slug', $categorySlug))
            ->when($search !== null, fn (Builder $query) => $this->whereTitleContains($query, $search))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Drafts and archived courses are reported as missing.
     */
    public function findPublishedOrFail(string $slug): Course
    {
        return Course::with(['category', 'instructor:id,name'])
            ->where('status', CourseStatus::Published)
            ->where('slug', $slug)
            ->firstOrFail();
    }

    /**
     * Finds a course in any status. The caller decides who may know that it exists.
     */
    public function findBySlugOrFail(string $slug): Course
    {
        return Course::where('slug', $slug)->firstOrFail();
    }

    /**
     * Courses of every instructor, in any status.
     *
     * @return LengthAwarePaginator<int, Course>
     */
    public function paginateAll(?string $search, ?CourseStatus $status, int $perPage): LengthAwarePaginator
    {
        return Course::query()
            ->with(['category', 'instructor'])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== null, fn (Builder $query) => $this->whereTitleContains($query, $search))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findOrFail(string $id): Course
    {
        return Course::with(['category', 'instructor'])->findOrFail($id);
    }

    /**
     * Another instructor's course is reported as missing.
     */
    public function findTaughtByOrFail(User $instructor, string $id): Course
    {
        return $instructor->taughtCourses()->with('category')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $instructor, array $attributes): Course
    {
        return $instructor->taughtCourses()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function update(Course $course, array $changes): void
    {
        $course->update($changes);
    }

    /**
     * Keeps the date of the first publication.
     */
    public function setStatus(Course $course, CourseStatus $status): void
    {
        $course->status = $status;

        if ($status === CourseStatus::Published) {
            $course->published_at ??= now();
        }

        $course->save();
    }

    public function delete(Course $course): void
    {
        $course->delete();
    }

    /**
     * Loads the sections and lessons, without the content of the lessons.
     */
    public function loadOutline(Course $course): Course
    {
        return $course->load(['sections.lessons' => fn (HasMany $lessons) => $lessons
            ->select(['id', 'section_id', 'title', 'type', 'duration_seconds', 'is_preview'])]);
    }

    /**
     * Holds the course's row until the current transaction ends. Everything read
     * after this is up to date, as long as this is the first query of the transaction.
     */
    public function lock(?int $id): Course
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('A course can only be locked inside a transaction.');
        }

        return Course::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    private function whereTitleContains(Builder $query, string $text): Builder
    {
        return $query->whereRaw("title like ? escape '!'", [LikePattern::contains($text)]);
    }
}
