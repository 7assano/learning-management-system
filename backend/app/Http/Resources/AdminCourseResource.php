<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * A course as admins see it, with its instructor.
 */
class AdminCourseResource extends CourseResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'instructor' => $this->instructor->only('id', 'name'),
        ];
    }
}
