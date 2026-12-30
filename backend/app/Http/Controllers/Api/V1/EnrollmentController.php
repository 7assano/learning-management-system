<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enrollments\ListEnrollmentsRequest;
use App\Http\Resources\EnrollmentDetailsResource;
use App\Http\Resources\EnrollmentResource;
use App\Models\Course;
use App\Repositories\CourseRepository;
use App\Repositories\EnrollmentRepository;
use App\Repositories\LessonProgressRepository;
use App\Services\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The signed-in student's own enrollments. Takes plain route values instead of
 * bound models, so the role is checked before anything is looked up.
 */
class EnrollmentController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly CourseRepository $courses,
        private readonly EnrollmentRepository $enrollments,
        private readonly EnrollmentService $service,
    ) {}

    public function index(ListEnrollmentsRequest $request): AnonymousResourceCollection
    {
        return EnrollmentResource::collection(
            $this->enrollments->paginateFor(
                $request->user(),
                $request->enum('status', EnrollmentStatus::class) ?? EnrollmentStatus::Active,
                (int) $request->validated('per_page', self::PER_PAGE),
            )->withQueryString(),
        );
    }

    public function show(
        Request $request, string $enrollment, LessonProgressRepository $progress,
    ): EnrollmentDetailsResource {
        Gate::authorize('enroll', Course::class);

        $enrollment = $this->enrollments->findActiveOrFail($request->user(), $enrollment);
        $this->courses->loadOutline($enrollment->course);
        $progress->loadIntoOutline($enrollment);

        return EnrollmentDetailsResource::make($enrollment);
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $enrollment = $this->service->enroll($request->user(), $this->find($slug));

        return EnrollmentResource::make($enrollment)->response()
            ->setStatusCode($enrollment->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, string $slug): Response
    {
        $this->service->cancel($request->user(), $this->find($slug));

        return response()->noContent();
    }

    private function find(string $slug): Course
    {
        Gate::authorize('enroll', Course::class);

        return $this->courses->findBySlugOrFail($slug);
    }
}
