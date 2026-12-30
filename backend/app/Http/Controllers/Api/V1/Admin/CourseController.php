<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\CourseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Courses\ListAllCoursesRequest;
use App\Http\Resources\AdminCourseResource;
use App\Models\Course;
use App\Repositories\CourseRepository;
use App\Services\CourseStatusService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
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
        private readonly CourseStatusService $status,
    ) {}

    public function index(ListAllCoursesRequest $request): AnonymousResourceCollection
    {
        return AdminCourseResource::collection(
            $this->courses->paginateAll(
                $request->validated('search'),
                $request->enum('status', CourseStatus::class),
                (int) $request->validated('per_page', self::PER_PAGE),
            )->withQueryString(),
        );
    }

    public function show(string $course): AdminCourseResource
    {
        return AdminCourseResource::make(
            $this->courses->loadOutline($this->find($course)),
        );
    }

    public function archive(Request $request, string $course): AdminCourseResource
    {
        return AdminCourseResource::make(
            $this->status->archive($request->user(), $this->find($course)),
        );
    }

    public function restore(Request $request, string $course): AdminCourseResource
    {
        return AdminCourseResource::make(
            $this->status->restore($request->user(), $this->find($course)),
        );
    }

    private function find(string $course): Course
    {
        Gate::authorize('administer', Course::class);

        return $this->courses->findOrFail($course);
    }
}
