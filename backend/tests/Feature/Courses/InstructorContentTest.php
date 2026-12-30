<?php

namespace Tests\Feature\Courses;

use App\Enums\CourseStatus;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

class InstructorContentTest extends AuthTestCase
{
    private const URL = '/api/v1/instructor';

    private const TEXT = ['title' => 'Lesson', 'type' => 'text', 'content' => 'Text'];

    private const VIDEO = ['title' => 'Lesson', 'type' => 'video', 'video_url' => 'https://example.com/video'];

    // Course outline

    public function test_a_course_shows_its_outline_in_order_without_lesson_content(): void
    {
        $course = $this->ownCourse();
        $second = $this->section($course, 2);
        $first = $this->section($course, 1);
        $tied = $this->section($course, 1);
        $b = Lesson::factory()->for($first)->video()->preview()->create(['position' => 2, 'duration_seconds' => 90]);
        $a = Lesson::factory()->for($first)->create(['position' => 1]);
        $c = Lesson::factory()->for($first)->create(['position' => 2]);

        $response = $this->spa('GET', self::URL."/courses/{$course->id}")->assertOk();

        $this->assertSame([$first->id, $tied->id, $second->id], $response->json('data.sections.*.id'));
        $this->assertSame([$a->id, $b->id, $c->id], $response->json('data.sections.0.lessons.*.id'));
        $this->assertSame([
            'id' => $b->id,
            'title' => $b->title,
            'type' => 'video',
            'duration_seconds' => 90,
            'is_preview' => true,
        ], $response->json('data.sections.0.lessons.1'));
        $response->assertJsonPath('data.sections.1.lessons', []);
        $response->assertDontSee($a->content)->assertDontSee($b->video_url);
    }

    public function test_more_content_does_not_mean_more_queries(): void
    {
        $course = $this->ownCourse();
        $count = function () use ($course): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->spa('GET', self::URL."/courses/{$course->id}")->assertOk();

            return count(DB::getQueryLog());
        };

        Lesson::factory()->for($this->section($course))->create();
        $one = $count();
        Lesson::factory()->count(3)->for($this->section($course))->create();
        Lesson::factory()->count(3)->for($this->section($course))->create();

