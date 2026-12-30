<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Course;
use App\Models\User;
use App\Repositories\CourseRepository;
use App\Support\ValidationMessage;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes to an existing course lock its row first, so they happen one after another.
 */
class CourseService
{
    private const INTEGRITY_VIOLATION = '23000';

    public function __construct(private readonly CourseRepository $courses) {}

    /**
     * @param  array{title: string, slug: string, category_id: int, description?: ?string}  $attributes
     *
     * @throws ValidationException when the slug is taken or the category is gone
     */
    public function create(User $instructor, array $attributes): Course
    {
        return $this->rejectConflicts(fn (): Course => $this->courses->create($instructor, $attributes));
    }

    /**
     * @param  array{title?: string, slug?: string, category_id?: int, description?: ?string}  $changes
     *
     * @throws ApiException when the slug of a course that was ever published would change
     * @throws ValidationException when the slug is taken or the category is gone
     */
    public function update(Course $course, array $changes): Course
    {
        return $this->rejectConflicts(fn (): Course => DB::transaction(function () use ($course, $changes): Course {
            $course = $this->courses->lock($course->id);

            // Check only now: the course may have been published while this request waited.
            if ($course->published_at !== null && ($changes['slug'] ?? $course->slug) !== $course->slug) {
                throw ApiException::courseSlugLocked();
            }

            $this->courses->update($course, $changes);

            return $course;
        }));
    }

    /**
     * @throws ApiException when the course has any enrollment, even a cancelled one
     */
    public function delete(Course $course): void
    {
        try {
            DB::transaction(fn () => $this->courses->delete($this->courses->lock($course->id)));
        } catch (QueryException $e) {
            // Only the foreign key of enrollments can refuse this.
            throw $e->getCode() === self::INTEGRITY_VIOLATION ? ApiException::courseHasEnrollments() : $e;
        }
    }

    /**
     * Another request may take the slug or delete the category after they were validated.
     *
     * @param  Closure(): Course  $save
     */
    private function rejectConflicts(Closure $save): Course
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'slug' => ValidationMessage::for('unique', 'slug'),
            ]);
        } catch (QueryException $e) {
            throw $e->getCode() === self::INTEGRITY_VIOLATION
                ? ValidationException::withMessages([
                    'category_id' => ValidationMessage::for('exists', 'category_id'),
                ])
                : $e;
        }
    }
}
