<?php

namespace Tests\Feature\Courses;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Services\CourseService;
use App\Services\LessonService;
use App\Services\SectionService;
use Tests\Support\CourseConcurrencyTestCase;

class ContentConcurrencyTest extends CourseConcurrencyTestCase
{
    private const TEXT = ['title' => 'New', 'type' => 'text', 'content' => 'Text'];

    public function test_sections_added_together_get_different_positions(): void
    {
        $course = Course::factory()->create();

        $answer = $this->race(
            fn () => app(SectionService::class)->add($course, 'First'),
            'add-section', ['id' => $course->id, 'title' => 'Second'],
        );

        $this->assertSame('done', $answer);
        $this->assertSame(['First' => 1, 'Second' => 2], $course->sections()->pluck('position', 'title')->all());
    }

    public function test_lessons_added_together_get_different_positions(): void
    {
        $section = Section::factory()->create();

        $answer = $this->race(
            fn () => app(LessonService::class)->add($section, [...self::TEXT, 'title' => 'First']),
            'add-lesson', ['id' => $section->id, ...self::TEXT, 'title' => 'Second'],
        );

        $this->assertSame('done', $answer);
        $this->assertSame(['First' => 1, 'Second' => 2], $section->lessons()->pluck('position', 'title')->all());
    }

    public function test_the_last_two_lessons_cannot_both_be_deleted(): void
    {
        [$first, $second] = $this->lessonsInTwoSections();

        $answer = $this->race(
            fn () => app(LessonService::class)->delete($first),
            'delete-lesson', ['id' => $second->id],
        );

        $this->assertSame('course_needs_lesson', $answer);
        $this->assertModelMissing($first);
        $this->assertModelExists($second);
    }

    public function test_a_section_cannot_be_deleted_when_its_lessons_became_the_last_ones(): void
    {
        [$first, $second] = $this->lessonsInTwoSections();

        $answer = $this->race(
            fn () => app(LessonService::class)->delete($first),
            'delete-section', ['id' => $second->section_id],
        );

        $this->assertSame('course_needs_lesson', $answer);
        $this->assertModelExists($second);
    }

    public function test_lessons_cannot_be_reordered_with_a_list_that_became_old(): void
    {
        $section = Section::factory()->create();
        $lessons = $this->lessonsIn($section, 2);

        $answer = $this->race(
            fn () => app(LessonService::class)->add($section, self::TEXT),
            'order-lessons', ['id' => $section->id, 'ids' => [$lessons[1]->id, $lessons[0]->id]],
        );

        $this->assertSame('invalid ids', $answer);
        $this->assertSame([1, 2, 3], $section->lessons()->pluck('position')->all());
        $this->assertSame($lessons[0]->id, $section->lessons()->first()->id);
    }

    public function test_sections_cannot_be_reordered_with_a_list_that_became_old(): void
    {
        $course = Course::factory()->create();
        $first = Section::factory()->for($course)->create(['position' => 1]);
        $second = Section::factory()->for($course)->create(['position' => 2]);

        $answer = $this->race(
            fn () => app(SectionService::class)->delete($first),
            'order-sections', ['id' => $course->id, 'ids' => [$second->id, $first->id]],
        );

        $this->assertSame('invalid ids', $answer);
        $this->assertSame([$second->id], $course->sections()->pluck('id')->all());
    }

    public function test_a_lesson_cannot_be_added_to_a_section_that_was_deleted_first(): void
    {
        $section = Section::factory()->create();

        $answer = $this->race(
            fn () => app(SectionService::class)->delete($section),
            'add-lesson', ['id' => $section->id, ...self::TEXT],
        );

        $this->assertSame('not_found', $answer);
        $this->assertDatabaseCount('lessons', 0);
    }

    public function test_a_section_cannot_be_added_to_a_course_that_was_deleted_first(): void
    {
        $course = Course::factory()->create();

        $answer = $this->race(
            fn () => app(CourseService::class)->delete($course),
            'add-section', ['id' => $course->id, 'title' => 'Section'],
        );

        $this->assertSame('not_found', $answer);
        $this->assertDatabaseCount('sections', 0);
    }

    public function test_a_lesson_cannot_move_to_a_section_that_was_deleted_first(): void
    {
        [$lesson, $other] = $this->lessonsInTwoSections();

        $answer = $this->race(
            fn () => app(SectionService::class)->delete($other->section),
            'update-lesson', ['id' => $lesson->id, 'section_id' => $other->section_id],
        );

        $this->assertSame('invalid section_id', $answer);
        $this->assertSame($lesson->section_id, $lesson->fresh()->section_id);
    }

    public function test_a_lesson_that_moved_first_survives_the_deletion_of_its_old_section(): void
    {
        [$lesson, $other] = $this->lessonsInTwoSections();

        $answer = $this->race(
            fn () => app(LessonService::class)->update($lesson, ['section_id' => $other->section_id]),
            'delete-section', ['id' => $lesson->section_id],
        );

        $this->assertSame('done', $answer);
        $this->assertSame([$other->id, $lesson->id], $other->section->lessons()->pluck('id')->all());
    }

    public function test_two_edits_cannot_leave_a_text_lesson_with_a_video(): void
    {
        $lesson = Lesson::factory()->video()->create();

        $answer = $this->race(
            fn () => app(LessonService::class)->update($lesson, [
                'type' => 'text', 'content' => 'Text', 'video_url' => null, 'duration_seconds' => null,
            ]),
            'update-lesson', ['id' => $lesson->id, 'video_url' => 'https://example.com/new'],
        );

        $this->assertSame('invalid video_url', $answer);
        $this->assertNull($lesson->fresh()->video_url);
    }

    /**
     * @return array{Lesson, Lesson}
     */
    private function lessonsInTwoSections(): array
    {
        $course = Course::factory()->published()->create();

        return array_map(fn (int $position): Lesson => Lesson::factory()
            ->for(Section::factory()->for($course)->state(['position' => $position]))
            ->create(), [1, 2]);
    }

    /**
     * @return list<Lesson>
     */
    private function lessonsIn(Section $section, int $count): array
    {
        return array_map(
            fn (int $position): Lesson => Lesson::factory()->for($section)->create(['position' => $position]),
            range(1, $count),
        );
    }
}
