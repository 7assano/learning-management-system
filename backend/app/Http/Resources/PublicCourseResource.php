<?php

namespace App\Http\Resources;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A published course as everyone sees it. Add nothing private here: it needs no account.
 * EnrollmentDetailsResource shows the same fields to enrolled students.
 *
 * @mixin Course
 */
class PublicCourseResource extends JsonResource
{
    /**
     * The description and sections appear only when the outline is loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'category' => CategoryResource::make($this->category),
            'instructor' => $this->instructor->only('name'),
            'published_at' => $this->published_at,
            'description' => $this->when($this->relationLoaded('sections'), fn () => $this->description),
            'sections' => SectionResource::collection($this->whenLoaded('sections')),
        ];
    }
}
