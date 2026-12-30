<?php

namespace App\Http\Controllers\Api\V1\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Courses\ReorderRequest;
use App\Http\Requests\Courses\StoreSectionRequest;
use App\Http\Requests\Courses\UpdateSectionRequest;
use App\Http\Resources\SectionResource;
use App\Models\Course;
use App\Repositories\SectionRepository;
use App\Services\SectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The requests find the record in the URL, after checking the role.
 */
class SectionController extends Controller
{
    public function __construct(private readonly SectionService $service) {}

    public function store(StoreSectionRequest $request): JsonResponse
    {
        $section = $this->service->add($request->target(), $request->validated('title'));

        return SectionResource::make($section)->response()->setStatusCode(201);
    }

    public function update(UpdateSectionRequest $request): SectionResource
    {
        return SectionResource::make(
            $this->service->update($request->target(), $request->validated()),
        );
    }

    public function destroy(Request $request, string $section, SectionRepository $sections): Response
    {
        Gate::authorize('teach', Course::class);

        $this->service->delete($sections->findTaughtByOrFail($request->user(), $section));

        return response()->noContent();
    }

    public function reorder(ReorderRequest $request): Response
    {
        $this->service->reorder($request->target(), $request->ids());

        return response()->noContent();
    }
}
