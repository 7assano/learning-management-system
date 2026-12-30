<?php

namespace App\Http\Requests\Courses;

use App\Rules\CourseRules;
use App\Rules\LessonRules;

class StoreLessonRequest extends TaughtContentRequest
{
    protected function fields(): array
    {
        return [
            'title' => CourseRules::title(),
            'type' => LessonRules::type(),
            ...LessonRules::details(),
        ];
    }
}