        $this->assertSame($one, $count());
    }

    public function test_the_course_list_stays_without_sections(): void
    {
        $this->section($this->ownCourse());

        $this->spa('GET', self::URL.'/courses')->assertOk()->assertJsonMissingPath('data.0.sections');
    }

    // Sections

    public function test_new_sections_go_last(): void
    {
        $course = $this->ownCourse();
        $this->section(Course::factory()->create(), 9);

        $id = $this->spa('POST', self::URL."/courses/{$course->id}/sections", ['title' => 'First', 'position' => 7])
            ->assertCreated()->json('data.id');
        $this->spa('POST', self::URL."/courses/{$course->id}/sections", ['title' => 'Second'])
            ->assertCreated()->assertJsonPath('data.title', 'Second');

        $this->assertSame($id, $course->sections()->first()->id);
        $this->assertSame(['First' => 1, 'Second' => 2], $course->sections()->pluck('position', 'title')->all());
    }

    public function test_only_the_title_of_a_section_can_change(): void
    {
        $course = $this->ownCourse();
        $section = $this->section($course, 3);
        $other = Course::factory()->create();

        $this->spa('PATCH', self::URL."/sections/{$section->id}", [
            'title' => 'New', 'position' => 1, 'course_id' => $other->id,
        ])->assertOk()->assertExactJson(['data' => ['id' => $section->id, 'title' => 'New']]);
        $this->spa('PATCH', self::URL."/sections/{$section->id}")->assertOk();

        $this->assertDatabaseHas('sections', [
            'id' => $section->id, 'title' => 'New', 'position' => 3, 'course_id' => $course->id,
        ]);
    }

    public function test_deleting_a_section_deletes_its_content_and_closes_the_gap(): void
    {
        $course = $this->ownCourse(CourseStatus::Published);
        $sections = [$this->section($course, 1), $this->section($course, 2), $this->section($course, 3)];
        $kept = Lesson::factory()->for($sections[0])->create();
        $deleted = Lesson::factory()->for($sections[1])->create();
        $progress = LessonProgress::factory()->for($deleted)->create();

        $this->spa('DELETE', self::URL."/sections/{$sections[1]->id}")->assertNoContent();

        $this->assertModelMissing($deleted);
        $this->assertModelMissing($progress);
        $this->assertModelExists($progress->enrollment);
        $this->assertModelExists($kept);
        $this->assertOrder([$sections[0], $sections[2]], $course->sections());
    }

    public function test_sections_can_be_reordered(): void
    {
        $course = $this->ownCourse();
        [$a, $b, $c] = [$this->section($course, 1), $this->section($course, 2), $this->section($course, 3)];

        $this->spa('PUT', self::URL."/courses/{$course->id}/sections/order", ['ids' => [$c->id, $a->id, $b->id]])
            ->assertNoContent();

        $this->assertOrder([$c, $a, $b], $course->sections());
    }

    // Lessons

    public function test_new_lessons_go_last(): void
    {
        $section = $this->section($this->ownCourse());
        $url = self::URL."/sections/{$section->id}/lessons";

        $response = $this->spa('POST', $url, [...self::TEXT, 'title' => 'First', 'position' => 7]);
        $this->spa('POST', $url, [
            ...self::VIDEO, 'title' => 'Second', 'duration_seconds' => 60, 'content' => 'Notes', 'is_preview' => true,
        ])->assertCreated()
            ->assertJsonPath('data.video_url', self::VIDEO['video_url'])
            ->assertJsonPath('data.duration_seconds', 60)
            ->assertJsonPath('data.content', 'Notes')
            ->assertJsonPath('data.is_preview', true);

        $response->assertCreated()->assertExactJson(['data' => [
            'id' => $section->lessons()->first()->id,
            'section_id' => $section->id,
            'title' => 'First',
            'type' => 'text',
            'content' => 'Text',
            'video_url' => null,
            'duration_seconds' => null,
            'is_preview' => false,
        ]]);
        $this->assertSame(['First' => 1, 'Second' => 2], $section->lessons()->pluck('position', 'title')->all());
    }

    public function test_markdown_is_saved_exactly_as_written(): void
    {
        $section = $this->section($this->ownCourse());
        $content = "    \$code = true;\n\n<script>alert(1)</script>  \n**نص**\n\n";

        $this->spa('POST', self::URL."/sections/{$section->id}/lessons", [...self::TEXT, 'title' => ' Trimmed ', 'content' => $content])
            ->assertCreated()
            ->assertJsonPath('data.content', $content)
            ->assertJsonPath('data.title', 'Trimmed');

        $this->assertSame($content, Lesson::sole()->content);
    }

    public function test_only_the_lesson_fields_sent_change(): void
    {
        $lesson = $this->lesson($this->ownCourse(), ['position' => 3]);

        $this->spa('PATCH', self::URL."/lessons/{$lesson->id}", ['title' => 'New', 'is_preview' => true, 'position' => 1])
            ->assertOk()
            ->assertJsonPath('data.title', 'New')
            ->assertJsonPath('data.is_preview', true)
            ->assertJsonPath('data.content', $lesson->content);
        $this->spa('PATCH', self::URL."/lessons/{$lesson->id}")->assertOk();

        $this->assertSame(3, $lesson->fresh()->position);
        $this->assertSame($lesson->section_id, $lesson->fresh()->section_id);
    }

    public function test_a_lesson_can_change_type_with_the_right_fields(): void
    {
        $lesson = $this->lesson($this->ownCourse());
        $url = self::URL."/lessons/{$lesson->id}";

        $this->assertInvalid($url, ['type' => 'video'], ['video_url']);
        $this->spa('PATCH', $url, ['type' => 'video', 'video_url' => 'https://example.com/v', 'duration_seconds' => 5])
            ->assertOk()->assertJsonPath('data.content', $lesson->content);

        $this->assertInvalid($url, ['type' => 'text'], ['video_url', 'duration_seconds']);
        $this->assertInvalid($url, ['type' => 'text', 'video_url' => null], ['duration_seconds']);
        $this->spa('PATCH', $url, ['type' => 'text', 'video_url' => null, 'duration_seconds' => null])
            ->assertOk()->assertJsonPath('data.type', 'text');
    }

    public function test_a_lesson_cannot_lose_a_field_its_type_needs(): void
    {
        $course = $this->ownCourse();
        $text = $this->lesson($course);
        $video = Lesson::factory()->video()->for($text->section)->create();

        $this->assertInvalid(self::URL."/lessons/{$text->id}", ['content' => null], ['content']);
        $this->assertInvalid(self::URL."/lessons/{$text->id}", ['content' => " \n "], ['content']);
        $this->assertInvalid(self::URL."/lessons/{$text->id}", ['video_url' => 'https://example.com/v'], ['video_url']);
        $this->assertInvalid(self::URL."/lessons/{$text->id}", ['duration_seconds' => 5], ['duration_seconds']);
        $this->assertInvalid(self::URL."/lessons/{$video->id}", ['video_url' => null], ['video_url']);

        $this->assertSame($text->content, $text->fresh()->content);
        $this->assertSame($video->video_url, $video->fresh()->video_url);
    }

    public function test_a_moved_lesson_goes_last_and_both_sections_stay_in_order(): void
    {
        $course = $this->ownCourse();
        [$from, $to] = [$this->section($course, 1), $this->section($course, 2)];
        [$a, $b, $c] = $this->lessons($from, 3);
        [$x, $y] = $this->lessons($to, 2);

        $this->spa('PATCH', self::URL."/lessons/{$b->id}", ['section_id' => $to->id, 'title' => 'Moved'])
            ->assertOk()
            ->assertJsonPath('data.section_id', $to->id)
            ->assertJsonPath('data.title', 'Moved');

        $this->assertOrder([$a, $c], $from->lessons());
        $this->assertOrder([$x, $y, $b], $to->lessons());
    }

    public function test_sending_the_current_section_does_not_move_the_lesson(): void
    {
        $section = $this->section($this->ownCourse());
        [$a, $b] = $this->lessons($section, 2);

        $this->spa('PATCH', self::URL."/lessons/{$a->id}", ['section_id' => $section->id])->assertOk();

        $this->assertOrder([$a, $b], $section->lessons());
    }

    public function test_a_lesson_cannot_leave_its_course(): void
    {
        $instructor = $this->actAsInstructor();
        $lesson = $this->lesson(Course::factory()->for($instructor, 'instructor')->create());
        $ownOther = $this->section(Course::factory()->for($instructor, 'instructor')->create());
        $foreign = $this->section(Course::factory()->create());

        foreach ([$ownOther->id, $foreign->id, 999999, null, 'x'] as $id) {
            $this->assertInvalid(self::URL."/lessons/{$lesson->id}", ['section_id' => $id, 'title' => 'New'], ['section_id']);
        }

        $this->assertDatabaseHas('lessons', $lesson->only('id', 'section_id', 'title', 'position'));
    }

    public function test_deleting_a_lesson_deletes_its_progress_and_closes_the_gap(): void
    {
        $section = $this->section($this->ownCourse(CourseStatus::Published));
        [$a, $b, $c] = $this->lessons($section, 3);
        $progress = LessonProgress::factory()->for($b)->create();

        $this->spa('DELETE', self::URL."/lessons/{$b->id}")->assertNoContent();

        $this->assertModelMissing($progress);
        $this->assertModelExists($progress->enrollment);
        $this->assertOrder([$a, $c], $section->lessons());
    }

    public function test_lessons_can_be_reordered(): void
    {
        $section = $this->section($this->ownCourse());
        [$a, $b, $c] = $this->lessons($section, 3);

        $this->spa('PUT', self::URL."/sections/{$section->id}/lessons/order", ['ids' => [$b->id, $c->id, $a->id]])
            ->assertNoContent();

        $this->assertOrder([$b, $c, $a], $section->lessons());
    }

    // Rules for both

    #[DataProvider('statuses')]
    public function test_the_last_lesson_is_protected_outside_drafts(CourseStatus $status): void
    {
        $course = $this->ownCourse($status);
        $lesson = $this->lesson($course);
        $empty = $this->section($course, 2);
        $isDraft = $status === CourseStatus::Draft;

        // An empty section never holds the last lesson.
        $this->spa('DELETE', self::URL."/sections/{$empty->id}")->assertNoContent();

        foreach (["/lessons/{$lesson->id}", "/sections/{$lesson->section_id}"] as $path) {
            $response = $this->spa('DELETE', self::URL.$path);

            $isDraft
                ? $response->assertNoContent()
                : $this->assertApiError($response, 409, 'course_needs_lesson');
        }

        $this->assertDatabaseCount('lessons', $isDraft ? 0 : 1);
        $this->assertDatabaseCount('sections', $isDraft ? 0 : 1);
    }

    #[DataProvider('statuses')]
    public function test_a_section_holding_every_lesson_is_protected_outside_drafts(CourseStatus $status): void
    {
        $course = $this->ownCourse($status);
        $section = $this->section($course);
        $this->lessons($section, 2);
        $this->section($course, 2);

        $response = $this->spa('DELETE', self::URL."/sections/{$section->id}");

        if ($status === CourseStatus::Draft) {
            $response->assertNoContent();
        } else {
            $this->assertApiError($response, 409, 'course_needs_lesson');
            $this->assertDatabaseCount('lessons', 2);
        }
    }

    public static function statuses(): array
    {
        return [
            'draft' => [CourseStatus::Draft],
            'published' => [CourseStatus::Published],
            'archived' => [CourseStatus::Archived],
        ];
    }

    #[DataProvider('statuses')]
    public function test_content_can_be_added_and_edited_in_any_status(CourseStatus $status): void
    {
        $course = $this->ownCourse($status);
        $lesson = $this->lesson($course);

        $this->spa('POST', self::URL."/courses/{$course->id}/sections", ['title' => 'New'])->assertCreated();
        $this->spa('POST', self::URL."/sections/{$lesson->section_id}/lessons", self::TEXT)->assertCreated();
        $this->spa('PATCH', self::URL."/lessons/{$lesson->id}", ['title' => 'New'])->assertOk();

        $this->assertSame($status, $course->fresh()->status);
    }

    public function test_reordering_needs_every_current_item_exactly_once(): void
    {
        $course = $this->ownCourse();
        $section = $this->section($course);
        [$a, $b] = $this->lessons($section, 2);
        $elsewhere = $this->lesson($course, ['position' => 5]);
        $other = $elsewhere->section;
        $other->forceFill(['position' => 2])->save();

        $lists = fn (int $x, int $y, int $foreign): array => [
            'missing' => [$y],
            'extra' => [$y, $x, $foreign],
            'replaced' => [$y, $foreign],
            'repeated' => [$y, $y],
            'repeated extra' => [$y, $x, $x],
            'empty' => [],
        ];

        foreach ($lists($a->id, $b->id, $elsewhere->id) as $ids) {
            $this->assertInvalid(self::URL."/sections/{$section->id}/lessons/order", ['ids' => $ids], ['ids'], 'PUT');
        }

        $foreign = $this->section(Course::factory()->create());
        foreach ($lists($section->id, $other->id, $foreign->id) as $ids) {
            $this->assertInvalid(self::URL."/courses/{$course->id}/sections/order", ['ids' => $ids], ['ids'], 'PUT');
        }

        $this->assertInvalid(self::URL."/courses/{$course->id}/sections/order", [], ['ids'], 'PUT');
        $this->assertInvalid(self::URL."/courses/{$course->id}/sections/order", ['ids' => 'x'], ['ids'], 'PUT');
        $this->assertInvalid(self::URL."/courses/{$course->id}/sections/order", ['ids' => ['a' => 1]], ['ids'], 'PUT');
        $this->assertInvalid(self::URL."/courses/{$course->id}/sections/order", ['ids' => ['x']], ['ids.0'], 'PUT');

        $this->assertOrder([$a, $b], $section->lessons());
        $this->assertOrder([$section, $other], $course->sections());
    }

    public function test_an_empty_list_can_be_reordered(): void
    {
        $course = $this->ownCourse();

        $this->spa('PUT', self::URL."/courses/{$course->id}/sections/order", ['ids' => []])->assertNoContent();
    }

    #[DataProvider('invalidLessons')]
    public function test_invalid_lessons_are_refused(array $input, string ...$fields): void
    {
        $section = $this->section($this->ownCourse());

        $this->assertInvalid(self::URL."/sections/{$section->id}/lessons", $input, $fields, 'POST');
        $this->assertDatabaseCount('lessons', 0);
    }

    public static function invalidLessons(): array
    {
        $url = fn (string $url): array => [[...self::VIDEO, 'video_url' => $url], 'video_url'];

        return [
            'nothing' => [[], 'title', 'type'],
            'long title' => [[...self::TEXT, 'title' => str_repeat('ب', 256)], 'title'],
            'unknown type' => [[...self::TEXT, 'type' => 'audio'], 'type'],
            'text without content' => [['title' => 'Lesson', 'type' => 'text'], 'content'],
            'text with blank content' => [[...self::TEXT, 'content' => "  \n "], 'content'],
            'text with a video' => [[...self::TEXT, 'video_url' => 'https://example.com/v'], 'video_url'],
            'text with a duration' => [[...self::TEXT, 'duration_seconds' => 5], 'duration_seconds'],
            'long content' => [[...self::TEXT, 'content' => str_repeat('ب', 50001)], 'content'],
            'content as a list' => [[...self::TEXT, 'content' => ['x']], 'content'],
            'video without a link' => [['title' => 'Lesson', 'type' => 'video'], 'video_url'],
            'http link' => $url('http://example.com/v'),
            'script link' => $url('javascript:alert(1)'),
            'not a link' => $url('example.com/v'),
            'long link' => $url('https://example.com/'.str_repeat('a', 2029)),
            'no duration' => [[...self::VIDEO, 'duration_seconds' => 0], 'duration_seconds'],
            'long duration' => [[...self::VIDEO, 'duration_seconds' => 86401], 'duration_seconds'],
            'preview as text' => [[...self::TEXT, 'is_preview' => 'yes'], 'is_preview'],
            'preview as null' => [[...self::TEXT, 'is_preview' => null], 'is_preview'],
        ];
    }

    public function test_the_largest_values_are_accepted(): void
    {
        $section = $this->section($this->ownCourse());
        $input = [
            'title' => str_repeat('ب', 255),
            'type' => 'video',
            'content' => str_repeat('😀', 50000),
            'video_url' => 'https://example.com/'.str_repeat('a', 2028),
            'duration_seconds' => 86400,
        ];

        $this->spa('POST', self::URL."/sections/{$section->id}/lessons", $input)->assertCreated();

        $this->assertSame($input['content'], Lesson::sole()->content);
        $this->assertSame($input['video_url'], Lesson::sole()->video_url);
    }

    public function test_a_section_needs_a_title(): void
    {
        $course = $this->ownCourse();
        $section = $this->section($course);

        foreach ([' ', null, str_repeat('ب', 256), ['x']] as $title) {
            $this->assertInvalid(self::URL."/courses/{$course->id}/sections", ['title' => $title], ['title'], 'POST');
            $this->assertInvalid(self::URL."/sections/{$section->id}", ['title' => $title], ['title']);
        }

        $this->assertInvalid(self::URL."/courses/{$course->id}/sections", [], ['title'], 'POST');
        $this->assertDatabaseCount('sections', 1);
    }

    // Permissions

    public function test_guests_have_no_access(): void
    {
        $this->assertNoAccess($this->lesson(Course::factory()->create()), 401, 'unauthenticated');
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_have_no_access(UserRole ...$roles): void
    {
        $user = $this->userWithRoles(...$roles);
        $this->actAs($user);

        // Owning the course is not enough without the role.
        $lesson = $this->lesson(Course::factory()->for($user, 'instructor')->create());

        $this->assertNoAccess($lesson, 403, 'forbidden');
    }

    public static function otherRoles(): array
    {
        return [
            'no role' => [],
            'student' => [UserRole::Student],
            'admin' => [UserRole::Admin],
        ];
    }

    public function test_losing_the_role_ends_access_at_once(): void
    {
        $instructor = $this->actAsInstructor();
        $lesson = $this->lesson(Course::factory()->for($instructor, 'instructor')->create());
        $this->spa('PATCH', self::URL."/lessons/{$lesson->id}")->assertOk();

        $instructor->roles()->detach();

        $this->assertNoAccess($lesson, 403, 'forbidden');
    }

    public function test_content_of_other_instructors_looks_missing(): void
    {
        $this->actAs($this->userWithRoles(UserRole::Instructor, UserRole::Admin));

        $this->assertNoAccess($this->lesson(Course::factory()->published()->create()), 404, 'not_found');
    }

    /**
     * The response is the same whether the input is valid or not, so access is checked first.
     */
    private function assertNoAccess(Lesson $lesson, int $status, string $code): void
    {
        $requests = fn (int $course, int $section, int $id): array => [
            ['POST', "/courses/{$course}/sections", ['title' => 'New']],
            ['PUT', "/courses/{$course}/sections/order", ['ids' => [$section]]],
            ['PATCH', "/sections/{$section}", ['title' => 'New']],
            ['DELETE', "/sections/{$section}", []],
            ['POST', "/sections/{$section}/lessons", self::TEXT],
            ['PUT', "/sections/{$section}/lessons/order", ['ids' => [$id]]],
            ['PATCH', "/lessons/{$id}", ['title' => 'New']],
            ['DELETE', "/lessons/{$id}", []],
        ];

        foreach ([
            ...$requests($lesson->section->course_id, $lesson->section_id, $lesson->id),
            ...$requests(999999, 999999, 999999),
        ] as [$method, $path, $input]) {
            $this->assertApiError($this->spa($method, self::URL.$path, $input), $status, $code);
            $this->assertApiError($this->spa($method, self::URL.$path, ['title' => '', 'ids' => 'x']), $status, $code);
        }

        $this->assertDatabaseCount('sections', 1);
        $this->assertDatabaseCount('lessons', 1);
        $this->assertDatabaseHas('lessons', $lesson->only('id', 'title', 'section_id'));
        $this->assertDatabaseHas('sections', $lesson->section->only('id', 'title'));
    }

    /**
     * @param  list<string>  $fields
     */
    private function assertInvalid(string $url, array $input, array $fields, string $method = 'PATCH'): void
    {
        $response = $this->assertApiError($this->spa($method, $url, $input), 422, 'validation_failed');

        $this->assertEqualsCanonicalizing($fields, array_keys($response->json('errors')));
    }

    /**
     * @param  list<Section|Lesson>  $items
     */
    private function assertOrder(array $items, HasMany $relation): void
    {
        $this->assertSame(
            array_combine(array_column($items, 'id'), range(1, count($items))),
            $relation->pluck('position', 'id')->all(),
        );
    }

    private function actAsInstructor(): User
    {
        $instructor = $this->userWithRoles(UserRole::Instructor);
        $this->actAs($instructor);

        return $instructor;
    }

    private function ownCourse(CourseStatus $status = CourseStatus::Draft): Course
    {
        return Course::factory()->for($this->actAsInstructor(), 'instructor')->create([
            'status' => $status,
            'published_at' => $status === CourseStatus::Draft ? null : now(),
        ]);
    }

    private function section(Course $course, int $position = 1): Section
    {
        return Section::factory()->for($course)->create(['position' => $position]);
    }

    private function lesson(Course $course, array $attributes = []): Lesson
    {
        return Lesson::factory()->for($this->section($course))->create($attributes);
    }

    /**
     * @return list<Lesson>
     */
    private function lessons(Section $section, int $count): array
    {
        return array_map(
            fn (int $position): Lesson => Lesson::factory()->for($section)->create(['position' => $position]),
            range(1, $count),
        );
    }
}
