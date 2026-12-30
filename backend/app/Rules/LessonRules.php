<?php

namespace App\Rules;

use App\Enums\LessonType;
use App\Models\Lesson;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Rules shared by adding and editing a lesson.
 */
final class LessonRules
{
    /**
     * @return list<mixed>
     */
    public static function type(): array
    {
        return ['required', Rule::enum(LessonType::class)];
    }

    /**
     * The fields that depend on the type. typeErrors() checks them together.
     *
     * @return array<string, list<mixed>>
     */
    public static function details(): array
    {
        return [
            'content' => ['nullable', 'string', 'max:50000'],
            'video_url' => ['nullable', 'string', 'max:2048', 'url:https'],
            'duration_seconds' => ['nullable', 'integer', 'between:1,86400'],
            'is_preview' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * A text lesson needs content and has no video. A video lesson needs a link.
     *
     * @return array<string, string>
     */
    public static function typeErrors(Lesson $lesson): array
    {
        $isText = $lesson->type === LessonType::Text;

        $rules = array_filter([
            'content' => $isText && Str::trim($lesson->content ?? '') === '' ? 'required_if' : null,
            'video_url' => match (true) {
                $isText && $lesson->video_url !== null => 'prohibited_if',
                ! $isText && $lesson->video_url === null => 'required_if',
                default => null,
            },
            'duration_seconds' => $isText && $lesson->duration_seconds !== null ? 'prohibited_if' : null,
        ]);

        return collect($rules)->map(fn (string $rule, string $field): string => __("validation.{$rule}", [
            'attribute' => str_replace('_', ' ', $field),
            'other' => 'type',
            'value' => $lesson->type->value,
        ]))->all();
    }
}
