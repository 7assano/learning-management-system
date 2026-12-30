<?php

namespace Tests\Feature\Courses;

use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

class AdminCoursesTest extends AuthTestCase
{
    private const URL = '/api/v1/admin/courses';

    public function test_an_admin_sees_every_course_newest_first(): void
    {
        $this->actAsAdmin();
        $oldest = Course::factory()->create(['created_at' => now()->subDays(2)]);
        [$tiedFirst, $tiedSecond] = Course::factory()->published()->count(2)->create(['created_at' => now()->subDay()]);
        $newest = Course::factory()->archived()->create();

        $response = $this->spa('GET', self::URL)->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonMissingPath('data.0.sections');

        $this->assertSame([$newest->id, $tiedSecond->id, $tiedFirst->id, $oldest->id], $response->json('data.*.id'));
        $this->assertSame([
            'id' => $newest->id,
            'title' => $newest->title,
            'slug' => $newest->slug,
            'description' => $newest->description,
            'status' => 'archived',
            'category' => $newest->category->only('id', 'name', 'slug'),
            'published_at' => $newest->published_at->toJSON(),
            'created_at' => $newest->created_at->toJSON(),
            'updated_at' => $newest->updated_at->toJSON(),
            'instructor' => ['id' => $newest->instructor_id, 'name' => $newest->instructor->name],
        ], $response->json('data.0'));
    }

    public function test_the_list_can_be_filtered_searched_and_paged(): void
    {
        $this->actAsAdmin();
        $draft = Course::factory()->create(['title' => 'Learn PHP']);
        $published = Course::factory()->published()->create(['title' => 'php 100% basics']);
        $archived = Course::factory()->archived()->create(['title' => 'Music']);

        $ids = fn (string $query): array => $this->spa('GET', self::URL.$query)->assertOk()->json('data.*.id');

        $this->assertSame([$draft->id], $ids('?status=draft'));
        $this->assertSame([$archived->id], $ids('?status=archived'));
        $this->assertSame([$published->id, $draft->id], $ids('?search=PHP'));
        $this->assertSame([$published->id], $ids('?search=php&status=published'));
        $this->assertSame([$published->id], $ids('?search=%25')); // A plain "%".
        $this->assertSame([], $ids('?search=_'));
        $this->assertSame([$draft->id], $ids('?search=php&per_page=1&page=2'));
        $this->assertStringContainsString(
            'search=php',
            $this->spa('GET', self::URL.'?search=php&per_page=1')->json('links.next'),
        );
    }

    #[DataProvider('invalidListInput')]
    public function test_invalid_list_input_is_refused(string $field, string $value): void
    {
        $this->actAsAdmin();

        $this->assertApiError($this->spa('GET', self::URL."?{$field}={$value}"), 422, 'validation_failed')
            ->assertJsonValidationErrors([$field]);
    }

    public static function invalidListInput(): array
    {
        return [
            'unknown status' => ['status', 'deleted'],
            'too many per page' => ['per_page', '101'],
            'page zero' => ['page', '0'],
            'long search' => ['search', str_repeat('a', 256)],
        ];
    }

    public function test_more_courses_do_not_mean_more_queries(): void
    {
        $this->actAsAdmin();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->spa('GET', self::URL)->assertOk();

            return count(DB::getQueryLog());
        };

        Course::factory()->create();
        $one = $count();
        Course::factory()->count(5)->create();

        $this->assertSame($one, $count());
    }

    public function test_an_admin_sees_the_outline_of_any_course_without_lesson_content(): void
    {
        $this->actAsAdmin();
        $course = Course::factory()->create();
        $text = Lesson::factory()->for(Section::factory()->for($course))->create();
        $video = Lesson::factory()->for($text->section)->video()->create();

        $this->spa('GET', self::URL."/{$course->id}")->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.instructor.id', $course->instructor_id)
            ->assertJsonPath('data.sections.0.lessons.0.title', $text->title)
            ->assertJsonMissingPath('data.sections.0.lessons.0.content')
            ->assertDontSee($text->content)
            ->assertDontSee($video->video_url)
            ->assertDontSee($course->instructor->email);
    }

    public function test_an_admin_cannot_edit_or_delete_courses(): void
    {
        $this->actAsAdmin();
        $course = Course::factory()->create();

        foreach (['PATCH', 'PUT', 'DELETE'] as $method) {
            $this->assertApiError($this->spa($method, self::URL."/{$course->id}", ['title' => 'New']), 405, 'method_not_allowed');
        }

        $this->assertDatabaseHas('courses', $course->only('id', 'title'));
    }

    #[DataProvider('refusedRoles')]
    public function test_only_admins_have_access(int $status, string $code, UserRole ...$roles): void
    {
        $user = $this->userWithRoles(...$roles);
        $course = Course::factory()->for($user, 'instructor')->create();

        if ($status !== 401) {
            $this->actAs($user);
        }

        foreach (['', '?status=wrong', "/{$course->id}", '/999999'] as $path) {
            $this->assertApiError($this->spa('GET', self::URL.$path), $status, $code);
        }
    }

    public static function refusedRoles(): array
    {
        return [
            'guest' => [401, 'unauthenticated'],
            'no role' => [403, 'forbidden'],
            'student and instructor' => [403, 'forbidden', UserRole::Student, UserRole::Instructor],
        ];
    }

    public function test_a_missing_course_is_reported(): void
    {
        $this->actAsAdmin();

        $this->assertApiError($this->spa('GET', self::URL.'/999999'), 404, 'not_found');
    }

    private function actAsAdmin(): User
    {
        $admin = $this->userWithRoles(UserRole::Admin);
        $this->actAs($admin);

        return $admin;
    }
}
