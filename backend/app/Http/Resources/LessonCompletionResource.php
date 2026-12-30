<?php

namespace App\Http\Resources;

use App\Support\LessonCompletion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property LessonCompletion $resource
 */
class LessonCompletionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'lesson' => [
                'id' => $this->resource->lesson->id,
                'completed_at' => $this->resource->record?->completed_at,
            ],
            'enrollment' => [
                'id' => $this->resource->enrollment->id,

                // The first completion, so the percentage can be lower now.
                'completed_at' => $this->resource->enrollment->completed_at,
                'progress' => $this->resource->progress->toArray(),
            ],
        ];
    }
}
