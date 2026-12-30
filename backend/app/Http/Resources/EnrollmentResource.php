<?php

namespace App\Http\Resources;

use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An enrollment as its student sees it.
 *
 * @mixin Enrollment
 */
class EnrollmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'enrolled_at' => $this->enrolled_at,

            // The first completion, so the percentage can be lower now.
            'completed_at' => $this->completed_at,
            'progress' => $this->courseProgress()->toArray(),
            'course' => $this->course->only('id', 'title', 'slug', 'status'),
        ];
    }
}
