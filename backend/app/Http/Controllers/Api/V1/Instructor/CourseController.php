<?php

namespace App\Http\Controllers\Api\V1\Instructor;

use App\Enums\CourseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Courses\ListCoursesRequest;
use App\Http\Requests\Courses\StoreCourseRequest;
use App\Http\Requests\Courses\UpdateCourseRequest;
use App\Http\Resources\CourseResource;
use App\Models\Course;
use App\Repositories\CourseRepository;
use App\Services\CourseService;
use App\Services\CourseStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Takes plain route values instead of bound models, so the role is checked
 * before anything is looked up.
 */
class CourseController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly CourseRepository $courses,
        private readonly CourseService $service,
    ) {}

    public function index(ListCoursesRequest $request): AnonymousResourceCollection
    {
        return CourseResource::collection(
            $this->courses->paginateTaughtBy(
                $request->user(),
                $request->enum('status', CourseStatus::class),
                (int) $request->validated('per_page', self::PER_PAGE),
            )->withQueryString(),
        );
    }

    public function store(StoreCourseRequest $request): JsonResponse
    {
        $course = $this->service->create($request->user(), $request->validated());

        return CourseResource::make($course)->response()->setStatusCode(201);
    }

    public function show(Request $request, string $course): CourseResource
    {
        return CourseResource::make(
            $this->courses->loadOutline($this->find($request, $course)),
        );
    }

    public function update(UpdateCourseRequest $request): CourseResource
    {
        return CourseResource::make(
            $this->service->update($request->course(), $request->validated()),
        );
    }

    public function destroy(Request $request, string $course): Response
    {
        $this->service->delete($this->find($request, $course));

        return response()->noContent();
    }

    public function publish(Request $request, string $course, CourseStatusService $status): CourseResource
    {
        return CourseResource::make(
            $status->publish($request->user(), $this->find($request, $course)),
        );
    }

    public function archive(Request $request, string $course, CourseStatusService $status): CourseResource
    {
        return CourseResource::make(
            $status->archive($request->user(), $this->find($request, $course)),
        );
    }

    private function find(Request $request, string $course): Course
    {
        Gate::authorize('teach', Course::class);

        return $this->courses->findTaughtByOrFail($request->user(), $course);
    }
}
