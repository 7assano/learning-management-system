<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Category;
use App\Repositories\CategoryRepository;
use App\Support\ValidationMessage;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    private const INTEGRITY_VIOLATION = '23000';

    public function __construct(private readonly CategoryRepository $categories) {}

    /**
     * @throws ValidationException when the name or slug is taken
     */
    public function create(string $name, string $slug): Category
    {
        return $this->rejectDuplicates(fn (): Category => $this->categories->create($name, $slug));
    }

    /**
     * @param  array{name?: string, slug?: string}  $changes
     *
     * @throws ValidationException when the name or slug is taken
     */
    public function update(Category $category, array $changes): Category
    {
        $this->rejectDuplicates(fn () => $this->categories->update($category, $changes));

        return $category;
    }

    /**
     * @throws ApiException when the category has courses
     */
    public function delete(Category $category): void
    {
        try {
            $this->categories->delete($category);
        } catch (QueryException $e) {
            // The foreign key decides. A check beforehand could miss a course
            // that another request is adding.
            throw $e->getCode() === self::INTEGRITY_VIOLATION ? ApiException::categoryInUse() : $e;
        }
    }

    /**
     * Another request may take the name or slug after it was validated.
     *
     * @template T
     *
     * @param  Closure(): T  $save
     * @return T
     */
    private function rejectDuplicates(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException $e) {
            // The message ends with the index in MariaDB and the column in SQLite.
            $field = Str::endsWith($e->getPrevious()->getMessage(), ["categories_slug_unique'", 'categories.slug'])
                ? 'slug'
                : 'name';

            throw ValidationException::withMessages([
                $field => ValidationMessage::for('unique', $field),
            ]);
        }
    }
}
