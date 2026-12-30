<?php

namespace App\Rules;

use App\Models\Category;
use App\Models\Course;
use Illuminate\Validation\Rule;

/**
 * Rules shared by adding and editing a course.
 */
final class CourseRules
{
    /**
     * @return list<mixed>
     */
    public static function title(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * @return list<mixed>
     */
    public static function slug(?Course $current = null): array
    {
        return ['required', ...SlugRules::format(), Rule::unique(Course::class)->ignore($current)];
    }

    /**
     * @return list<mixed>
     */
    public static function category(): array
    {
        return ['required', 'integer', Rule::exists(Category::class, 'id')];
    }

    /**
     * @return list<mixed>
     */
    public static function description(): array
    {
        return ['nullable', 'string', 'max:10000'];
    }
}
