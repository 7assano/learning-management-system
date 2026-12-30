<?php

namespace App\Support;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;

/**
 * The state after a student completed a lesson or undid it.
 */
final readonly class LessonCompletion
{
    /**
     * @param  LessonProgress|null  $record  Null when the lesson is not complete.
     */
    public function __construct(
        public Lesson $lesson,
        public ?LessonProgress $record,
        public Enrollment $enrollment,
        public CourseProgress $progress,
    ) {}
}
