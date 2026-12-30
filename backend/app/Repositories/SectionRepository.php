<?php

namespace App\Repositories;

use App\Models\Course;
use App\Models\Section;
use App\Models\User;

class SectionRepository
{
    /**
     * A section in another instructor's course is reported as missing.
     */
    public function findTaughtByOrFail(User $instructor, string $id): Section
    {
        return Section::whereRelation('course', 'instructor_id', $instructor->id)->findOrFail($id);
    }

    public function find(Course $course, int $id): ?Section
    {
        return $course->sections()->find($id);
    }

    public function findOrFail(Course $course, int $id): Section
    {
        return $course->sections()->findOrFail($id);
    }

    public function create(Course $course, string $title, int $position): Section
    {
        $section = $course->sections()->make(['title' => $title]);
        $section->position = $position;
        $section->save();

        return $section;
    }

    /**
     * @param  array{title?: string}  $changes
     */
    public function update(Section $section, array $changes): void
    {
        $section->update($changes);
    }

    public function delete(Section $section): void
    {
        $section->delete();
    }
}
