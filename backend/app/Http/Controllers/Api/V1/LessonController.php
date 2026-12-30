<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CourseStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\LessonResource;
use App\Models\Lesson;
use App\Models\User;
use App\Repositories\LessonRepository;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LessonController extends Controller
{
    public function show(Request $request, string $lesson, LessonRepository $lessons): LessonResource
    {
        // The route is open to guests, so no middleware has looked for a user.
        $user = $request->user('sanctum');
        $lesson = $lessons->findWithCourseOrFail($lesson);

        if (Gate::forUser($user)->denies('view', $lesson)) {
            $this->refuse($user, $lesson);
        }

        return LessonResource::make($lesson);
    }

    /**
     * Everyone can see that a published course has this lesson. Other lessons look missing.
     */
    private function refuse(?User $user, Lesson $lesson): never
    {
        if ($lesson->section->course->status !== CourseStatus::Published) {
            abort(404);
        }

        throw $user === null ? new AuthenticationException : ApiException::enrollmentRequired();
    }
}
