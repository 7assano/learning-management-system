<?php

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LessonProgress>
 */
class LessonProgressFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'enrollment_id' => Enrollment::factory(),

            // The database does not check this: the lesson must be in the enrolled course.
            'lesson_id' => fn (array $attributes) => Lesson::factory()->for(
                Section::factory()->state([
                    'course_id' => Enrollment::findOrFail($attributes['enrollment_id'])->course_id,
                ]),
            ),
            'completed_at' => now(),
        ];
    }
}
