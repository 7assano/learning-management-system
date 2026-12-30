<?php

namespace Tests\Feature\Courses;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

/**
 * Most requests here are plain ones, without cookies or an account.
 */
class PublicCoursesTest extends AuthTestCase
{
    private const URL = '/api/v1/courses';

    public function test_the_list_shows_only_published_courses(): void
    {
        Course::factory()->create();
        Course::factory()->archived()->create();
        $course = Course::factory()->published()->create();

        $response = $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 20);

        // Exactly these fields, so nothing private or long can slip in.
        $this->assertSame([[
            'id' => $course->id,
            'title' => $course->title,
            'slug' => $course->slug,
            'category' => $course->category->only('id', 'name', 'slug'),
            'instructor' => ['name' => $course->instructor->name],
            'published_at' => $course->published_at->toJSON(),
        ]], $response->json('data'));
    }

    public function test_the_list_starts_with_the_latest_publication(): void
    {
        $published = Course::factory()->published();
        $old = $published->create(['published_at' => now()->subDays(2), 'created_at' => now()]);
        [$tiedFirst, $tiedSecond] = $published->count(2)->create(['published_at' => now()->subDay()]);
        $new = $published->create(['published_at' => now(), 'created_at' => now()->subYear()]);

        $this->assertSame([$new->id, $tiedSecond->id, $tiedFirst->id, $old->id], $this->ids(''));
    }

    public function test_the_list_can_be_searched_filtered_and_paged(): void
    {
        $category = Category::factory()->create(['slug' => 'programming']);
        $php = Course::factory()->published()->for($category)->create(['title' => 'Learn PHP']);
        $percent = Course::factory()->published()->for($category)->create(['title' => '100% practice']);
        $other = Course::factory()->published()->create(['title' => 'PHP for music', 'description' => 'practice']);
        Course::factory()->for($category)->create(['title' => 'PHP draft']);

        $this->assertSame([$other->id, $php->id], $this->ids('?search=php'));
        $this->assertSame([$percent->id, $php->id], $this->ids('?category=programming'));
        $this->assertSame([$php->id], $this->ids('?category=programming&search=php'));
        $this->assertSame([$percent->id], $this->ids('?search=%25')); // A plain "%".
        $this->assertSame([$percent->id], $this->ids('?search=practice')); // Titles only.
        $this->assertSame([], $this->ids('?category=missing'));
        $this->assertSame([$php->id], $this->ids('?search=php&per_page=1&page=2'));
        $this->assertStringContainsString(
            'search=php',
            $this->getJson(self::URL.'?search=php&per_page=1')->json('links.next'),
        );
    }

    #[DataProvider('invalidListInput')]
    public function test_invalid_list_input_is_refused(string $query, string $field): void
    {
        $this->assertApiError($this->getJson(self::URL.$query), 422, 'validation_failed')
            ->assertJsonValidationErrors([$field]);
    }

    public static function invalidListInput(): array
    {
        return [
            'long search' => ['?search='.str_repeat('a', 256), 'search'],
            'search as a list' => ['?search[]=a', 'search'],
            'category as a list' => ['?category[]=a', 'category'],
            'too many per page' => ['?per_page=101', 'per_page'],
            'page zero' => ['?page=0', 'page'],
        ];
    }

    public function test_the_details_show_the_outline_in_order_without_lesson_content(): void
    {
        $course = Course::factory()->published()->create();
        $second = Section::factory()->for($course)->create(['position' => 2]);
        [$first, $tied] = Section::factory()->count(2)->for($course)->create(['position' => 1]);
        $b = Lesson::factory()->for($first)->video()->preview()->create(['position' => 2, 'content' => 'Secret notes']);
        $a = Lesson::factory()->for($first)->create(['position' => 1]);
        $c = Lesson::factory()->for($first)->preview()->create(['position' => 2]);

        $response = $this->getJson(self::URL."/{$course->slug}")->assertOk();

        $lesson = fn (Lesson $lesson): array => [
            'id' => $lesson->id,
            'title' => $lesson->title,
            'type' => $lesson->type->value,
            'duration_seconds' => $lesson->duration_seconds,
            'is_preview' => $lesson->is_preview,
        ];
        $this->assertSame([
            'id' => $course->id,
            'title' => $course->title,
            'slug' => $course->slug,
            'category' => $course->category->only('id', 'name', 'slug'),
            'instructor' => ['name' => $course->instructor->name],
            'published_at' => $course->published_at->toJSON(),
            'description' => $course->description,
            'sections' => [
                ['id' => $first->id, 'title' => $first->title, 'lessons' => [$lesson($a), $lesson($b), $lesson($c)]],
                ['id' => $tied->id, 'title' => $tied->title, 'lessons' => []],
                ['id' => $second->id, 'title' => $second->title, 'lessons' => []],
            ],
        ], $response->json('data'));

        foreach ([$a->content, $b->content, $b->video_url, $c->content, $course->instructor->email] as $private) {
            $this->assertStringNotContainsString($private, json_encode($response->json(), JSON_UNESCAPED_SLASHES));
        }
    }

    public function test_courses_that_are_not_published_look_missing_to_everyone(): void
    {
        $user = $this->userWithRoles(...UserRole::cases());
        $draft = Course::factory()->for($user, 'instructor')->create();
        $archived = Course::factory()->for($user, 'instructor')->archived()->create();
        Enrollment::factory()->for($user)->for($archived)->create();
        $slugs = [$draft->slug, $archived->slug, 'missing', (string) $draft->id];

        foreach ($slugs as $slug) {
            $this->assertApiError($this->getJson(self::URL."/{$slug}"), 404, 'not_found');
        }

        // Even to its instructor, an enrolled student and an admin.
        $this->actAs($user);
        foreach ($slugs as $slug) {
            $this->assertApiError($this->spa('GET', self::URL."/{$slug}"), 404, 'not_found');
        }
        $this->spa('GET', self::URL)->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_more_courses_and_lessons_do_not_mean_more_queries(): void
    {
        $course = Course::factory()->published()->create();
        Lesson::factory()->for(Section::factory()->for($course))->create();

        // The total, the page, the categories and the instructors.
        $this->assertSame(4, $this->countQueries(self::URL));
        // The course, its category, its instructor, the sections and the lessons.
        $this->assertSame(5, $this->countQueries(self::URL."/{$course->slug}"));

        Course::factory()->count(10)->published()->create();
        foreach (range(1, 5) as $position) {
            Lesson::factory()->count(5)->for(Section::factory()->for($course)->state(['position' => $position]))->create();
        }

        $this->assertSame(4, $this->countQueries(self::URL));
        $this->assertSame(5, $this->countQueries(self::URL."/{$course->slug}"));
    }

    private function countQueries(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($url)->assertOk();

        return count(DB::getQueryLog());
    }

    /**
     * @return list<int>
     */
    private function ids(string $query): array
    {
        return $this->getJson(self::URL.$query)->assertOk()->json('data.*.id');
    }
}
