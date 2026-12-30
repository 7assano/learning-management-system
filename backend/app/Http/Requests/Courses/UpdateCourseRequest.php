<?php

namespace App\Http\Requests\Courses;

use App\Models\Course;
use App\Repositories\CourseRepository;
use App\Rules\CourseRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCourseRequest extends FormRequest
{
    private ?Course $course = null;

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
        return [
            'title' => ['sometimes', ...CourseRules::title()],
            'slug' => ['sometimes', ...CourseRules::slug($this->course())],
            'category_id' => ['sometimes', ...CourseRules::category()],
            'description' => ['sometimes', ...CourseRules::description()],
        ];
    }

    public function course(): Course
    {
        return $this->course ??= app(CourseRepository::class)
            ->findTaughtByOrFail($this->user(), $this->route('course'));
    }
}
