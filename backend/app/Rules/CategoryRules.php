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
     * Lowercase English letters and digits, with single hyphens between words.
     *
     * @return list<mixed>
     */
    public static function slug(?Category $current = null): array
    {
        return [
            'required',
            'string',
            'max:255',
            'regex:/\A[a-z0-9]+(-[a-z0-9]+)*\z/',
            Rule::unique(Category::class)->ignore($current),
        ];
    }
}
