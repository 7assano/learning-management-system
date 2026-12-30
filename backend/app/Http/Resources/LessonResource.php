<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class LessonResource extends LessonSummaryResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'section_id' => $this->section_id,

            // Markdown, exactly as the instructor wrote it. Never show it as trusted HTML.
            'content' => $this->content,
            'video_url' => $this->video_url,
        ];
    }
}
