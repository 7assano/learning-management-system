<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use App\Rules\CategoryRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', Category::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => CategoryRules::name(),
            'slug' => CategoryRules::slug(),
        ];
    }
}
