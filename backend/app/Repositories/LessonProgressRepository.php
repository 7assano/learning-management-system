<?php

namespace App\Repositories;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The database does not check that the lesson is in the enrolled course.
 * LessonCompletionService does.
 */
class LessonProgressRepository
{
    public function find(Enrollment $enrollment, Lesson $lesson): ?LessonProgress
    {
        return $enrollment->progress()->where('lesson_id', $lesson->id)->first();
    }

    public function create(Enrollment $enrollment, Lesson $lesson): LessonProgress
    {
        $record = new LessonProgress;
        $record->enrollment()->associate($enrollment);
        $record->lesson()->associate($lesson);
        $record->completed_at = now();
        $record->save();

        return $record;
    }

    public function delete(Enrollment $enrollment, Lesson $lesson): void
    {
        $enrollment->progress()->where('lesson_id', $lesson->id)->delete();
    }

    /**
     * Gives each lesson of a loaded outline this enrollment's record, and no other.
     */
    public function loadIntoOutline(Enrollment $enrollment): void
    {
        $enrollment->course->loadMissing(['sections.lessons.progress' => fn (HasMany $progress) => $progress
            ->where('enrollment_id', $enrollment->id)]);
    }
}
