<?php

namespace App\Rules;

use App\Models\Category;
use Illuminate\Validation\Rule;

/**
 * Rules shared by adding and editing a category.
 */
final class CategoryRules
{
    /**
     * @return list<mixed>
     */
    public static function name(?Category $current = null): array
    {
        return ['required', 'string', 'max:100', Rule::unique(Category::class)->ignore($current)];
    }

    /**
     * @return list<mixed>
     */
    public static function slug(?Category $current = null): array
    {
        return ['required', ...SlugRules::format(), Rule::unique(Category::class)->ignore($current)];
    }
}
