<?php

namespace App\Http\Requests\Courses;

use App\Rules\CourseRules;

class UpdateSectionRequest extends TaughtContentRequest
{
    protected function fields(): array
    {
        return ['title' => ['sometimes', ...CourseRules::title()]];
    }
}
