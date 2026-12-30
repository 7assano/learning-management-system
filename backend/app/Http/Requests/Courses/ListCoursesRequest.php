<?php

namespace App\Http\Requests\Courses;

use App\Enums\CourseStatus;
use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCoursesRequest extends FormRequest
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
            'status' => ['nullable', Rule::enum(CourseStatus::class)],
            'page' => ['integer', 'between:1,100000'],
            'per_page' => ['integer', 'between:1,100'],
        ];
    }
}
