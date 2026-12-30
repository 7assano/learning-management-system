<?php

/**
 * Changes categories in its own process and database connection. Used by the
 * concurrency tests.
 *
 * Usage: category-worker.php create <slug>
 *        category-worker.php delete <category id>
 *
 * Waits for a line of input, then answers with "done", the error code, or the
 * invalid field.
 */

use App\Exceptions\ApiException;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$service = $app->make(CategoryService::class);
[, $action, $target] = $argv;
$category = $action === 'delete' ? Category::findOrFail($target) : null;

echo 'ready '.DB::selectOne('select connection_id() as id')->id.PHP_EOL;

fgets(STDIN);

try {
    $category === null ? $service->create('Worker category', $target) : $service->delete($category);
    echo 'done'.PHP_EOL;
} catch (ApiException $e) {
    echo $e->errorCode.PHP_EOL;
} catch (ValidationException $e) {
    echo 'invalid '.implode(',', array_keys($e->errors())).PHP_EOL;
} catch (Throwable $e) {
    echo 'error '.str_replace(PHP_EOL, ' ', $e->getMessage()).PHP_EOL;
}
