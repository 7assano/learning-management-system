<?php

namespace App\Support;

/**
 * How far a student is through the current lessons of a course. Never stored.
 */
final readonly class CourseProgress
{
    public function __construct(
        public int $completedLessons,
        public int $totalLessons,
    ) {}

    /**
     * Rounded down, so 100 always means every lesson. Without lessons it is 0.
     */
    public function percentage(): int
    {
        return $this->totalLessons === 0
            ? 0
            : intdiv($this->completedLessons * 100, $this->totalLessons);
    }

    /**
     * A course without lessons is never complete.
     */
    public function isComplete(): bool
    {
        return $this->totalLessons > 0 && $this->completedLessons >= $this->totalLessons;
    }

    /**
     * @return array{completed_lessons: int, total_lessons: int, percentage: int}
     */
    public function toArray(): array
    {
        return [
            'completed_lessons' => $this->completedLessons,
            'total_lessons' => $this->totalLessons,
            'percentage' => $this->percentage(),
        ];
    }
}
