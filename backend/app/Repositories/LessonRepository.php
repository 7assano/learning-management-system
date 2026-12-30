<?php

namespace App\Repositories;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;

class LessonRepository
{
    /**
     * A lesson in another instructor's course is reported as missing.
     */
    public function findTaughtByOrFail(User $instructor, string $id): Lesson
    {
        return Lesson::with('section')
            ->whereRelation('section.course', 'instructor_id', $instructor->id)
            ->findOrFail($id);
    }

    public function findOrFail(int $id): Lesson
    {
        return Lesson::with('section')->findOrFail($id);
    }

    public function findWithCourseOrFail(string $id): Lesson
    {
        return Lesson::with('section.course')->findOrFail($id);
    }

    public function save(Lesson $lesson): void
    {
        $lesson->save();
    }

    public function delete(Lesson $lesson): void
    {
        $lesson->delete();
    }

    public function countIn(Course $course): int
    {
        return $course->lessons()->count();
    }
}
