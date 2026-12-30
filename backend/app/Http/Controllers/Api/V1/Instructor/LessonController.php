<?php

namespace App\Http\Controllers\Api\V1\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Courses\ReorderRequest;
use App\Http\Requests\Courses\StoreLessonRequest;
use App\Http\Requests\Courses\UpdateLessonRequest;
use App\Http\Resources\LessonResource;
use App\Models\Course;
use App\Repositories\LessonRepository;
use App\Services\LessonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The requests find the record in the URL, after checking the role.
 */
class LessonController extends Controller
{
    public function __construct(private readonly LessonService $service) {}

    public function store(StoreLessonRequest $request): JsonResponse
    {
        $lesson = $this->service->add($request->target(), $request->validated());

        return LessonResource::make($lesson)->response()->setStatusCode(201);
    }

    public function update(UpdateLessonRequest $request): LessonResource
    {
        return LessonResource::make(
            $this->service->update($request->target(), $request->validated()),
        );
    }

    public function destroy(Request $request, string $lesson, LessonRepository $lessons): Response
    {
        Gate::authorize('teach', Course::class);

        $this->service->delete($lessons->findTaughtByOrFail($request->user(), $lesson));

        return response()->noContent();
    }

    public function reorder(ReorderRequest $request): Response
    {
        $this->service->reorder($request->target(), $request->ids());

        return response()->noContent();
    }
}
