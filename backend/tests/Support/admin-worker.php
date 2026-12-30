<?php

/**
 * Changes admins in its own process and database connection. Used by the
 * concurrency tests.
 *
 * Usage: admin-worker.php remove <user id>
 *        admin-worker.php create <email prefix>
 *
 * Reads a start time (Unix, with fractions) per line and answers each with
 * "done", "refused" or an error.
 */

use App\Enums\UserRole;
use App\Exceptions\AdminExistsException;
use App\Models\User;
use App\Services\UserRoleService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$service = $app->make(UserRoleService::class);
[, $action, $target] = $argv;
$round = 0;

if ($action === 'remove') {
    $user = User::findOrFail($target);
    $change = fn () => $service->remove($user, $user, UserRole::Admin);
} else {
    $change = function () use ($service, $target, &$round): void {
        $service->createAdminFromConsole('Worker', $target.(++$round).'@example.com', 'worker-password');
    };
}

echo 'ready '.DB::selectOne('select connection_id() as id')->id.PHP_EOL;

while (($start = fgets(STDIN)) !== false) {
    while (microtime(true) < (float) $start) {
        // Wait actively, so both workers start as close together as possible.
    }

    try {
        $change();
        echo 'done'.PHP_EOL;
    } catch (ConflictHttpException|AdminExistsException) {
        echo 'refused'.PHP_EOL;
    } catch (Throwable $e) {
        echo 'error '.str_replace(PHP_EOL, ' ', $e->getMessage()).PHP_EOL;
    }
}
