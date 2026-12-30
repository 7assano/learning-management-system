<?php

/**
 * Changes courses in its own process and database connection. Used by the
 * concurrency tests.
 *
 * Usage: course-worker.php <action> <JSON with "id" and the other values>
 *
 * Waits for a line of input, then answers with "done", the error code, or the
 * invalid field.
 */

use App\Exceptions\ApiException;
use App\Models\Category;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\CourseService;
use App\Services\CourseStatusService;
use App\Services\EnrollmentService;
use App\Services\LessonCompletionService;
use App\Services\LessonService;
use App\Services\SectionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$courses = $app->make(CourseService::class);
$statuses = $app->make(CourseStatusService::class);
$enrollments = $app->make(EnrollmentService::class);
$completions = $app->make(LessonCompletionService::class);
$sections = $app->make(SectionService::class);
$lessons = $app->make(LessonService::class);
[, $action, $json] = $argv;
$values = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
$id = $values['id'];
unset($values['id']);

// Look the record up now, as a request does before it has to wait.
$record = match ($action) {
    'create' => User::findOrFail($id),
    'delete-category' => Category::findOrFail($id),
    'delete-section', 'add-lesson', 'order-lessons' => Section::findOrFail($id),
    'update-lesson', 'delete-lesson', 'complete', 'undo' => Lesson::with('section')->findOrFail($id),
    default => Course::findOrFail($id),
};

$change = match ($action) {
    'create' => fn () => $courses->create($record, $values),
    'update' => fn () => $courses->update($record, $values),
    'delete' => fn () => $courses->delete($record),
    'delete-category' => fn () => $app->make(CategoryService::class)->delete($record),
    'add-section' => fn () => $sections->add($record, $values['title']),
    'order-sections' => fn () => $sections->reorder($record, $values['ids']),
    'delete-section' => fn () => $sections->delete($record),
    'add-lesson' => fn () => $lessons->add($record, $values),
    'order-lessons' => fn () => $lessons->reorder($record, $values['ids']),
    'update-lesson' => fn () => $lessons->update($record, $values),
    'delete-lesson' => fn () => $lessons->delete($record),

    'publish' => fn () => $statuses->publish(User::findOrFail($values['actor_id']), $record),
    'archive' => fn () => $statuses->archive(User::findOrFail($values['actor_id']), $record),
    'restore' => fn () => $statuses->restore(User::findOrFail($values['actor_id']), $record),
    'enroll' => fn () => $enrollments->enroll(User::findOrFail($values['user_id']), $record),
    'cancel' => fn () => $enrollments->cancel(User::findOrFail($values['user_id']), $record),
    'complete' => fn () => $completions->complete(User::findOrFail($values['user_id']), $record),
    'undo' => fn () => $completions->undo(User::findOrFail($values['user_id']), $record),
};

echo 'ready '.DB::selectOne('select connection_id() as id')->id.PHP_EOL;

fgets(STDIN);

try {
    $change();
    echo 'done'.PHP_EOL;
} catch (ApiException $e) {
    echo $e->errorCode.PHP_EOL;
} catch (ValidationException $e) {
    echo 'invalid '.implode(',', array_keys($e->errors())).PHP_EOL;
} catch (ModelNotFoundException) {
    echo 'not_found'.PHP_EOL;
} catch (Throwable $e) {
    echo 'error '.str_replace(PHP_EOL, ' ', $e->getMessage()).PHP_EOL;
}
