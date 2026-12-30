<?php

namespace App\Repositories;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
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

    public function delete(Course $course): void
    {
        $course->delete();
    }

    /**
     * Reads the course again and holds its row until the current transaction ends.
     */
    public function lock(Course $course): Course
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('A course can only be locked inside a transaction.');
        }

        return Course::whereKey($course->getKey())->lockForUpdate()->firstOrFail();
    }
}
