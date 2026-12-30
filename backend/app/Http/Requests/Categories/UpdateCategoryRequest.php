<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use App\Repositories\CategoryRepository;
use App\Rules\CategoryRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCategoryRequest extends FormRequest
{
    private ?Category $category = null;

    public function authorize(): bool
    {
        return $this->user()->can('manage', Category::class);
    }

    /**
     * Laravel calls this after authorize(), so only admins can get a 404 here.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', ...CategoryRules::name($this->category())],
            'slug' => ['sometimes', ...CategoryRules::slug($this->category())],
        ];
    }

    public function category(): Category
    {
        return $this->category ??= app(CategoryRepository::class)->findOrFail($this->route('category'));
    }
}
