<?php

namespace App\Http\Resources;

use App\Models\Lesson;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A lesson in a course outline, without its content or video link.
 *
 * @mixin Lesson
 */
class LessonSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => $this->type,
            'duration_seconds' => $this->duration_seconds,
            'is_preview' => $this->is_preview,

            // Only for students, whose own record is then the only one loaded.
            'completed_at' => $this->whenLoaded('progress', fn () => $this->progress->first()?->completed_at),
        ];
    }
}
