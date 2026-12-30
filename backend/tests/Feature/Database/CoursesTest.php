<?php

namespace Tests\Feature\Database;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LessonType;
use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CoursesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $nullable
     */
    #[DataProvider('tables')]
    public function test_tables_have_exactly_the_planned_columns(string $table, array $columns, array $nullable): void
    {
        $actual = collect(Schema::getColumns($table));

        $this->assertEqualsCanonicalizing(
            ['id', ...$columns, 'created_at', 'updated_at'],
            $actual->pluck('name')->all(),
        );
        $this->assertEqualsCanonicalizing(
            [...$nullable, 'created_at', 'updated_at'],
            $actual->where('nullable', true)->pluck('name')->all(),
        );
    }

    public static function tables(): array
    {
        return [
            'categories' => ['categories', ['name', 'slug'], []],
            'courses' => [
                'courses',
                ['instructor_id', 'category_id', 'title', 'slug', 'description', 'status', 'published_at'],
                ['description', 'published_at'],
            ],
            'sections' => ['sections', ['course_id', 'title', 'position'], []],
            'lessons' => [
                'lessons',
                ['section_id', 'title', 'type', 'content', 'video_url', 'duration_seconds', 'position', 'is_preview'],
                ['content', 'video_url', 'duration_seconds'],
            ],
            'enrollments' => [
                'enrollments',
                ['user_id', 'course_id', 'status', 'enrolled_at', 'completed_at'],
                ['completed_at'],
            ],
            'lesson_progress' => ['lesson_progress', ['enrollment_id', 'lesson_id', 'completed_at'], []],
        ];
    }

    /**
     * @param  list<list<string>>  $unique
     * @param  list<list<string>>  $plain
     * @param  array<string, array{string, string}>  $foreign
     */
    #[DataProvider('keys')]
    public function test_tables_have_exactly_the_planned_keys(string $table, array $unique, array $plain, array $foreign): void
    {
        $indexes = collect(Schema::getIndexes($table))->where('primary', false);

        $this->assertEqualsCanonicalizing($unique, $indexes->where('unique', true)->pluck('columns')->all());
        $this->assertEqualsCanonicalizing($plain, $indexes->where('unique', false)->pluck('columns')->all());
        $this->assertEquals(
            $foreign,
            collect(Schema::getForeignKeys($table))
                ->mapWithKeys(fn (array $key) => [$key['columns'][0] => [$key['foreign_table'], $key['on_delete']]])
                ->all(),
        );
    }

    public static function keys(): array
    {
        return [
            'categories' => ['categories', [['name'], ['slug']], [], []],
            'courses' => [
                'courses',
                [['slug']],
                [['instructor_id'], ['category_id'], ['status', 'published_at']],
                ['instructor_id' => ['users', 'restrict'], 'category_id' => ['categories', 'restrict']],
            ],
            'sections' => ['sections', [], [['course_id', 'position']], ['course_id' => ['courses', 'cascade']]],
            'lessons' => ['lessons', [], [['section_id', 'position']], ['section_id' => ['sections', 'cascade']]],
            'enrollments' => [
                'enrollments',
                [['user_id', 'course_id']],
                [['course_id']],
                ['user_id' => ['users', 'restrict'], 'course_id' => ['courses', 'restrict']],
            ],
            'lesson_progress' => [
                'lesson_progress',
                [['enrollment_id', 'lesson_id']],
                [['lesson_id']],
                ['enrollment_id' => ['enrollments', 'restrict'], 'lesson_id' => ['lessons', 'cascade']],
            ],
        ];
    }

    public function test_category_names_and_slugs_are_unique(): void
    {
        $category = Category::factory()->create();

        $this->assertDuplicate(fn () => Category::factory()->create(['name' => $category->name, 'slug' => 'other']));
        $this->assertDuplicate(fn () => Category::factory()->create(['slug' => $category->slug]));
    }

    public function test_course_slugs_are_unique(): void
    {
        $course = Course::factory()->create();

        $this->assertDuplicate(fn () => Course::factory()->create(['slug' => $course->slug]));
    }

    public function test_a_student_has_one_enrollment_per_course_even_after_cancelling(): void
    {
        $enrollment = Enrollment::factory()->cancelled()->create();

        $this->assertDuplicate(fn () => Enrollment::factory()->create([
            'user_id' => $enrollment->user_id,
            'course_id' => $enrollment->course_id,
        ]));

        Enrollment::factory()->create(['user_id' => $enrollment->user_id]);
        Enrollment::factory()->create(['course_id' => $enrollment->course_id]);
        $this->assertDatabaseCount('enrollments', 3);
    }

    public function test_a_lesson_is_completed_once_per_enrollment(): void
    {
        $progress = LessonProgress::factory()->create();

        $this->assertDuplicate(fn () => LessonProgress::factory()->create([
            'enrollment_id' => $progress->enrollment_id,
            'lesson_id' => $progress->lesson_id,
        ]));
    }

    public function test_items_in_the_same_parent_can_share_a_position(): void
    {
        $section = Section::factory()->create(['position' => 1]);
        Section::factory()->for($section->course)->create(['position' => 1]);
        Lesson::factory()->count(2)->for($section)->create(['position' => 1]);

        $this->assertDatabaseCount('sections', 2);
        $this->assertDatabaseCount('lessons', 2);
    }

    public function test_an_instructor_with_a_course_cannot_be_deleted(): void
    {
        $course = Course::factory()->create();

        $this->assertDeleteRefused($course->instructor);
    }

    public function test_a_category_with_a_course_cannot_be_deleted(): void
    {
        $course = Course::factory()->create();

        $this->assertDeleteRefused($course->category);
    }

    public function test_a_student_with_an_enrollment_cannot_be_deleted(): void
    {
        $enrollment = Enrollment::factory()->cancelled()->create();

        $this->assertDeleteRefused($enrollment->user);
    }

    public function test_a_course_with_only_a_cancelled_enrollment_cannot_be_deleted(): void
    {
        $enrollment = Enrollment::factory()->cancelled()->create();
        $lesson = Lesson::factory()->for(Section::factory()->for($enrollment->course))->create();

        $this->assertDeleteRefused($enrollment->course);

        // The refused deletion must not remove part of the course.
        $this->assertModelExists($lesson);
        $this->assertModelExists($lesson->section);
    }

    public function test_an_enrollment_with_progress_cannot_be_deleted(): void
    {
        $progress = LessonProgress::factory()->create();

        $this->assertDeleteRefused($progress->enrollment);
        $this->assertModelExists($progress);
    }

    public function test_deleting_a_course_without_enrollments_deletes_only_its_content(): void
    {
        $deleted = Lesson::factory()->create();
        $kept = Lesson::factory()->create();
        $course = $deleted->section->course;

        $course->delete();

        $this->assertModelMissing($deleted->section);
        $this->assertModelMissing($deleted);
        $this->assertModelExists($kept);
        $this->assertModelExists($course->instructor);
        $this->assertModelExists($course->category);
    }

    public function test_deleting_a_lesson_deletes_its_progress_and_keeps_the_enrollment(): void
    {
        $enrollment = Enrollment::factory()->completed()->create();
        [$deleted, $kept] = LessonProgress::factory()->count(2)->for($enrollment)->create();

        $deleted->lesson->delete();

        $this->assertModelMissing($deleted);
        $this->assertModelExists($kept);
        $this->assertNotNull($enrollment->fresh()->completed_at);
    }

    public function test_deleting_a_section_deletes_its_lessons_and_their_progress(): void
    {
        $progress = LessonProgress::factory()->create();

        $progress->lesson->section->delete();

        $this->assertModelMissing($progress->lesson);
        $this->assertModelMissing($progress);
        $this->assertModelExists($progress->enrollment);
    }

    public function test_sections_and_lessons_are_sorted_by_position_then_id(): void
    {
        $course = Course::factory()->create();
        $last = Section::factory()->for($course)->create(['position' => 2]);
        [$first, $second] = Section::factory()->count(2)->for($course)->create(['position' => 1]);

        $inLast = Lesson::factory()->for($last)->create(['position' => 1]);
        $secondInFirst = Lesson::factory()->for($first)->create(['position' => 2]);
        [$firstInFirst, $tied] = Lesson::factory()->count(2)->for($first)->create(['position' => 1]);
        $inSecond = Lesson::factory()->for($second)->create(['position' => 1]);
        Lesson::factory()->create();

        $this->assertSame([$first->id, $second->id, $last->id], $course->sections->modelKeys());
        $this->assertSame([$firstInFirst->id, $tied->id, $secondInFirst->id], $first->lessons->modelKeys());
        $this->assertSame(
            [$firstInFirst->id, $tied->id, $secondInFirst->id, $inSecond->id, $inLast->id],
            $course->lessons->modelKeys(),
        );
        $this->assertSame(5, Course::withCount('lessons')->findOrFail($course->id)->lessons_count);
    }

    public function test_relations_connect_the_right_records(): void
    {
        $progress = LessonProgress::factory()->create();
        LessonProgress::factory()->create();
        $enrollment = $progress->enrollment;
        $course = $enrollment->course;

        $this->assertTrue($course->category->courses->sole()->is($course));
        $this->assertTrue($course->instructor->taughtCourses->sole()->is($course));
        $this->assertTrue($course->enrollments->sole()->is($enrollment));
        $this->assertTrue($enrollment->user->enrollments->sole()->is($enrollment));
        $this->assertTrue($enrollment->progress->sole()->is($progress));
        $this->assertTrue($progress->lesson->progress->sole()->is($progress));
        $this->assertTrue($progress->lesson->section->course->is($course));
        $this->assertFalse($course->instructor->is($enrollment->user));
    }

    public function test_the_database_defaults_match_the_models(): void
    {
        $course = Course::factory()->create();
        $section = Section::factory()->for($course)->create();

        $courseId = DB::table('courses')->insertGetId([
            'instructor_id' => $course->instructor_id,
            'category_id' => $course->category_id,
            'title' => 'Course',
            'slug' => 'course',
        ]);
        $lessonId = DB::table('lessons')->insertGetId([
            'section_id' => $section->id, 'title' => 'Lesson', 'type' => 'text', 'position' => 1,
        ]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'user_id' => User::factory()->create()->id, 'course_id' => $course->id, 'enrolled_at' => now(),
        ]);

        $this->assertSame(CourseStatus::Draft, Course::findOrFail($courseId)->status);
        $this->assertSame(CourseStatus::Draft, (new Course)->status);
        $this->assertFalse(Lesson::findOrFail($lessonId)->is_preview);
        $this->assertFalse((new Lesson)->is_preview);
        $this->assertSame(EnrollmentStatus::Active, Enrollment::findOrFail($enrollmentId)->status);
        $this->assertSame(EnrollmentStatus::Active, (new Enrollment)->status);
    }

    public function test_enums_are_stored_as_their_text_values(): void
    {
        Course::factory()->published()->create();
        Course::factory()->archived()->create();
        Lesson::factory()->video()->preview()->create();
        Enrollment::factory()->cancelled()->create();

        $this->assertDatabaseHas('courses', ['status' => 'published']);
        $this->assertDatabaseHas('courses', ['status' => 'archived']);
        $this->assertDatabaseHas('lessons', ['type' => 'video', 'content' => null, 'is_preview' => true]);
        $this->assertDatabaseHas('enrollments', ['status' => 'cancelled']);
        $this->assertSame(LessonType::Video, Lesson::firstOrFail()->type);
        $this->assertNotNull(Course::where('status', CourseStatus::Archived)->firstOrFail()->published_at);
    }

    public function test_request_input_cannot_set_the_owner_or_status_of_a_course(): void
    {
        $course = (new Course)->fill([
            'title' => 'Course',
            'instructor_id' => 1,
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->assertSame('Course', $course->title);
        $this->assertNull($course->instructor_id);
        $this->assertSame(CourseStatus::Draft, $course->status);
        $this->assertNull($course->published_at);
    }

    private function assertDuplicate(callable $query): void
    {
        try {
            $query();
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The database accepted a duplicate.');
    }

    private function assertDeleteRefused(Model $model): void
    {
        try {
            $model->delete();
        } catch (QueryException) {
            $this->assertDatabaseHas($model->getTable(), ['id' => $model->getKey()]);

            return;
        }

        $this->fail('The database deleted a record that is still in use.');
    }
}
