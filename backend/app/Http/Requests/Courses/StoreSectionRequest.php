<?php

namespace App\Http\Requests\Courses;

use App\Rules\CourseRules;

class StoreSectionRequest extends TaughtContentRequest
{
    protected function fields(): array
    {
        return ['title' => CourseRules::title()];
    }
}
