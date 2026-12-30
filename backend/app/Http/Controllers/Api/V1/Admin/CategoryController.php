<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Requests\Categories\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Repositories\CategoryRepository;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Takes plain route values instead of bound models, so permission is checked
 * before anything is looked up.
 */
class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $service) {}

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->service->create(
            $request->validated('name'),
            $request->validated('slug'),
        );

        return CategoryResource::make($category)->response()->setStatusCode(201);
    }

    public function update(UpdateCategoryRequest $request): CategoryResource
    {
        return CategoryResource::make(
            $this->service->update($request->category(), $request->validated()),
        );
    }

    public function destroy(string $category, CategoryRepository $categories): Response
    {
        Gate::authorize('manage', Category::class);

        $this->service->delete($categories->findOrFail($category));

        return response()->noContent();
    }
}
