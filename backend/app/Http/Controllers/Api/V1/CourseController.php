<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Courses\ListPublishedCoursesRequest;
use App\Http\Resources\PublicCourseResource;
use App\Repositories\CourseRepository;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CourseController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(private readonly CourseRepository $courses) {}

    public function index(ListPublishedCoursesRequest $request): AnonymousResourceCollection
    {
        return PublicCourseResource::collection(
            $this->courses->paginatePublished(
                $request->validated('search'),
                $request->validated('category'),
                (int) $request->validated('per_page', self::PER_PAGE),
            )->withQueryString(),
        );
    }

    public function show(string $slug): PublicCourseResource
    {
        return PublicCourseResource::make(
            $this->courses->loadOutline($this->courses->findPublishedOrFail($slug)),
        );
    }
}
