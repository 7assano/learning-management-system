<?php

namespace App\Http\Requests\Courses;

use App\Models\Course;

class ListAllCoursesRequest extends ListCoursesRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('administer', Course::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }
}
