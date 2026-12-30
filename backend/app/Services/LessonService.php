<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Exceptions\ApiException;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Repositories\CourseRepository;
use App\Repositories\LessonRepository;
use App\Repositories\SectionRepository;
use App\Rules\LessonRules;
use App\Support\ValidationMessage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change locks the course first and then reads the section or lesson again.
 */
class LessonService
{
    public function __construct(
        private readonly CourseRepository $courses,
        private readonly SectionRepository $sections,
        private readonly LessonRepository $lessons,
        private readonly ContentOrder $order,
        private readonly CourseCompletion $completion,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException when the fields do not suit the lesson type
     */
    public function add(Section $section, array $attributes): Lesson
    {
        return DB::transaction(function () use ($section, $attributes): Lesson {
            $course = $this->courses->lock($section->course_id);
            $section = $this->sections->findOrFail($course, $section->id);

            $lesson = $section->lessons()->make($attributes);
            $lesson->position = $this->order->next($section->lessons());
            $this->save($lesson);

            return $lesson;
        });
    }

    /**
     * A new "section_id" moves the lesson to the end of that section.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws ValidationException when the fields do not suit the lesson type, or
     *                             the new section is not in the same course
     */
    public function update(Lesson $lesson, array $changes): Lesson
    {
        return DB::transaction(function () use ($lesson, $changes): Lesson {
            $course = $this->courses->lock($lesson->section?->course_id);
            $lesson = $this->lessons->findOrFail($lesson->id);
            $from = $lesson->section;

            $to = isset($changes['section_id'])
                ? $this->sections->find($course, $changes['section_id']) ?? $this->rejectSection()
                : $from;

            $lesson->fill(Arr::except($changes, 'section_id'));

            if ($to->isNot($from)) {
                $lesson->position = $this->order->next($to->lessons());
                $lesson->section()->associate($to);
            }

            $this->save($lesson);

            if ($to->isNot($from)) {
                $this->order->closeGaps($from->lessons());
            }

            return $lesson;
        });
    }

    /**
     * Also deletes the progress of the lesson, and completes the course for
     * students who had only this one left.
     *
     * @throws ApiException when it is the last lesson of a published or archived course
     */
    public function delete(Lesson $lesson): void
    {
        DB::transaction(function () use ($lesson): void {
            $course = $this->courses->lock($lesson->section?->course_id);
            $lesson = $this->lessons->findOrFail($lesson->id);

            $this->ensureSomeRemain($course, 1);
            $this->lessons->delete($lesson);
            $this->order->closeGaps($lesson->section->lessons());
            $this->completion->checkAll($course);
        });
    }

    /**
     * @param  list<int>  $ids
     *
     * @throws ValidationException when $ids does not match the current lessons
     */
    public function reorder(Section $section, array $ids): void
    {
        DB::transaction(function () use ($section, $ids): void {
            $course = $this->courses->lock($section->course_id);

            $this->order->reorder($this->sections->findOrFail($course, $section->id)->lessons(), $ids);
        });
    }

    /**
     * Call this before deleting $deleted lessons of a locked course.
     *
     * @throws ApiException when a published or archived course would have no lessons left
     */
    public function ensureSomeRemain(Course $course, int $deleted): void
    {
        if ($deleted > 0
            && $course->status !== CourseStatus::Draft
            && $this->lessons->countIn($course) <= $deleted) {
            throw ApiException::courseNeedsLesson();
        }
    }

    private function save(Lesson $lesson): void
    {
        // Check the whole lesson, not only the fields that were sent.
        $errors = LessonRules::typeErrors($lesson);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->lessons->save($lesson);
    }

    private function rejectSection(): never
    {
        throw ValidationException::withMessages([
            'section_id' => ValidationMessage::for('exists', 'section_id'),
        ]);
    }
}
