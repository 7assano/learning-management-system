<?php

namespace App\Http\Requests\Courses;

use App\Rules\CourseRules;
use App\Rules\LessonRules;

class UpdateLessonRequest extends TaughtContentRequest
{
    protected function fields(): array
    {
        return [
            'title' => ['sometimes', ...CourseRules::title()],
            'type' => ['sometimes', ...LessonRules::type()],
            'section_id' => ['sometimes', 'required', 'integer'],
            ...LessonRules::details(),
        ];
    }
}
