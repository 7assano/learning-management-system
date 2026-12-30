<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * An enrollment with the outline of its course, which can also be archived, and
 * the date on which the student completed each lesson.
 */
class EnrollmentDetailsResource extends EnrollmentResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'course' => [
                ...PublicCourseResource::make($this->course)->resolve($request),
                'status' => $this->course->status,
            ],
        ];
    }
}
