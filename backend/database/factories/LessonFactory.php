<?php

namespace Database\Factories;

use App\Enums\LessonType;
use App\Models\Lesson;
use App\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lesson>
 */
class LessonFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'title' => fake()->sentence(4),
            'type' => LessonType::Text,
            'content' => fake()->paragraphs(2, true),
            'video_url' => null,
            'duration_seconds' => null,
            'position' => 1,
            'is_preview' => false,
        ];
    }

    public function video(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => LessonType::Video,
            'content' => null,
            'video_url' => 'https://videos.example.com/'.fake()->uuid(),
            'duration_seconds' => fake()->numberBetween(60, 3600),
        ]);
    }

    public function preview(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_preview' => true,
        ]);
    }
}
