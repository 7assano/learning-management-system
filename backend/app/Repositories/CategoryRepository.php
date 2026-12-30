<?php

namespace App\Repositories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;

class CategoryRepository
{
    /**
     * @return Collection<int, Category>
     */
    public function all(): Collection
    {
        return Category::query()->orderBy('name')->get();
    }

    public function findOrFail(string $id): Category
    {
        return Category::findOrFail($id);
    }

    public function create(string $name, string $slug): Category
    {
        return Category::create(['name' => $name, 'slug' => $slug]);
    }

    /**
     * @param  array{name?: string, slug?: string}  $changes
     */
    public function update(Category $category, array $changes): void
    {
        $category->update($changes);
    }

    public function delete(Category $category): void
    {
        $category->delete();
    }
}
