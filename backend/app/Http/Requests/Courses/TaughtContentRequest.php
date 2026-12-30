<?php

namespace App\Http\Requests\Courses;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Repositories\CourseRepository;
use App\Repositories\LessonRepository;
use App\Repositories\SectionRepository;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Checks the role, then that the record in the URL is in one of the user's own
 * courses, and only then the input.
 */
abstract class TaughtContentRequest extends FormRequest
{
    private Course|Section|Lesson|null $target = null;

    public function authorize(): bool
    {
        return $this->user()->can('teach', Course::class);
    }

    /**
     * Laravel calls this after authorize(), so only instructors can get a 404 here.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $this->target();

        return $this->fields();
    }

    /**
     * @return array<string, list<mixed>>
     */
    abstract protected function fields(): array;

    public function target(): Course|Section|Lesson
    {
        return $this->target ??= match (true) {
            $this->route('course') !== null => app(CourseRepository::class)
                ->findTaughtByOrFail($this->user(), $this->route('course')),
            $this->route('section') !== null => app(SectionRepository::class)
                ->findTaughtByOrFail($this->user(), $this->route('section')),
            default => app(LessonRepository::class)
                ->findTaughtByOrFail($this->user(), $this->route('lesson')),
        };
    }
}
