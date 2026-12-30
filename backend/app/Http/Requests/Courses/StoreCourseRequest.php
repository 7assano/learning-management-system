<?php

namespace App\Http\Requests\Courses;

use App\Models\Course;
use App\Rules\CourseRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('teach', Course::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => CourseRules::title(),
            'slug' => CourseRules::slug(),
            'category_id' => CourseRules::category(),
            'description' => CourseRules::description(),
        ];
    }
}
