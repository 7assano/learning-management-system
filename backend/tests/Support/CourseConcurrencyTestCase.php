<?php

namespace Tests\Support;

use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * In each race, the first change is not committed yet when the second one starts.
 */
abstract class CourseConcurrencyTestCase extends ConcurrencyTestCase
{
    protected const WORKER = 'course-worker.php';

    protected function deleteTestData(): void
    {
        Enrollment::query()->delete();
        Course::query()->delete();
        Category::query()->delete();

        parent::deleteTestData();
    }

    /**
     * Commits the first change only once the worker's change is waiting for it.
     *
     * @param  array<string, mixed>  $values
     */
    protected function race(Closure $first, string $action, array $values): string
    {
        [$worker, $input] = $this->startWorker($action, json_encode($values));

        DB::beginTransaction();
        $first();

        $this->begin($worker, $input);
        $this->waitUntilBlocked($worker);
        DB::commit();

        return $this->answer($worker);
    }

    protected function lock(Course $course): Course
    {
        return Course::whereKey($course->id)->lockForUpdate()->sole();
    }
}
