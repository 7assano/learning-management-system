<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Course;
use App\Models\Section;
use App\Repositories\CourseRepository;
use App\Repositories\SectionRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change locks the course first and then reads the section again.
 */
class SectionService
{
    public function __construct(
        private readonly CourseRepository $courses,
        private readonly SectionRepository $sections,
        private readonly LessonService $lessons,
        private readonly ContentOrder $order,
        private readonly CourseCompletion $completion,
    ) {}

    public function add(Course $course, string $title): Section
    {
        return DB::transaction(function () use ($course, $title): Section {
            $course = $this->courses->lock($course->id);

            return $this->sections->create($course, $title, $this->order->next($course->sections()));
        });
    }

    /**
     * @param  array{title?: string}  $changes
     */
    public function update(Section $section, array $changes): Section
    {
        return DB::transaction(function () use ($section, $changes): Section {
            $course = $this->courses->lock($section->course_id);
            $section = $this->sections->findOrFail($course, $section->id);
            $this->sections->update($section, $changes);

            return $section;
        });
    }

    /**
     * Also deletes the lessons in the section and their progress, and completes
     * the course for students who had only these left.
     *
     * @throws ApiException when a published or archived course would have no lessons left
     */
    public function delete(Section $section): void
    {
        DB::transaction(function () use ($section): void {
            $course = $this->courses->lock($section->course_id);
            $section = $this->sections->findOrFail($course, $section->id);

            $this->lessons->ensureSomeRemain($course, $section->lessons()->count());
            $this->sections->delete($section);
            $this->order->closeGaps($course->sections());
            $this->completion->checkAll($course);
        });
    }

    /**
     * @param  list<int>  $ids
     *
     * @throws ValidationException when $ids does not match the current sections
     */
    public function reorder(Course $course, array $ids): void
    {
        DB::transaction(function () use ($course, $ids): void {
            $this->order->reorder($this->courses->lock($course->id)->sections(), $ids);
        });
    }
}
