<?php

namespace Tests\Feature\Categories;

use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use App\Services\CategoryService;
use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrencyTestCase;

class CategoryConcurrencyTest extends ConcurrencyTestCase
{
    protected const WORKER = 'category-worker.php';

    protected function deleteTestData(): void
    {
        Course::query()->delete();
        Category::query()->delete();

        parent::deleteTestData();
    }

    public function test_two_requests_cannot_add_the_same_slug(): void
    {
        [$worker, $input] = $this->startWorker('create', 'programming');

        DB::beginTransaction();
        $first = app(CategoryService::class)->create('Programming', 'programming');

        $this->begin($worker, $input);
        $this->waitUntilBlocked($worker);
        DB::commit();

        $this->assertSame('invalid slug', $this->answer($worker));
        $this->assertSame([$first->id], Category::pluck('id')->all());
    }

    public function test_a_category_cannot_be_deleted_while_a_course_is_being_added(): void
    {
        $category = Category::factory()->create();
        $instructor = User::factory()->create();
        [$worker, $input] = $this->startWorker('delete', $category->id);

        DB::beginTransaction();
        $course = Course::factory()->for($category)->for($instructor, 'instructor')->create();

        $this->begin($worker, $input);
        $this->waitUntilBlocked($worker);
        DB::commit();

        $this->assertSame('category_in_use', $this->answer($worker));
        $this->assertModelExists($category);
        $this->assertModelExists($course);
    }

    public function test_a_category_can_be_deleted_when_the_course_was_not_saved(): void
    {
        $category = Category::factory()->create();
        $instructor = User::factory()->create();
        [$worker, $input] = $this->startWorker('delete', $category->id);

        DB::beginTransaction();
        Course::factory()->for($category)->for($instructor, 'instructor')->create();

        $this->begin($worker, $input);
        $this->waitUntilBlocked($worker);
        DB::rollBack();

        $this->assertSame('done', $this->answer($worker));
        $this->assertModelMissing($category);
    }
}
