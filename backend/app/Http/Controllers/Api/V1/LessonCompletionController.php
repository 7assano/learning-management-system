<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LessonCompletionResource;
use App\Models\Course;
use App\Models\Lesson;
use App\Repositories\LessonRepository;
use App\Services\LessonCompletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Takes plain route values instead of bound models, so the role is checked
 * before anything is looked up. The service checks the enrollment.
 */
class LessonCompletionController extends Controller
{
    public function __construct(
        private readonly LessonRepository $lessons,
        private readonly LessonCompletionService $service,
    ) {}

    public function update(Request $request, string $lesson): LessonCompletionResource
    {
        return LessonCompletionResource::make(
            $this->service->complete($request->user(), $this->find($lesson)),
        );
    }

    public function destroy(Request $request, string $lesson): LessonCompletionResource
    {
        return LessonCompletionResource::make(
            $this->service->undo($request->user(), $this->find($lesson)),
        );
    }

    private function find(string $lesson): Lesson
    {
        Gate::authorize('enroll', Course::class);

        return $this->lessons->findWithCourseOrFail($lesson);
    }
}
